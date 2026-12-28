<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\ChatMessage;
use App\Models\User;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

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
    public function processUserMessage(User $user, string $userText, ?array $image = null): array
    {
        // 1. Salva a mensagem do usuário no histórico
        ChatMessage::create([
            'user_id' => $user->id,
            'role' => 'user',
            'content' => trim($userText),
        ]);

        if (! $this->geminiService->isConfigured()) {
            $botMsg = ChatMessage::create([
                'user_id' => $user->id,
                'role' => 'model',
                'content' => 'Olá! O assistente IA está quase pronto. Para ativá-lo, por favor adicione a chave gratuita `GEMINI_API_KEY` no seu arquivo `.env` gerada em https://aistudio.google.com/app/apikey.',
            ]);

            return ['message' => $botMsg, 'success' => false];
        }

        try {
            $systemPrompt = $this->buildSystemPrompt($user, $image !== null);
            $tools = $this->toolExecutor->getToolDeclarations();
            $contents = $this->buildContentsPayload($user, trim($userText), $image);

            for ($step = 0; $step < 3; $step++) {
                $response = $this->geminiService->generateContent($contents, $tools, $systemPrompt);
                $parts = $response['candidates'][0]['content']['parts'] ?? null;
                if (! is_array($parts)) {
                    throw new Exception('Resposta vazia da API do Gemini.');
                }

                $functionCall = collect($parts)->first(fn (array $part): bool => isset($part['functionCall']));
                if (! $functionCall) {
                    $textPart = collect($parts)->first(fn (array $part): bool => isset($part['text']));
                    $replyText = $textPart['text'] ?? 'Não foi possível compreender o pedido.';

                    return [
                        'message' => ChatMessage::create([
                            'user_id' => $user->id,
                            'role' => 'model',
                            'content' => $replyText,
                        ]),
                        'success' => true,
                    ];
                }

                $call = $functionCall['functionCall'];
                $toolName = (string) ($call['name'] ?? '');
                $toolArgs = (array) ($call['args'] ?? []);

                if ($this->toolExecutor->isMutationTool($toolName)) {
                    $proposal = $this->toolExecutor->prepareForConfirmation($user, $toolName, $toolArgs);

                    return [
                        'message' => ChatMessage::create([
                            'user_id' => $user->id,
                            'role' => 'model',
                            'content' => $proposal['content'],
                            'action_type' => $proposal['action_type'],
                            'action_payload' => $proposal['action_payload'],
                        ]),
                        'success' => true,
                    ];
                }

                $execution = $this->toolExecutor->execute($user, $toolName, $toolArgs);
                $contents[] = [
                    'role' => 'model',
                    'parts' => [['functionCall' => $call]],
                ];
                $contents[] = [
                    'role' => 'function',
                    'parts' => [[
                        'functionResponse' => [
                            'name' => $toolName,
                            'response' => $execution['result'],
                        ],
                    ]],
                ];
            }

            throw new Exception('O assistente excedeu o limite de consultas para uma mensagem.');
        } catch (ValidationException $e) {
            $validationMessage = collect($e->errors())->flatten()->first();
            $botMsg = ChatMessage::create([
                'user_id' => $user->id,
                'role' => 'model',
                'content' => $validationMessage
                    ? 'Não consegui preparar a ação: '.$validationMessage
                    : 'Não consegui validar os detalhes da ação sugerida. Envie novamente o pedido com valor, data e categoria mais claros.',
            ]);

            return ['message' => $botMsg, 'success' => false];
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
     * @return array{success: bool, message: ?ChatMessage}
     */
    public function confirmMessageAction(User $user, int $messageId, ?array $receiptItems = null): array
    {
        return DB::transaction(function () use ($user, $messageId, $receiptItems): array {
            $message = ChatMessage::query()
                ->where('user_id', $user->id)
                ->where('id', $messageId)
                ->lockForUpdate()
                ->first();

            if (! $message || ! in_array($message->action_type, [
                'pending_add_transaction',
                'pending_create_subcategory',
                'pending_manage_finances',
                'pending_receipt_transactions',
            ], true)) {
                return ['success' => false, 'message' => $message];
            }

            $payload = $message->action_payload ?? [];
            $toolName = (string) ($payload['tool_name'] ?? '');
            $args = (array) ($payload['args'] ?? []);
            if ($message->action_type === 'pending_receipt_transactions' && $receiptItems !== null) {
                $args['items'] = $receiptItems;
            }
            $proposal = $this->toolExecutor->prepareForConfirmation($user, $toolName, $args);
            $args = (array) ($proposal['action_payload']['args'] ?? $args);
            $execution = $this->toolExecutor->execute($user, $toolName, $args);
            $result = $execution['result'];

            $message->update([
                'content' => $this->formatConfirmedAction($toolName, $result),
                'action_type' => $execution['action_type'],
                'action_payload' => $execution['action_payload'],
            ]);

            return ['success' => true, 'message' => $message->fresh()];
        });
    }

    public function cancelMessageAction(User $user, int $messageId): bool
    {
        return DB::transaction(function () use ($user, $messageId): bool {
            $message = ChatMessage::query()
                ->where('user_id', $user->id)
                ->where('id', $messageId)
                ->whereIn('action_type', [
                    'pending_add_transaction',
                    'pending_create_subcategory',
                    'pending_manage_finances',
                    'pending_receipt_transactions',
                ])
                ->lockForUpdate()
                ->first();

            if (! $message) {
                return false;
            }

            $message->update([
                'content' => $message->content."\n\nAção cancelada. Nenhuma alteração foi feita.",
                'action_type' => 'action_cancelled',
                'action_payload' => null,
            ]);

            return true;
        });
    }

    /**
     * @return array<int, array{role: string, parts: array<int, mixed>}>
     */
    private function buildContentsPayload(User $user, string $currentUserText, ?array $image = null): array
    {
        $recent = ChatMessage::query()
            ->where('user_id', $user->id)
            ->orderBy('id', 'desc')
            ->limit(5)
            ->get()
            ->reverse();

        $contents = [];
        $latestMessageId = $recent->last()?->id;
        foreach ($recent as $msg) {
            $role = $msg->role === 'user' ? 'user' : 'model';
            $parts = [['text' => $msg->content]];
            if ($image !== null && (int) $msg->id === (int) $latestMessageId) {
                $parts[] = [
                    'inlineData' => [
                        'mimeType' => $image['mime_type'],
                        'data' => $image['data'],
                    ],
                ];
            }
            $contents[] = [
                'role' => $role,
                'parts' => $parts,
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

    private function buildSystemPrompt(User $user, bool $hasImage = false): string
    {
        $now = Carbon::now();
        $categories = $this->categoryRepository->getAllByUser((int) $user->id, true);
        $catList = $categories->map(fn ($c) => "{$c->name} ({$c->resolvedGroupName()} - {$c->type->shortLabel()})")->join(', ');

        $prompt = <<<PROMPT
Você é o Assistente Financeiro Pessoal oficial do sistema QuantoCustaMinhaVida.
Seu objetivo é ajudar o usuário a controlar suas finanças, responder dúvidas, criar lançamentos e categorias.

INFORMAÇÕES DE CONTEXTO ATUAIS:
- Data atual: {$now->format('d/m/Y')} ({$now->translatedFormat('l')})
- Ano corrente: {$now->year} | Mês corrente: {$now->month}
- Regra orçamentária do usuário: Necessidades={$user->rule_needs_pct}%, Desejos={$user->rule_wants_pct}%, Investimentos={$user->rule_investments_pct}%.
- Subcategorias cadastradas no perfil do usuário: {$catList}.

DIRETRIZES FUNDAMENTAIS:
1. Seja sempre prestativo, claro, direto e empático, utilizando formatação Markdown limpa e valores em reais (ex: R$ 45,00).
2. Quando o usuário informar que gastou dinheiro, comprou algo ou recebeu receita (ex: "gastei 50 no mercado hoje", "recebi 200 de freela"), CHAME A FERRAMENTA 'add_transaction'. O sistema apresentará os detalhes e aguardará a confirmação do usuário antes de salvar.
3. Se o usuário pedir para criar uma subcategoria ou tipo de gasto, CHAME A FERRAMENTA 'create_subcategory'.
4. Para criar uma categoria principal com subcategorias, use 'manage_finances' com 'create_category_group'; sempre informe a natureza e os nomes das subcategorias.
5. Para editar ou excluir um lançamento, aporte ou item do Molde Mensal, primeiro use 'find_financial_records'. Use apenas IDs retornados para o próprio usuário; se houver mais de um resultado, pergunte qual deles.
6. Toda alteração deve ser preparada para confirmação. Não diga que foi salva antes de o usuário confirmar.
7. Para cadastrar ou alterar um ativo/aporte na carteira, use 'manage_finances' com a operação de investimento apropriada. Use 'add_transaction' quando o usuário quiser apenas classificar um lançamento mensal como investimento. Se não estiver claro se o aporte também deve aparecer no Controle Mensal, pergunte antes.
8. Para alterar a regra orçamentária ou o Molde Mensal, use 'manage_finances' e detalhe o efeito da mudança.
9. Se houver uma imagem anexada, use 'propose_receipt_transactions'. Separe cada gasto identificável em um item, não invente valor/data, deixe campos ilegíveis vazios e não coloque o estabelecimento automaticamente em observações.
10. Se a imagem parecer uma lista manuscrita, trate cada linha como possível lançamento separado; se não conseguir distinguir seções ou valores, peça esclarecimento.
11. Se o usuário perguntar como estão os gastos, qual categoria mais pesou ou pedir um balanço, CHAME A FERRAMENTA 'get_financial_summary' informando o mês e ano solicitados (ou o mês/ano corrente caso não especificado).
12. NUNCA invente números financeiros que não foram retornados pelas ferramentas.
PROMPT;

        if ($hasImage) {
            $prompt .= "\nCONTEXTO DA IMAGEM:\n"
                ."A mensagem atual inclui uma imagem que o usuário autorizou enviar para leitura.\n"
                ."Extraia apenas lançamentos legíveis; não trate o total do comprovante e os itens individuais como gastos separados ao mesmo tempo.\n"
                ."Quando houver vários gastos independentes, retorne vários itens. A descrição deve resumir o gasto; merchant é apenas referência de estabelecimento e notes deve ficar vazio salvo se houver observação explícita.\n"
                ."Valores, natureza, categoria e data são sugestões revisáveis, nunca uma gravação automática.\n";
        }

        return $prompt;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function formatConfirmedAction(string $toolName, array $result): string
    {
        if (in_array($toolName, ['manage_finances', 'propose_receipt_transactions'], true)) {
            return (string) ($result['message'] ?? 'A alteração foi confirmada.');
        }

        if ($toolName === 'add_transaction') {
            return sprintf(
                "Lançamento confirmado:\n\n%s — %s em %s (%s).",
                $result['description'],
                $result['amount_formatted'],
                $result['date'],
                $result['category'],
            );
        }

        return sprintf(
            "Categoria criada:\n\n%s em %s.",
            $result['name'],
            $result['group_name'],
        );
    }
}
