<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\ChatMessage;
use App\Models\User;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\InvestmentRepositoryInterface;
use App\Repositories\Contracts\TransactionRepositoryInterface;
use App\Services\CategoryService;
use App\Services\InvestmentService;
use App\Services\MonthlySummaryService;
use App\Services\RecurringTemplateService;
use App\Services\TransactionService;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AiToolExecutor
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly CategoryService $categoryService,
        private readonly MonthlySummaryService $monthlySummaryService,
        private readonly TransactionService $transactionService,
        private readonly InvestmentService $investmentService,
        private readonly InvestmentRepositoryInterface $investmentRepository,
        private readonly RecurringTemplateService $recurringTemplateService,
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
            [
                'name' => 'find_financial_records',
                'description' => 'Busca lançamentos, aportes ou itens recorrentes do próprio usuário. Use antes de editar ou excluir algo e nunca invente IDs.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'record_type' => [
                            'type' => 'STRING',
                            'enum' => ['transaction', 'investment', 'recurring_template'],
                        ],
                        'search_term' => [
                            'type' => 'STRING',
                            'description' => 'Palavra ou descrição informada pelo usuário; deixe vazio para listar os mais recentes.',
                        ],
                        'year' => [
                            'type' => 'INTEGER',
                            'description' => 'Ano opcional; para lançamentos também pode informar o mês.',
                        ],
                        'month' => [
                            'type' => 'INTEGER',
                            'description' => 'Mês opcional, de 1 a 12.',
                        ],
                    ],
                    'required' => ['record_type'],
                ],
            ],
            [
                'name' => 'manage_finances',
                'description' => 'Prepara uma alteração financeira para confirmação explícita: criar grupo de categorias, editar ou excluir lançamento, alterar metas, gerenciar molde mensal ou gerenciar aporte na carteira.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'operation' => [
                            'type' => 'STRING',
                            'enum' => [
                                'create_category_group',
                                'update_transaction',
                                'delete_transaction',
                                'update_budget_rule',
                                'create_recurring_template',
                                'update_recurring_template',
                                'delete_recurring_template',
                                'create_investment',
                                'update_investment',
                                'delete_investment',
                            ],
                        ],
                        'transaction_id' => ['type' => 'INTEGER'],
                        'template_id' => ['type' => 'INTEGER'],
                        'investment_id' => ['type' => 'INTEGER'],
                        'group_name' => ['type' => 'STRING'],
                        'subcategories' => [
                            'type' => 'ARRAY',
                            'items' => ['type' => 'STRING'],
                        ],
                        'category_name' => ['type' => 'STRING'],
                        'nature' => [
                            'type' => 'STRING',
                            'enum' => ['income', 'fixed_expense', 'variable_expense', 'investment'],
                        ],
                        'description' => ['type' => 'STRING'],
                        'amount' => ['type' => 'NUMBER'],
                        'date' => ['type' => 'STRING'],
                        'notes' => ['type' => 'STRING'],
                        'rule_needs_pct' => ['type' => 'INTEGER'],
                        'rule_wants_pct' => ['type' => 'INTEGER'],
                        'rule_investments_pct' => ['type' => 'INTEGER'],
                        'asset_name' => ['type' => 'STRING'],
                        'asset_type' => ['type' => 'STRING'],
                        'institution' => ['type' => 'STRING'],
                        'sync_monthly' => ['type' => 'BOOLEAN'],
                    ],
                    'required' => ['operation'],
                ],
            ],
            [
                'name' => 'propose_receipt_transactions',
                'description' => 'Extrai da imagem uma lista de possíveis lançamentos para revisão. Não cria registros; deixe em branco o que não estiver legível e nunca invente valores ou datas.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'items' => [
                            'type' => 'ARRAY',
                            'items' => [
                                'type' => 'OBJECT',
                                'properties' => [
                                    'description' => ['type' => 'STRING'],
                                    'amount' => ['type' => 'NUMBER'],
                                    'nature' => [
                                        'type' => 'STRING',
                                        'enum' => ['income', 'fixed_expense', 'variable_expense', 'investment'],
                                    ],
                                    'category_name' => ['type' => 'STRING'],
                                    'date' => ['type' => 'STRING'],
                                    'notes' => ['type' => 'STRING'],
                                    'merchant' => ['type' => 'STRING'],
                                ],
                            ],
                        ],
                    ],
                    'required' => ['items'],
                ],
            ],
        ];
    }

    /**
     * Executa a Tool solicitada pelo Gemini e retorna o resultado estruturado
     *
     * @param  array<string, mixed>  $args
     * @return array{result: array<string, mixed>, action_type: ?string, action_payload: ?array<string, mixed>}
     */
    public function execute(User $user, string $toolName, array $args): array
    {
        return match ($toolName) {
            'add_transaction' => $this->executeAddTransaction($user, $args),
            'create_subcategory' => $this->executeCreateSubcategory($user, $args),
            'get_financial_summary' => $this->executeGetFinancialSummary($user, $args),
            'find_financial_records' => $this->executeFindFinancialRecords($user, $args),
            'manage_finances' => $this->executeManageFinances($user, $args),
            'propose_receipt_transactions' => $this->executeReceiptTransactions($user, $args),
            default => [
                'result' => ['error' => "Ferramenta {$toolName} não reconhecida."],
                'action_type' => null,
                'action_payload' => null,
            ],
        };
    }

    public function isMutationTool(string $toolName): bool
    {
        return in_array($toolName, [
            'add_transaction',
            'create_subcategory',
            'manage_finances',
            'propose_receipt_transactions',
        ], true);
    }

    /**
     * Validate and describe a write action without changing user data.
     *
     * @param  array<string, mixed>  $args
     * @return array{action_type: string, action_payload: array<string, mixed>, content: string}
     *
     * @throws ValidationException
     */
    public function prepareForConfirmation(User $user, string $toolName, array $args): array
    {
        return match ($toolName) {
            'add_transaction' => $this->prepareTransaction($user, $args),
            'create_subcategory' => $this->prepareSubcategory($user, $args),
            'manage_finances' => $this->prepareManageFinances($user, $args),
            'propose_receipt_transactions' => $this->prepareReceiptTransactions($user, $args),
            default => throw ValidationException::withMessages([
                'action' => 'Esta ação não pode ser preparada para confirmação.',
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{result: array<string, mixed>, action_type: string, action_payload: array<string, mixed>}
     */
    private function executeAddTransaction(User $user, array $args): array
    {
        $amountCents = Money::toCents($args['amount']);
        $date = ! empty($args['date']) ? Carbon::parse($args['date']) : now();
        $description = trim((string) $args['description']);
        $nature = CategoryType::from((string) $args['nature']);
        $categoryName = isset($args['category_name']) ? trim((string) $args['category_name']) : '';

        $matchedCategory = $this->matchTransactionCategory($user, $categoryName, $nature);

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
     * @param  array<string, mixed>  $args
     * @return array{result: array<string, mixed>, action_type: string, action_payload: array<string, mixed>}
     */
    private function executeCreateSubcategory(User $user, array $args): array
    {
        $name = trim((string) ($args['name'] ?? ''));
        $targetGroup = trim((string) ($args['target_group'] ?? 'Despesas Variáveis'));
        $grouped = $this->categoryService->listGroupedForUser($user);
        $matchedGroup = collect($grouped)->first(function ($g) use ($targetGroup) {
            return mb_stripos($g['group_name'], $targetGroup) !== false || mb_stripos($targetGroup, $g['group_name']) !== false;
        });

        if (! $matchedGroup) {
            throw ValidationException::withMessages([
                'target_group' => 'Escolha um grupo de categorias existente.',
            ]);
        }

        $category = $this->categoryService->createForUser($user, [
            'name' => $name,
            'group_name' => $matchedGroup['group_name'],
            'type' => $matchedGroup['type']->value,
            'color' => $matchedGroup['color'],
        ]);

        return [
            'result' => [
                'status' => 'success',
                'category_id' => $category->id,
                'name' => $category->name,
                'group_name' => $matchedGroup['group_name'],
            ],
            'action_type' => 'subcategory_created',
            'action_payload' => [
                'category_id' => $category->id,
                'name' => $category->name,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{action_type: string, action_payload: array<string, mixed>, content: string}
     *
     * @throws ValidationException
     */
    private function prepareTransaction(User $user, array $args): array
    {
        $normalized = Validator::make([
            'description' => $args['description'] ?? null,
            'amount' => $args['amount'] ?? null,
            'nature' => $args['nature'] ?? null,
            'category_name' => $args['category_name'] ?? null,
            'date' => $args['date'] ?? now()->toDateString(),
            'notes' => $args['notes'] ?? null,
        ], [
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'nature' => ['required', Rule::enum(CategoryType::class)],
            'category_name' => ['nullable', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        $normalized['description'] = trim($normalized['description']);
        $normalized['category_name'] = trim((string) ($normalized['category_name'] ?? ''));
        $amountCents = Money::toCents($normalized['amount']);
        $normalized['amount'] = Money::toDecimalString($amountCents);

        if ($amountCents <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'O valor precisa ser maior que zero.',
            ]);
        }

        $nature = CategoryType::from($normalized['nature']);
        $category = $this->matchTransactionCategory($user, $normalized['category_name'], $nature);
        $categoryLabel = $category?->name ?? ($normalized['category_name'] ?: $nature->label());
        $categoryNote = $category
            ? "na categoria existente \"{$categoryLabel}\""
            : "criando a categoria \"{$categoryLabel}\" como {$nature->label()}";
        $date = Carbon::createFromFormat('Y-m-d', $normalized['date'])->format('d/m/Y');
        $amount = Money::format($amountCents);

        return [
            'action_type' => 'pending_add_transaction',
            'action_payload' => [
                'tool_name' => 'add_transaction',
                'args' => $normalized,
            ],
            'content' => "Confirme antes de continuar:\n\nRegistrar \"{$normalized['description']}\" no valor de {$amount}, {$categoryNote}, em {$date}.",
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{action_type: string, action_payload: array<string, mixed>, content: string}
     *
     * @throws ValidationException
     */
    private function prepareSubcategory(User $user, array $args): array
    {
        $normalized = Validator::make([
            'name' => $args['name'] ?? null,
            'target_group' => $args['target_group'] ?? null,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'target_group' => ['required', 'string', 'max:255'],
        ])->validate();

        $normalized['name'] = trim($normalized['name']);
        $normalized['target_group'] = trim($normalized['target_group']);
        $grouped = $this->categoryService->listGroupedForUser($user);
        $matchedGroup = collect($grouped)->first(function (array $group) use ($normalized): bool {
            return mb_stripos($group['group_name'], $normalized['target_group']) !== false
                || mb_stripos($normalized['target_group'], $group['group_name']) !== false;
        });
        if (! $matchedGroup) {
            throw ValidationException::withMessages([
                'target_group' => 'Escolha um grupo de categorias existente. Para criar um grupo novo, peça para criar uma categoria principal.',
            ]);
        }

        return [
            'action_type' => 'pending_create_subcategory',
            'action_payload' => [
                'tool_name' => 'create_subcategory',
                'group_name' => $matchedGroup['group_name'],
                'args' => $normalized,
            ],
            'content' => "Confirme antes de continuar:\n\nCriar a subcategoria \"{$normalized['name']}\" dentro do grupo \"{$matchedGroup['group_name']}\".",
        ];
    }

    private function matchTransactionCategory(User $user, string $categoryName, CategoryType $nature): ?Category
    {
        $userCategories = $this->categoryRepository->getAllByUser((int) $user->id, true);

        if ($categoryName !== '') {
            $matchedCategory = $userCategories->first(function ($category) use ($categoryName): bool {
                return mb_stripos($category->name, $categoryName) !== false
                    || mb_stripos($categoryName, $category->name) !== false;
            });

            if ($matchedCategory) {
                return $matchedCategory;
            }
        }

        return $userCategories->first(fn ($category): bool => $category->type === $nature);
    }

    /**
     * @param  array<string, mixed>  $args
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
                'balance_status' => $totals['status_badge'] ?? 'Calculado',
                'categories_breakdown' => $blocksData,
                'rule_50_30_20' => [
                    'needs_actual_pct' => $rule['buckets']['needs']['actual_pct_of_income'] ?? 0,
                    'needs_target_pct' => $rule['buckets']['needs']['target_pct'] ?? 50,
                    'wants_actual_pct' => $rule['buckets']['wants']['actual_pct_of_income'] ?? 0,
                    'wants_target_pct' => $rule['buckets']['wants']['target_pct'] ?? 30,
                    'investments_actual_pct' => $rule['buckets']['investments']['actual_pct_of_income'] ?? 0,
                    'investments_target_pct' => $rule['buckets']['investments']['target_pct'] ?? 20,
                ],
            ],
            'action_type' => null,
            'action_payload' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{result: array<string, mixed>, action_type: null, action_payload: null}
     */
    private function executeFindFinancialRecords(User $user, array $args): array
    {
        $validated = Validator::make($args, [
            'record_type' => ['required', Rule::in(['transaction', 'investment', 'recurring_template'])],
            'search_term' => ['nullable', 'string', 'max:100'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ])->validate();

        $userId = (int) $user->id;
        $year = (int) ($validated['year'] ?? now()->year);
        $month = isset($validated['month']) ? (int) $validated['month'] : null;
        $term = trim((string) ($validated['search_term'] ?? ''));

        $records = match ($validated['record_type']) {
            'transaction' => $this->searchTransactions($userId, $year, $month, $term),
            'investment' => $this->investmentRepository->getByYear($userId, $year)
                ->filter(fn ($record): bool => $this->matchesSearch($term, [
                    $record->name,
                    $record->asset_type,
                    $record->institution,
                    $record->notes,
                ]))
                ->take(10)
                ->map(fn ($record): array => [
                    'id' => (int) $record->id,
                    'name' => $record->name,
                    'asset_type' => $record->asset_type,
                    'institution' => $record->institution,
                    'amount' => Money::format((int) $record->amount_cents),
                    'date' => $record->date->format('Y-m-d'),
                    'notes' => $record->notes,
                    'has_monthly_transaction' => $record->transaction_id !== null,
                ])
                ->values()
                ->all(),
            'recurring_template' => $this->recurringTemplateService->listForUser($user)
                ->filter(fn ($record): bool => $this->matchesSearch($term, [
                    $record->description,
                    $record->notes,
                    $record->category?->name,
                ]))
                ->take(10)
                ->map(fn ($record): array => [
                    'id' => (int) $record->id,
                    'description' => $record->description,
                    'amount' => Money::format((int) $record->amount_cents),
                    'category_name' => $record->category?->name,
                    'is_active' => $record->is_active,
                    'notes' => $record->notes,
                ])
                ->values()
                ->all(),
        };

        return [
            'result' => [
                'record_type' => $validated['record_type'],
                'year' => $year,
                'month' => $month,
                'records' => $records,
            ],
            'action_type' => null,
            'action_payload' => null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function searchTransactions(int $userId, int $year, ?int $month, string $term): array
    {
        $transactions = $month
            ? $this->transactionRepository->getByMonth($userId, $year, $month)
            : $this->transactionRepository->getByYear($userId, $year);

        return $transactions
            ->filter(fn ($record): bool => $this->matchesSearch($term, [
                $record->description,
                $record->notes,
                $record->category?->name,
            ]))
            ->take(10)
            ->map(fn ($record): array => [
                'id' => (int) $record->id,
                'description' => $record->description,
                'amount' => Money::format((int) $record->amount_cents),
                'category_name' => $record->category?->name,
                'nature' => $record->category?->type?->value,
                'date' => $record->occurred_on?->format('Y-m-d')
                    ?? sprintf('%04d-%02d-01', $record->year, $record->month),
                'notes' => $record->notes,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string|null>  $values
     */
    private function matchesSearch(string $term, array $values): bool
    {
        if ($term === '') {
            return true;
        }

        foreach ($values as $value) {
            if ($value !== null && mb_stripos($value, $term) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{action_type: string, action_payload: array<string, mixed>, content: string}
     */
    private function prepareManageFinances(User $user, array $args): array
    {
        $operation = (string) ($args['operation'] ?? '');
        $normalized = match ($operation) {
            'create_category_group' => $this->prepareCategoryGroup($args),
            'update_transaction' => $this->prepareTransactionUpdate($user, $args),
            'delete_transaction' => $this->prepareTransactionDelete($user, $args),
            'update_budget_rule' => $this->prepareBudgetRuleUpdate($user, $args),
            'create_recurring_template' => $this->prepareRecurringCreate($user, $args),
            'update_recurring_template' => $this->prepareRecurringUpdate($user, $args),
            'delete_recurring_template' => $this->prepareRecurringDelete($user, $args),
            'create_investment' => $this->prepareInvestmentCreate($args),
            'update_investment' => $this->prepareInvestmentUpdate($user, $args),
            'delete_investment' => $this->prepareInvestmentDelete($user, $args),
            default => throw ValidationException::withMessages([
                'operation' => 'Ação financeira não reconhecida.',
            ]),
        };

        return [
            'action_type' => 'pending_manage_finances',
            'action_payload' => [
                'tool_name' => 'manage_finances',
                'args' => ['operation' => $operation] + $normalized['args'],
            ],
            'content' => "Confira os detalhes antes de confirmar:\n\n".$normalized['content'],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{args: array<string, mixed>, content: string}
     */
    private function prepareCategoryGroup(array $args): array
    {
        $validated = Validator::make($args, [
            'group_name' => ['required', 'string', 'max:100'],
            'nature' => ['required', Rule::enum(CategoryType::class)],
            'subcategories' => ['required', 'array', 'min:1', 'max:20'],
            'subcategories.*' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
        ])->validate();

        $validated['group_name'] = trim($validated['group_name']);
        $validated['subcategories'] = array_values(array_map('trim', $validated['subcategories']));
        $normalizedNames = array_map('mb_strtolower', $validated['subcategories']);
        if (count(array_unique($normalizedNames)) !== count($normalizedNames)) {
            throw ValidationException::withMessages([
                'subcategories' => 'As subcategorias precisam ter nomes diferentes.',
            ]);
        }

        return [
            'args' => $validated,
            'content' => sprintf(
                'Criar a categoria principal "%s" como %s, com estas subcategorias: %s.',
                $validated['group_name'],
                CategoryType::from($validated['nature'])->label(),
                implode(', ', $validated['subcategories']),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{args: array<string, mixed>, content: string}
     */
    private function prepareTransactionUpdate(User $user, array $args): array
    {
        $validated = Validator::make($args, [
            'transaction_id' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'nature' => ['required', Rule::enum(CategoryType::class)],
            'category_name' => ['required', 'string', 'max:100'],
            'date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $transaction = $this->findTransaction($user, (int) $validated['transaction_id']);
        if ($this->investmentRepository->findByTransactionForUser((int) $user->id, (int) $transaction->id)) {
            throw ValidationException::withMessages([
                'transaction_id' => 'Este lançamento está vinculado a um aporte. Edite o aporte na carteira para manter os dois registros sincronizados.',
            ]);
        }
        $category = $this->findCategory($user, $validated['category_name'], CategoryType::from($validated['nature']));
        $validated['description'] = trim($validated['description']);
        $validated['category_name'] = $category->name;
        $validated['amount'] = Money::toDecimalString(Money::toCents((string) $validated['amount']));
        $validated['notes'] = isset($validated['notes']) ? trim((string) $validated['notes']) : null;

        return [
            'args' => $validated,
            'content' => sprintf(
                'Editar "%s" (%s, %s) para "%s", %s, %s, em %s.',
                $transaction->description,
                Money::format((int) $transaction->amount_cents),
                $transaction->occurred_on?->format('d/m/Y') ?? "{$transaction->month}/{$transaction->year}",
                $validated['description'],
                Money::format(Money::toCents($validated['amount'])),
                $category->name,
                Carbon::parse($validated['date'])->format('d/m/Y'),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{args: array<string, mixed>, content: string}
     */
    private function prepareTransactionDelete(User $user, array $args): array
    {
        $validated = Validator::make($args, [
            'transaction_id' => ['required', 'integer', 'min:1'],
        ])->validate();
        $transaction = $this->findTransaction($user, (int) $validated['transaction_id']);

        $content = sprintf(
            'Excluir o lançamento "%s" de %s, em %s (%s)?',
            $transaction->description,
            Money::format((int) $transaction->amount_cents),
            $transaction->occurred_on?->format('d/m/Y') ?? "{$transaction->month}/{$transaction->year}",
            $transaction->category?->name ?? 'sem categoria',
        );

        if ($transaction->recurring_template_id) {
            $content .= ' Isso remove somente este lançamento; o molde continuará ativo e poderá gerar lançamentos em outros meses.';
        }

        if ($user->investments()->where('transaction_id', $transaction->id)->exists()) {
            $content .= ' O aporte correspondente permanecerá na carteira de investimentos.';
        }

        return [
            'args' => $validated,
            'content' => $content,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{args: array<string, mixed>, content: string}
     */
    private function prepareBudgetRuleUpdate(User $user, array $args): array
    {
        $validator = Validator::make($args, [
            'rule_needs_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'rule_wants_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'rule_investments_pct' => ['required', 'integer', 'min:0', 'max:100'],
        ]);
        $validator->after(function ($validator) use ($args): void {
            $sum = (int) ($args['rule_needs_pct'] ?? 0)
                + (int) ($args['rule_wants_pct'] ?? 0)
                + (int) ($args['rule_investments_pct'] ?? 0);

            if ($sum !== 100) {
                $validator->errors()->add('rule_needs_pct', 'A soma das metas precisa ser exatamente 100%.');
            }
        });
        $validated = $validator->validate();

        return [
            'args' => $validated,
            'content' => sprintf(
                'Alterar a regra de %d/%d/%d%% para %d/%d/%d%% (necessidades/desejos/investimentos)?',
                $user->rule_needs_pct,
                $user->rule_wants_pct,
                $user->rule_investments_pct,
                $validated['rule_needs_pct'],
                $validated['rule_wants_pct'],
                $validated['rule_investments_pct'],
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{args: array<string, mixed>, content: string}
     */
    private function prepareRecurringCreate(User $user, array $args): array
    {
        $validated = Validator::make($args, [
            'category_name' => ['required', 'string', 'max:100'],
            'nature' => ['required', Rule::enum(CategoryType::class)],
            'description' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $category = $this->findCategory($user, $validated['category_name'], CategoryType::from($validated['nature']));
        $validated['category_name'] = $category->name;
        $validated['amount'] = Money::toDecimalString(Money::toCents((string) $validated['amount']));
        $validated['description'] = trim($validated['description']);
        $validated['notes'] = isset($validated['notes']) ? trim((string) $validated['notes']) : null;

        return [
            'args' => $validated,
            'content' => sprintf(
                'Adicionar ao Molde Mensal "%s" no valor de %s, na categoria %s. Ele poderá gerar lançamentos ao abrir meses futuros.',
                $validated['description'],
                Money::format(Money::toCents($validated['amount'])),
                $category->name,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{args: array<string, mixed>, content: string}
     */
    private function prepareRecurringUpdate(User $user, array $args): array
    {
        $validated = Validator::make($args, [
            'template_id' => ['required', 'integer', 'min:1'],
            'category_name' => ['required', 'string', 'max:100'],
            'nature' => ['required', Rule::enum(CategoryType::class)],
            'description' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $template = $this->findRecurringTemplate($user, (int) $validated['template_id']);
        $category = $this->findCategory($user, $validated['category_name'], CategoryType::from($validated['nature']));
        $validated['category_name'] = $category->name;
        $validated['amount'] = Money::toDecimalString(Money::toCents((string) $validated['amount']));
        $validated['description'] = trim($validated['description']);
        $validated['notes'] = isset($validated['notes']) ? trim((string) $validated['notes']) : null;

        return [
            'args' => $validated,
            'content' => sprintf(
                'Atualizar o molde "%s" de %s para "%s", %s, na categoria %s. Lançamentos já gerados não serão alterados.',
                $template->description,
                Money::format((int) $template->amount_cents),
                $validated['description'],
                Money::format(Money::toCents($validated['amount'])),
                $category->name,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{args: array<string, mixed>, content: string}
     */
    private function prepareRecurringDelete(User $user, array $args): array
    {
        $validated = Validator::make($args, [
            'template_id' => ['required', 'integer', 'min:1'],
        ])->validate();
        $template = $this->findRecurringTemplate($user, (int) $validated['template_id']);

        return [
            'args' => $validated,
            'content' => sprintf(
                'Remover do Molde Mensal "%s" (%s). Lançamentos já gerados em meses anteriores permanecerão no histórico.',
                $template->description,
                Money::format((int) $template->amount_cents),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{args: array<string, mixed>, content: string}
     */
    private function prepareInvestmentCreate(array $args): array
    {
        $validated = Validator::make($args, [
            'asset_name' => ['required', 'string', 'max:120'],
            'asset_type' => ['required', 'string', 'max:60'],
            'institution' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'sync_monthly' => ['required', 'boolean'],
        ])->validate();
        $validated['asset_name'] = trim($validated['asset_name']);
        $validated['amount'] = Money::toDecimalString(Money::toCents((string) $validated['amount']));

        $content = sprintf(
            'Registrar o aporte "%s" (%s) de %s em %s.',
            $validated['asset_name'],
            $validated['asset_type'],
            Money::format(Money::toCents($validated['amount'])),
            Carbon::parse($validated['date'])->format('d/m/Y'),
        );
        $content .= $validated['sync_monthly']
            ? ' Também será criada a saída vinculada no Controle Mensal.'
            : ' O aporte ficará somente na carteira de investimentos.';

        return [
            'args' => $validated,
            'content' => $content,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{args: array<string, mixed>, content: string}
     */
    private function prepareInvestmentUpdate(User $user, array $args): array
    {
        $validated = Validator::make($args, [
            'investment_id' => ['required', 'integer', 'min:1'],
            'asset_name' => ['required', 'string', 'max:120'],
            'asset_type' => ['required', 'string', 'max:60'],
            'institution' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
        ])->validate();
        $investment = $this->investmentRepository->findForUser((int) $user->id, (int) $validated['investment_id']);
        if (! $investment) {
            throw ValidationException::withMessages(['investment_id' => 'Aporte não encontrado no seu perfil.']);
        }
        $validated['asset_name'] = trim($validated['asset_name']);
        $validated['amount'] = Money::toDecimalString(Money::toCents((string) $validated['amount']));

        return [
            'args' => $validated,
            'content' => sprintf(
                'Editar o aporte "%s" (%s) para "%s", %s, em %s. Se estiver sincronizado, o lançamento mensal vinculado também será atualizado.',
                $investment->name,
                Money::format((int) $investment->amount_cents),
                $validated['asset_name'],
                Money::format(Money::toCents($validated['amount'])),
                Carbon::parse($validated['date'])->format('d/m/Y'),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{args: array<string, mixed>, content: string}
     */
    private function prepareInvestmentDelete(User $user, array $args): array
    {
        $validated = Validator::make($args, [
            'investment_id' => ['required', 'integer', 'min:1'],
        ])->validate();
        $investment = $this->investmentRepository->findForUser((int) $user->id, (int) $validated['investment_id']);
        if (! $investment) {
            throw ValidationException::withMessages(['investment_id' => 'Aporte não encontrado no seu perfil.']);
        }

        $content = sprintf(
            'Excluir o aporte "%s" de %s em %s?',
            $investment->name,
            Money::format((int) $investment->amount_cents),
            $investment->date->format('d/m/Y'),
        );
        if ($investment->transaction_id) {
            $content .= ' O lançamento mensal vinculado também será removido.';
        }

        return [
            'args' => $validated,
            'content' => $content,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{result: array<string, mixed>, action_type: string, action_payload: ?array<string, mixed>}
     */
    private function executeManageFinances(User $user, array $args): array
    {
        $prepared = $this->prepareManageFinances($user, $args);
        $validated = $prepared['action_payload']['args'];
        $operation = $validated['operation'];

        $message = match ($operation) {
            'create_category_group' => $this->createCategoryGroup($user, $validated),
            'update_transaction' => $this->updateTransaction($user, $validated),
            'delete_transaction' => $this->deleteTransaction($user, $validated),
            'update_budget_rule' => $this->updateBudgetRule($user, $validated),
            'create_recurring_template' => $this->createRecurringTemplate($user, $validated),
            'update_recurring_template' => $this->updateRecurringTemplate($user, $validated),
            'delete_recurring_template' => $this->deleteRecurringTemplate($user, $validated),
            'create_investment' => $this->createInvestment($user, $validated),
            'update_investment' => $this->updateInvestment($user, $validated),
            'delete_investment' => $this->deleteInvestment($user, $validated),
        };

        return [
            'result' => ['message' => $message],
            'action_type' => 'finance_action_completed',
            'action_payload' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function createCategoryGroup(User $user, array $args): string
    {
        $this->categoryService->createForUser($user, [
            'group_name' => $args['group_name'],
            'name' => $args['subcategories'][0],
            'items' => $args['subcategories'],
            'type' => $args['nature'],
        ]);

        return sprintf(
            'Categoria principal "%s" criada com %d subcategoria(s).',
            $args['group_name'],
            count($args['subcategories']),
        );
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function updateTransaction(User $user, array $args): string
    {
        $category = $this->findCategory($user, $args['category_name'], CategoryType::from($args['nature']));
        $transaction = $this->transactionService->updateForUser($user, (int) $args['transaction_id'], [
            'category_id' => $category->id,
            'description' => $args['description'],
            'amount' => $args['amount'],
            'occurred_on' => $args['date'],
            'notes' => $args['notes'] ?? null,
        ]);

        return sprintf(
            'Lançamento "%s" atualizado para %s em %s.',
            $transaction->description,
            Money::format((int) $transaction->amount_cents),
            $transaction->occurred_on?->format('d/m/Y') ?? "{$transaction->month}/{$transaction->year}",
        );
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function deleteTransaction(User $user, array $args): string
    {
        $transaction = $this->findTransaction($user, (int) $args['transaction_id']);
        $description = $transaction->description;
        $this->transactionService->deleteForUser($user, (int) $transaction->id);

        return "Lançamento \"{$description}\" excluído.";
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function updateBudgetRule(User $user, array $args): string
    {
        $user->update([
            'rule_needs_pct' => $args['rule_needs_pct'],
            'rule_wants_pct' => $args['rule_wants_pct'],
            'rule_investments_pct' => $args['rule_investments_pct'],
        ]);

        return sprintf(
            'Regra orçamentária atualizada para %d%% de necessidades, %d%% de desejos e %d%% de investimentos.',
            $args['rule_needs_pct'],
            $args['rule_wants_pct'],
            $args['rule_investments_pct'],
        );
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function createRecurringTemplate(User $user, array $args): string
    {
        $category = $this->findCategory($user, $args['category_name'], CategoryType::from($args['nature']));
        $template = $this->recurringTemplateService->createForUser($user, [
            'category_id' => $category->id,
            'description' => $args['description'],
            'amount' => $args['amount'],
            'notes' => $args['notes'] ?? null,
        ]);

        return sprintf(
            'Molde mensal "%s" criado no valor de %s.',
            $template->description,
            Money::format((int) $template->amount_cents),
        );
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function updateRecurringTemplate(User $user, array $args): string
    {
        $category = $this->findCategory($user, $args['category_name'], CategoryType::from($args['nature']));
        $template = $this->recurringTemplateService->updateForUser($user, (int) $args['template_id'], [
            'category_id' => $category->id,
            'description' => $args['description'],
            'amount' => $args['amount'],
            'notes' => $args['notes'] ?? null,
            ...array_key_exists('is_active', $args) ? ['is_active' => $args['is_active']] : [],
        ]);

        return sprintf(
            'Molde mensal "%s" atualizado para %s.',
            $template->description,
            Money::format((int) $template->amount_cents),
        );
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function deleteRecurringTemplate(User $user, array $args): string
    {
        $template = $this->findRecurringTemplate($user, (int) $args['template_id']);
        $description = $template->description;
        $this->recurringTemplateService->deleteForUser($user, (int) $template->id);

        return "Molde mensal \"{$description}\" removido. Lançamentos já gerados foram preservados.";
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function createInvestment(User $user, array $args): string
    {
        $investment = $this->investmentService->createForUser($user, [
            'name' => $args['asset_name'],
            'asset_type' => $args['asset_type'],
            'institution' => $args['institution'] ?? null,
            'amount' => $args['amount'],
            'date' => $args['date'],
            'notes' => $args['notes'] ?? null,
            'sync_monthly' => $args['sync_monthly'],
        ]);

        return sprintf(
            'Aporte "%s" registrado na carteira por %s%s.',
            $investment->name,
            Money::format((int) $investment->amount_cents),
            $investment->transaction_id ? ', com saída vinculada no Controle Mensal' : '',
        );
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function updateInvestment(User $user, array $args): string
    {
        $investment = $this->investmentService->updateForUser($user, (int) $args['investment_id'], [
            'name' => $args['asset_name'],
            'asset_type' => $args['asset_type'],
            'institution' => $args['institution'] ?? null,
            'amount' => $args['amount'],
            'date' => $args['date'],
            'notes' => $args['notes'] ?? null,
        ]);

        return sprintf(
            'Aporte "%s" atualizado para %s.',
            $investment->name,
            Money::format((int) $investment->amount_cents),
        );
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function deleteInvestment(User $user, array $args): string
    {
        $investment = $this->investmentRepository->findForUser((int) $user->id, (int) $args['investment_id']);
        if (! $investment) {
            throw ValidationException::withMessages(['investment_id' => 'Aporte não encontrado no seu perfil.']);
        }
        $name = $investment->name;
        $this->investmentService->deleteForUser($user, (int) $investment->id);

        return "Aporte \"{$name}\" excluído da carteira.";
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{action_type: string, action_payload: array<string, mixed>, content: string}
     */
    private function prepareReceiptTransactions(User $user, array $args): array
    {
        $validated = Validator::make($args, [
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*' => ['array'],
            'items.*.description' => ['nullable', 'string', 'max:150'],
            'items.*.amount' => ['nullable', 'numeric', 'min:0.01', 'max:999999999'],
            'items.*.nature' => ['nullable', Rule::enum(CategoryType::class)],
            'items.*.category_name' => ['nullable', 'string', 'max:100'],
            'items.*.date' => ['nullable', 'date_format:Y-m-d'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'items.*.merchant' => ['nullable', 'string', 'max:100'],
        ])->validate();

        $items = [];
        foreach ($validated['items'] as $item) {
            $nature = isset($item['nature']) ? CategoryType::from($item['nature']) : null;
            $categoryName = trim((string) ($item['category_name'] ?? ''));
            if ($nature) {
                $category = $this->matchTransactionCategory($user, $categoryName, $nature);
                $categoryName = $category?->name ?? '';
            }

            $items[] = [
                'description' => trim((string) ($item['description'] ?? '')),
                'amount' => isset($item['amount'])
                    ? Money::toDecimalString(Money::toCents((string) $item['amount']))
                    : '',
                'nature' => $nature?->value ?? '',
                'category_name' => $categoryName,
                'date' => (string) ($item['date'] ?? ''),
                'notes' => trim((string) ($item['notes'] ?? '')),
                'merchant' => trim((string) ($item['merchant'] ?? '')),
            ];
        }

        return [
            'action_type' => 'pending_receipt_transactions',
            'action_payload' => [
                'tool_name' => 'propose_receipt_transactions',
                'args' => ['items' => $items],
            ],
            'content' => sprintf(
                'Encontrei %d possível(is) lançamento(s). Revise e corrija os campos antes de salvar. O estabelecimento é apenas uma informação auxiliar; não será gravado automaticamente nas observações.',
                count($items),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{result: array<string, mixed>, action_type: string, action_payload: array<string, mixed>}
     */
    private function executeReceiptTransactions(User $user, array $args): array
    {
        $validated = Validator::make($args, [
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*' => ['required', 'array'],
            'items.*.description' => ['required', 'string', 'max:150'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'items.*.nature' => ['required', Rule::enum(CategoryType::class)],
            'items.*.category_name' => ['required', 'string', 'max:100'],
            'items.*.date' => ['required', 'date_format:Y-m-d'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $transactionIds = DB::transaction(function () use ($user, $validated): array {
            $ids = [];
            foreach ($validated['items'] as $item) {
                $nature = CategoryType::from($item['nature']);
                $category = $this->categoryRepository->findByNameAndType(
                    (int) $user->id,
                    trim((string) ($item['category_name'] ?? '')),
                    $nature,
                );

                if (! $category) {
                    throw ValidationException::withMessages([
                        'items' => "A categoria selecionada não existe ou não corresponde à natureza {$nature->label()}.",
                    ]);
                }

                $date = Carbon::createFromFormat('Y-m-d', $item['date']);
                $transaction = $this->transactionService->createForUser($user, [
                    'category_id' => $category->id,
                    'year' => $date->year,
                    'month' => $date->month,
                    'occurred_on' => $date->toDateString(),
                    'description' => trim($item['description']),
                    'amount' => $item['amount'],
                    'notes' => trim((string) ($item['notes'] ?? '')) ?: null,
                ]);
                $ids[] = (int) $transaction->id;
            }

            return $ids;
        });

        return [
            'result' => [
                'message' => count($transactionIds).' lançamento(s) do comprovante foram registrados.',
                'transaction_ids' => $transactionIds,
            ],
            'action_type' => 'receipt_transactions_created',
            'action_payload' => ['transaction_ids' => $transactionIds],
        ];
    }

    private function findTransaction(User $user, int $id)
    {
        $transaction = $this->transactionRepository->findForUser((int) $user->id, $id);
        if (! $transaction) {
            throw ValidationException::withMessages(['transaction_id' => 'Lançamento não encontrado no seu perfil.']);
        }

        return $transaction;
    }

    private function findRecurringTemplate(User $user, int $id)
    {
        $template = $this->recurringTemplateService->listForUser($user)
            ->first(fn ($item): bool => (int) $item->id === $id);
        if (! $template) {
            throw ValidationException::withMessages(['template_id' => 'Molde mensal não encontrado no seu perfil.']);
        }

        return $template;
    }

    private function findCategory(User $user, string $name, CategoryType $type): Category
    {
        $category = $this->categoryRepository->findByNameAndType((int) $user->id, trim($name), $type);
        if (! $category) {
            throw ValidationException::withMessages([
                'category_name' => 'A categoria indicada não existe no seu perfil. Escolha uma categoria existente ou crie-a primeiro.',
            ]);
        }

        return $category;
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
