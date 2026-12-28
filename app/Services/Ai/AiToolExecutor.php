<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\CategoryType;
use App\Models\ChatMessage;
use App\Models\User;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\TransactionRepositoryInterface;
use App\Services\CategoryService;
use App\Services\MonthlySummaryService;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AiToolExecutor
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly CategoryService $categoryService,
        private readonly MonthlySummaryService $monthlySummaryService,
    ) {}

    /**
     * Declaração formal das Skills para o Gemini (Function Calling)
     *
     * @return array<int, array<string, mixed>>
     */
    public function getToolDeclarations(): array
    {
        return [
            [
                'name' => 'add_transaction',
                'description' => 'Adiciona uma nova despesa ou receita financeira no mês e ano indicados.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'description' => [
                            'type' => 'STRING',
                            'description' => 'Descrição do lançamento (ex: Almoço Restaurante X, Farmácia São Paulo, Salário Mensal, Gasolina)',
                        ],
                        'amount' => [
                            'type' => 'NUMBER',
                            'description' => 'Valor em reais positivo (ex: 45.50 para R$ 45,50)',
                        ],
                        'nature' => [
                            'type' => 'STRING',
                            'enum' => ['income', 'fixed_expense', 'variable_expense', 'investment'],
                            'description' => 'Natureza financeira: income (receita), fixed_expense (despesa fixa), variable_expense (despesa variável), investment (investimento/aporte)',
                        ],
                        'category_name' => [
                            'type' => 'STRING',
                            'description' => 'Nome da subcategoria mais apropriada (ex: Alimentação, Moradia, Lazer, Saúde, Salário)',
                        ],
                        'date' => [
                            'type' => 'STRING',
                            'description' => 'Data do lançamento formato YYYY-MM-DD. Se o usuário falar "hoje", use a data de hoje.',
                        ],
                        'notes' => [
                            'type' => 'STRING',
                            'description' => 'Observação opcional',
                        ],
                    ],
                    'required' => ['description', 'amount', 'nature'],
                ],
            ],
            [
                'name' => 'create_subcategory',
                'description' => 'Cria uma nova subcategoria em um grupo existente (ex: criar Gasolina em Despesas Fixas, ou Cursos em Despesas Variáveis).',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'name' => [
                            'type' => 'STRING',
                            'description' => 'Nome da nova subcategoria (ex: Pet, Streaming, Farmácia, Consultoria)',
                        ],
                        'target_group' => [
                            'type' => 'STRING',
                            'description' => 'Nome da categoria/grupo de destino (ex: Despesas Variáveis, Despesas Fixas, Receitas, Investimentos)',
                        ],
                    ],
                    'required' => ['name', 'target_group'],
                ],
            ],
            [
                'name' => 'get_financial_summary',
                'description' => 'Consulta os números, saldos e gastos consolidados do usuário para um mês e ano específicos, incluindo total de receitas, despesas e distribuição 50-30-20.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'year' => [
                            'type' => 'INTEGER',
                            'description' => 'Ano com 4 dígitos (ex: 2026)',
                        ],
                        'month' => [
                            'type' => 'INTEGER',
                            'description' => 'Mês de 1 a 12',
                        ],
                    ],
                    'required' => ['year', 'month'],
                ],
            ],
        ];
    }

    /**
     * Executa a Tool solicitada pelo Gemini e retorna o resultado estruturado
     *
     * @param array<string, mixed> $args
     * @return array{result: array<string, mixed>, action_type: ?string, action_payload: ?array<string, mixed>}
     */
    public function execute(User $user, string $toolName, array $args): array
    {
        return match ($toolName) {
            'add_transaction' => $this->executeAddTransaction($user, $args),
            'create_subcategory' => $this->executeCreateSubcategory($user, $args),
            'get_financial_summary' => $this->executeGetFinancialSummary($user, $args),
            default => [
                'result' => ['error' => "Ferramenta {$toolName} não reconhecida."],
                'action_type' => null,
                'action_payload' => null,
            ],
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array{result: array<string, mixed>, action_type: string, action_payload: array<string, mixed>}
     */
    private function executeAddTransaction(User $user, array $args): array
    {
        $amount = (float) ($args['amount'] ?? 0);
        $amountCents = (int) round($amount * 100);
        $date = ! empty($args['date']) ? Carbon::parse($args['date']) : now();
        $description = trim((string) ($args['description'] ?? 'Lançamento via IA'));
        $nature = CategoryType::tryFrom((string) ($args['nature'] ?? 'variable_expense')) ?? CategoryType::VariableExpense;
        $categoryName = isset($args['category_name']) ? trim((string) $args['category_name']) : '';

        // Localiza a categoria mais compatível
        $userCategories = $this->categoryRepository->getAllByUser((int) $user->id, true);

        $matchedCategory = null;
        if ($categoryName !== '') {
            $matchedCategory = $userCategories->first(function ($cat) use ($categoryName) {
                return mb_stripos($cat->name, $categoryName) !== false || mb_stripos($categoryName, $cat->name) !== false;
            });
        }

        if (! $matchedCategory) {
            $matchedCategory = $userCategories->firstWhere('type', $nature);
        }

        if (! $matchedCategory) {
            // Cria uma categoria padrão caso nenhuma exista
            $matchedCategory = $this->categoryRepository->create([
                'user_id' => (int) $user->id,
                'name' => $categoryName !== '' ? $categoryName : 'Outros',
                'group_name' => $nature->shortLabel(),
                'type' => $nature->value,
                'is_active' => true,
            ]);
        }

        $transaction = $this->transactionRepository->create([
            'user_id' => (int) $user->id,
            'category_id' => $matchedCategory->id,
            'year' => (int) $date->year,
            'month' => (int) $date->month,
            'description' => $description,
            'amount_cents' => $amountCents,
            'occurred_on' => $date->format('Y-m-d'),
            'notes' => isset($args['notes']) ? trim((string) $args['notes']) : 'Criado via Assistente IA',
        ]);

        return [
            'result' => [
                'status' => 'success',
                'transaction_id' => $transaction->id,
                'description' => $transaction->description,
                'amount_formatted' => Money::format($amountCents),
                'category' => $matchedCategory->name,
                'group' => $matchedCategory->resolvedGroupName(),
                'date' => $date->format('d/m/Y'),
            ],
            'action_type' => 'transaction_created',
            'action_payload' => [
                'transaction_id' => $transaction->id,
                'description' => $transaction->description,
                'amount_formatted' => Money::format($amountCents),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{result: array<string, mixed>, action_type: string, action_payload: array<string, mixed>}
     */
    private function executeCreateSubcategory(User $user, array $args): array
    {
        $name = trim((string) ($args['name'] ?? ''));
        $targetGroup = trim((string) ($args['target_group'] ?? 'Despesas Variáveis'));

        // Normalização do grupo
        $grouped = $this->categoryService->listGroupedForUser($user);
        $matchedGroup = collect($grouped)->first(function ($g) use ($targetGroup) {
            return mb_stripos($g['group_name'], $targetGroup) !== false || mb_stripos($targetGroup, $g['group_name']) !== false;
        });

        $groupName = $matchedGroup['group_name'] ?? $targetGroup;
        $type = $matchedGroup['type'] ?? CategoryType::VariableExpense;
        $color = $matchedGroup['color'] ?? '#0d9488';

        $category = $this->categoryService->createForUser($user, [
            'name' => $name,
            'group_name' => $groupName,
            'type' => $type->value,
            'color' => $color,
        ]);

        return [
            'result' => [
                'status' => 'success',
                'category_id' => $category->id,
                'name' => $category->name,
                'group_name' => $groupName,
            ],
            'action_type' => 'subcategory_created',
            'action_payload' => [
                'category_id' => $category->id,
                'name' => $category->name,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{result: array<string, mixed>, action_type: null, action_payload: null}
     */
    private function executeGetFinancialSummary(User $user, array $args): array
    {
        $year = (int) ($args['year'] ?? now()->year);
        $month = (int) ($args['month'] ?? now()->month);

        $dashboard = $this->monthlySummaryService->getMonthlyDashboard($user, $year, $month);
        $totals = $dashboard['totals'];
        $rule = $dashboard['budget_rule'];

        $blocksData = [];
        foreach ($dashboard['blocks'] as $block) {
            $catSummaries = [];
            foreach ($block['categories'] as $catItem) {
                if ($catItem['subtotal_cents'] > 0) {
                    $catSummaries[] = [
                        'name' => $catItem['category']->name,
                        'subtotal' => Money::format($catItem['subtotal_cents']),
                    ];
                }
            }
            $blocksData[$block['group_name']] = [
                'subtotal' => Money::format($block['subtotal_cents']),
                'active_items' => $catSummaries,
            ];
        }

        return [
            'result' => [
                'month' => $dashboard['month_name'],
                'year' => $year,
                'income' => Money::format($totals['income_cents'] ?? 0),
                'fixed_expenses' => Money::format($totals['fixed_cents'] ?? 0),
                'variable_expenses' => Money::format($totals['variable_cents'] ?? 0),
                'investments' => Money::format($totals['investment_cents'] ?? 0),
                'net_balance' => Money::format($totals['balance_cents'] ?? 0),
                'balance_status' => $dashboard['balance_status']['badge'] ?? 'Calculado',
                'categories_breakdown' => $blocksData,
                'rule_50_30_20' => [
                    'needs_actual_pct' => $rule['needs']['actual_pct'] ?? 0,
                    'needs_target_pct' => $rule['needs']['target_pct'] ?? 50,
                    'wants_actual_pct' => $rule['wants']['actual_pct'] ?? 0,
                    'wants_target_pct' => $rule['wants']['target_pct'] ?? 30,
                    'investments_actual_pct' => $rule['investments']['actual_pct'] ?? 0,
                    'investments_target_pct' => $rule['investments']['target_pct'] ?? 20,
                ],
            ],
            'action_type' => null,
            'action_payload' => null,
        ];
    }

    /**
     * Desfaz uma ação executada pela IA
     */
    public function undo(User $user, ChatMessage $message): bool
    {
        if ($message->is_undone || (int) $message->user_id !== (int) $user->id) {
            return false;
        }

        $payload = $message->action_payload ?? [];

        if ($message->action_type === 'transaction_created' && isset($payload['transaction_id'])) {
            $tx = $this->transactionRepository->findForUser((int) $user->id, (int) $payload['transaction_id']);
            if ($tx) {
                $this->transactionRepository->delete($tx);
            }
        } elseif ($message->action_type === 'subcategory_created' && isset($payload['category_id'])) {
            $cat = $this->categoryRepository->findForUser((int) $user->id, (int) $payload['category_id']);
            if ($cat) {
                $this->categoryRepository->delete($cat);
            }
        }

        $message->update(['is_undone' => true]);

        return true;
    }
}
