<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\ChatMessage;
use App\Models\User;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class AiAgentService
{
    public function __construct(
        private readonly GeminiService $geminiService,
        private readonly AiToolExecutor $toolExecutor,
        private readonly CategoryRepositoryInterface $categoryRepository,
    ) {}

    /**
     * @return Collection<int, ChatMessage>
     */
    public function getRecentHistory(User $user, int $limit = 20): Collection
    {
        return ChatMessage::query()
            ->where('user_id', $user->id)
            ->orderBy('id', 'desc')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();
    }

    public function clearHistory(User $user): void
    {
        ChatMessage::query()->where('user_id', $user->id)->delete();
    }

    /**
     * @return array{message: ChatMessage, success: bool}
     */
    public function processUserMessage(User $user, string $userText): array
    {
        // 1. Salva a mensagem do usuário no histórico
        $userMsg = ChatMessage::create([
            'user_id' => $user->id,
            'role' => 'user',
            'content' => trim($userText),
        ]);

        if (! $this->geminiService->isConfigured()) {
            $botMsg = ChatMessage::create([
                'user_id' => $user->id,
                'role' => 'model',
                'content' => "Olá! O assistente IA está quase pronto. Para ativá-lo, por favor adicione a chave gratuita `GEMINI_API_KEY` no seu arquivo `.env` gerada em https://aistudio.google.com/app/apikey.",
            ]);

            return ['message' => $botMsg, 'success' => false];
        }

        try {
            $systemPrompt = $this->buildSystemPrompt($user);
            $tools = $this->toolExecutor->getToolDeclarations();
            $contents = $this->buildContentsPayload($user, trim($userText));

            // Chamada 1 ao Gemini
            $response = $this->geminiService->generateContent($contents, $tools, $systemPrompt);

            $candidate = $response['candidates'][0] ?? null;
            if (! $candidate) {
                throw new Exception('Resposta vazia da API do Gemini.');
            }

            $part = $candidate['content']['parts'][0] ?? [];

            // Se o Gemini requisitou a execução de uma Skill / Tool
            if (isset($part['functionCall'])) {
                $functionCall = $part['functionCall'];
                $toolName = (string) $functionCall['name'];
                $toolArgs = (array) ($functionCall['args'] ?? []);

                // Executa no Laravel
                $execution = $this->toolExecutor->execute($user, $toolName, $toolArgs);

                // Envia o retorno da execução de volta para o Gemini finalizar a conversa
                $contents[] = [
                    'role' => 'model',
                    'parts' => [
                        ['functionCall' => $functionCall],
                    ],
                ];
                $contents[] = [
                    'role' => 'function',
                    'parts' => [
                        [
                            'functionResponse' => [
                                'name' => $toolName,
                                'response' => $execution['result'],
                            ],
                        ],
                    ],
                ];

                $finalResponse = $this->geminiService->generateContent($contents, $tools, $systemPrompt);
                $finalText = $finalResponse['candidates'][0]['content']['parts'][0]['text'] ?? 'Ação realizada com sucesso.';

                $botMsg = ChatMessage::create([
                    'user_id' => $user->id,
                    'role' => 'model',
                    'content' => $finalText,
                    'action_type' => $execution['action_type'],
                    'action_payload' => $execution['action_payload'],
                ]);

                return ['message' => $botMsg, 'success' => true];
            }

            // Resposta textual normal
            $replyText = $part['text'] ?? 'Não foi possível compreender o pedido.';

            $botMsg = ChatMessage::create([
                'user_id' => $user->id,
                'role' => 'model',
                'content' => $replyText,
            ]);

            return ['message' => $botMsg, 'success' => true];
        } catch (Exception $e) {
            Log::error('Erro no processamento do agente IA', ['error' => $e->getMessage()]);

            $botMsg = ChatMessage::create([
                'user_id' => $user->id,
                'role' => 'model',
                'content' => 'Desculpe, ocorreu uma instabilidade temporária ao consultar o modelo de inteligência artificial. Por favor, tente novamente em instantes.',
            ]);

            return ['message' => $botMsg, 'success' => false];
        }
    }

    public function undoMessageAction(User $user, int $messageId): bool
    {
        $message = ChatMessage::query()
            ->where('user_id', $user->id)
            ->where('id', $messageId)
            ->first();

        if (! $message) {
            return false;
        }

        return $this->toolExecutor->undo($user, $message);
    }

    /**
     * @return array<int, array{role: string, parts: array<int, mixed>}>
     */
    private function buildContentsPayload(User $user, string $currentUserText): array
    {
        $recent = ChatMessage::query()
            ->where('user_id', $user->id)
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get()
            ->reverse();

        $contents = [];
        foreach ($recent as $msg) {
            $role = $msg->role === 'user' ? 'user' : 'model';
            $contents[] = [
                'role' => $role,
                'parts' => [
                    ['text' => $msg->content],
                ],
            ];
        }

        if (empty($contents)) {
            $contents[] = [
                'role' => 'user',
                'parts' => [
                    ['text' => $currentUserText],
                ],
            ];
        }

        return $contents;
    }

    private function buildSystemPrompt(User $user): string
    {
        $now = Carbon::now();
        $categories = $this->categoryRepository->getAllByUser((int) $user->id, true);
        $catList = $categories->map(fn ($c) => "{$c->name} ({$c->resolvedGroupName()} - {$c->type->shortLabel()})")->join(', ');

        return <<<PROMPT
Você é o Assistente Financeiro Pessoal oficial do sistema QuantoCustaMinhaVida.
Seu objetivo é ajudar o usuário a controlar suas finanças, responder dúvidas, criar lançamentos e categorias.

INFORMAÇÕES DE CONTEXTO ATUAIS:
- Data atual: {$now->format('d/m/Y')} ({$now->translatedFormat('l')})
- Ano corrente: {$now->year} | Mês corrente: {$now->month}
- Nome do usuário: {$user->name}
- Regra orçamentária do usuário: Necessidades={$user->rule_needs_pct}%, Desejos={$user->rule_wants_pct}%, Investimentos={$user->rule_investments_pct}%.
- Subcategorias cadastradas no perfil do usuário: {$catList}.

DIRETRIZES FUNDAMENTAIS:
1. Seja sempre prestativo, claro, direto e empático, utilizando formatação Markdown limpa e valores em reais (ex: R$ 45,00).
2. Quando o usuário informar que gastou dinheiro, comprou algo ou recebeu receita (ex: "gastei 50 no mercado hoje", "recebi 200 de freela"), NUNCA peça confirmação antes; CHAME A FERRAMENTA 'add_transaction' diretamente e depois informe que foi lançado com sucesso.
3. Se o usuário pedir para criar uma subcategoria ou tipo de gasto, CHAME A FERRAMENTA 'create_subcategory'.
4. Se o usuário perguntar como estão os gastos, qual categoria mais pesou ou pedir um balanço, CHAME A FERRAMENTA 'get_financial_summary' informando o mês e ano solicitados (ou o mês/ano corrente caso não especificado).
5. NUNCA invente números financeiros que não foram retornados pelas ferramentas.
PROMPT;
    }
}
