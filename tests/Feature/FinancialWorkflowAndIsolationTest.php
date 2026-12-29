<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CategoryType;
use App\Models\RecurringTemplate;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinancialWorkflowAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_user_receives_default_categories_and_auto_injects_monthly_mold_even_on_non_empty_months(): void
    {
        $user = User::factory()->create();

        // 12 tipos padrão criados automaticamente pelo evento User::created
        $this->assertSame(12, $user->categories()->count());

        $salaryCategory = $user->categories()->where('name', 'Salário')->firstOrFail();
        $fixedCategory = $user->categories()->where('name', 'Transporte Público')->firstOrFail();
        $variableCategory = $user->categories()->where('name', 'Alimentação fora')->firstOrFail();
        $investmentCategory = $user->categories()->where('name', 'Investimento')->firstOrFail();

        // Cadastra Molde Mensal
        $this->actingAs($user)->post(route('recurring-templates.store'), [
            'category_id' => $salaryCategory->id,
            'description' => 'Salário',
            'amount' => '1.011,25',
            'notes' => 'Salário',
        ])->assertRedirect(route('recurring-templates.index'));

        // Automação de Molde Mensal: Ao abrir o Controle Mensal de Outubro/2026, injeta o molde automaticamente
        $firstLoad = $this->actingAs($user)->get(route('dashboard.monthly', ['year' => 2026, 'month' => 10]));
        $firstLoad->assertOk();
        $this->assertSame(1, $user->transactions()->where('year', 2026)->where('month', 10)->count());

        // Adiciona um segundo item no Molde Mensal depois que o mês já tem lançamentos
        $this->actingAs($user)->post(route('recurring-templates.store'), [
            'category_id' => $fixedCategory->id,
            'description' => 'Transporte Público',
            'amount' => '180,00',
            'notes' => 'SalvadorCard',
        ])->assertRedirect(route('recurring-templates.index'));

        // Reabrir o mês injeta o novo item faltante do molde sem duplicar o primeiro
        $this->actingAs($user)->get(route('dashboard.monthly', ['year' => 2026, 'month' => 10]))->assertOk();
        $this->assertSame(2, $user->transactions()->where('year', 2026)->where('month', 10)->count());
        $this->actingAs($user)
            ->post(route('dashboard.generate-recurring', ['year' => 2026, 'month' => 10]))
            ->assertRedirect(route('dashboard.monthly', ['year' => 2026, 'month' => 10]));
        $this->assertSame(2, $user->transactions()->where('year', 2026)->where('month', 10)->count());

        // Registra gasto variável individual e aporte de investimento
        $this->actingAs($user)->post(route('transactions.store'), [
            'category_id' => $variableCategory->id,
            'year' => 2026,
            'month' => 10,
            'description' => 'BK',
            'amount' => '55,90',
            'notes' => 'Lanche',
        ])->assertRedirect(route('dashboard.monthly', ['year' => 2026, 'month' => 10]));

        $this->actingAs($user)->post(route('transactions.store'), [
            'category_id' => $investmentCategory->id,
            'year' => 2026,
            'month' => 10,
            'description' => 'CDB Nubank',
            'amount' => '333,00',
            'notes' => '100% CDI',
        ])->assertRedirect(route('dashboard.monthly', ['year' => 2026, 'month' => 10]));

        // Verifica tela do Controle Mensal (Receita 1011,25 - Fixas 180,00 - Variáveis 55,90 - Investimento 333,00 = Saldo 442,35)
        $response = $this->actingAs($user)->get(route('dashboard.monthly', ['year' => 2026, 'month' => 10]));
        $response->assertOk();
        $response->assertSee('R$ 1.011,25');
        $response->assertSee('R$ 180,00');
        $response->assertSee('R$ 55,90');
        $response->assertSee('R$ 333,00');
        $response->assertSee('R$ 442,35');
        $response->assertSee('Sobrando');
        $response->assertDontSee('Molde Automático');

        // Verifica tela independente de Investimentos (/investimentos)
        $investmentsResponse = $this->actingAs($user)->get(route('investments.annual', ['year' => 2026]));
        $investmentsResponse->assertOk();
        $investmentsResponse->assertSee('Módulo de Investimentos (2026)');
        $investmentsResponse->assertSee('R$ 0,00');
        $investmentsResponse->assertDontSee('CDB Nubank (100% CDI)');

        // Verifica tela independente de Resumo Anual (/ano)
        $annualSummaryResponse = $this->actingAs($user)->get(route('annual.summary', ['year' => 2026]));
        $annualSummaryResponse->assertOk();
        $annualSummaryResponse->assertSee('Resumo Anual (2026)');
        $annualSummaryResponse->assertSee('R$ 1.011,25');
        $annualSummaryResponse->assertSee('R$ 442,35');
    }

    public function test_recurring_template_accepts_amounts_with_repeated_locale_separators(): void
    {
        $user = User::factory()->create();
        $salaryCategory = $user->categories()->where('name', 'Salário')->firstOrFail();

        $this->actingAs($user)
            ->post(route('recurring-templates.store'), [
                'category_id' => $salaryCategory->id,
                'description' => 'Salário mensal',
                'amount' => '15.000.00',
            ])
            ->assertRedirect(route('recurring-templates.index'));

        $amountCents = RecurringTemplate::query()
            ->where('user_id', $user->id)
            ->where('description', 'Salário mensal')
            ->value('amount_cents');

        $this->assertSame(1500000, (int) $amountCents);
    }

    public function test_investment_can_be_saved_and_synced_only_to_the_owners_investment_category(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $ownInvestmentCategory = $user->categories()
            ->where('type', CategoryType::Investment->value)
            ->firstOrFail();
        $foreignInvestmentCategory = $otherUser->categories()
            ->where('type', CategoryType::Investment->value)
            ->firstOrFail();

        $this->actingAs($user)
            ->post(route('investments.store'), [
                'name' => 'CDB de teste',
                'asset_type' => 'Renda Fixa',
                'amount' => '500,00',
                'date' => '2026-12-10',
                'sync_monthly' => '1',
                'category_id' => $ownInvestmentCategory->id,
            ])
            ->assertRedirect(route('investments.annual', ['year' => 2026]));

        $this->assertDatabaseHas('investments', [
            'user_id' => $user->id,
            'name' => 'CDB de teste',
            'amount_cents' => 50000,
        ]);
        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'category_id' => $ownInvestmentCategory->id,
            'amount_cents' => 50000,
            'year' => 2026,
            'month' => 12,
        ]);

        $this->actingAs($user)
            ->post(route('investments.store'), [
                'name' => 'Categoria alheia',
                'asset_type' => 'Renda Fixa',
                'amount' => '25,00',
                'date' => '2026-12-11',
                'sync_monthly' => '1',
                'category_id' => $foreignInvestmentCategory->id,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('investments', ['name' => 'Categoria alheia']);
        $this->assertDatabaseMissing('transactions', [
            'user_id' => $user->id,
            'category_id' => $foreignInvestmentCategory->id,
        ]);
    }

    public function test_investment_rejects_zero_or_invalid_amounts(): void
    {
        $user = User::factory()->create();

        foreach (['0,00', 'abc'] as $amount) {
            $this->actingAs($user)
                ->from(route('investments.annual', ['year' => 2026]))
                ->post(route('investments.store'), [
                    'name' => 'Aporte inválido',
                    'asset_type' => 'Renda Fixa',
                    'amount' => $amount,
                    'date' => '2026-12-10',
                ])
                ->assertSessionHasErrors('amount');
        }

        $this->assertDatabaseMissing('investments', ['name' => 'Aporte inválido']);
    }

    public function test_database_rejects_duplicate_recurring_transactions_for_the_same_month(): void
    {
        $user = User::factory()->create();
        $category = $user->categories()->where('name', 'Salário')->firstOrFail();
        $template = RecurringTemplate::query()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'description' => 'Salário',
            'amount_cents' => 100000,
            'is_active' => true,
        ]);
        $transaction = [
            'user_id' => $user->id,
            'category_id' => $category->id,
            'recurring_template_id' => $template->id,
            'year' => 2026,
            'month' => 12,
            'occurred_on' => '2026-12-01',
            'description' => 'Salário',
            'amount_cents' => 100000,
        ];

        Transaction::query()->create($transaction);

        $this->expectException(QueryException::class);
        Transaction::query()->create($transaction);
    }

    public function test_user_can_create_custom_main_categories_and_types(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        // Acessa GET /categorias sem erro
        $this->actingAs($user)
            ->get(route('categories.index'))
            ->assertOk()
            ->assertSee('Despesas Fixas');

        // Adiciona novo tipo "Gasolina Aditivada" dentro da categoria existente "Despesas Fixas"
        $this->actingAs($user)->post(route('categories.store'), [
            'group_name' => 'Despesas Fixas',
            'type' => CategoryType::FixedExpense->value,
            'color' => '#0284c7',
            'name' => 'Gasolina Aditivada',
        ])->assertRedirect(route('categories.index'));

        $this->assertTrue(
            $user->categories()
                ->where('group_name', 'Despesas Fixas')
                ->where('name', 'Gasolina Aditivada')
                ->exists()
        );

        // Cria nova Categoria Principal "Pet & Veterinário" com tipos "Ração, Consulta"
        $this->actingAs($user)->post(route('categories.store'), [
            'group_name' => 'Pet & Veterinário',
            'type' => CategoryType::FixedExpense->value,
            'color' => '#0d9488',
            'items' => 'Ração, Consulta',
        ])->assertRedirect(route('categories.index'));

        $this->assertSame(2, $user->categories()->where('group_name', 'Pet & Veterinário')->count());

        // Verifica que "Gasolina Aditivada" e "Pet & Veterinário" aparecem na tela /categorias e no Controle Mensal do usuário
        $this->actingAs($user)
            ->get(route('categories.index'))
            ->assertOk()
            ->assertSee('Gasolina Aditivada')
            ->assertSee('Pet & Veterinário')
            ->assertSee('Ração');

        $this->actingAs($user)
            ->get(route('dashboard.monthly', ['year' => 2026, 'month' => 10]))
            ->assertOk()
            ->assertSee('Gasolina Aditivada')
            ->assertSee('Pet & Veterinário')
            ->assertSee('Ração')
            ->assertSee('Consulta');

        // Isolamento estrito: outro usuário não vê os tipos nem categorias criados pelo primeiro usuário
        $this->actingAs($otherUser)
            ->get(route('categories.index'))
            ->assertOk()
            ->assertDontSee('Gasolina Aditivada')
            ->assertDontSee('Pet & Veterinário');
    }

    public function test_enforces_strict_multi_user_isolation(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $catA = $userA->categories()->where('type', CategoryType::VariableExpense->value)->firstOrFail();

        $this->actingAs($userA)->post(route('transactions.store'), [
            'category_id' => $catA->id,
            'year' => 2026,
            'month' => 10,
            'description' => 'Gasto Privado A',
            'amount' => '150,00',
        ]);

        $txA = $userA->transactions()->firstOrFail();

        // Usuário B não vê o lançamento de A e recebe 403 ao tentar editar ou excluir
        $this->actingAs($userB)
            ->get(route('dashboard.monthly', ['year' => 2026, 'month' => 10]))
            ->assertOk()
            ->assertDontSee('Gasto Privado A');

        $this->actingAs($userB)
            ->delete(route('transactions.destroy', $txA->id))
            ->assertForbidden();
    }

    public function test_admin_can_create_and_reset_users_without_email_while_non_admin_is_blocked(): void
    {
        $regularUser = User::factory()->create([
            'role' => 'user',
            'is_admin' => false,
        ]);

        $adminUser = User::factory()->create([
            'role' => 'admin',
            'is_admin' => true,
        ]);

        // Usuário comum recebe 403 ao tentar acessar /admin/users
        $this->actingAs($regularUser)
            ->get(route('admin.users.index'))
            ->assertForbidden();

        // Admin acessa painel normalmente
        $this->actingAs($adminUser)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Painel Admin & Gestão de Usuários');

        config(['auth.admin_default_user_password' => 'pilot-temporary-password']);

        // Admin cria novo usuário
        $this->actingAs($adminUser)
            ->post(route('admin.users.store'), [
                'name' => 'Novo Membro',
                'email' => 'novo@quantocustaminhavida.com',
                'role' => 'user',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'pilot-temporary-password'));

        $createdUser = User::where('email', 'novo@quantocustaminhavida.com')->firstOrFail();
        $this->assertTrue(Hash::check('pilot-temporary-password', $createdUser->password));
        $this->assertTrue($createdUser->password_change_recommended);

        $originalPasswordHash = $createdUser->password;

        $this->actingAs($adminUser)
            ->post(route('admin.users.reset-password', $createdUser->id))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'pilot-temporary-password'));

        $this->assertNotSame($originalPasswordHash, $createdUser->fresh()->password);
        $this->assertTrue(Hash::check('pilot-temporary-password', $createdUser->fresh()->password));
        $this->assertTrue($createdUser->fresh()->password_change_recommended);
    }

    public function test_admin_bootstrap_command_promotes_only_the_named_existing_account(): void
    {
        $target = User::factory()->create(['role' => 'user', 'is_admin' => false]);
        $existingAdmin = User::factory()->create(['role' => 'admin', 'is_admin' => true]);
        $targetPasswordHash = $target->password;

        $this->artisan('users:promote-admin', [
            'email' => $target->email,
            '--force' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => 'admin',
            'is_admin' => true,
            'password' => $targetPasswordHash,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $existingAdmin->id,
            'role' => 'admin',
            'is_admin' => true,
        ]);

        $this->artisan('users:promote-admin', [
            'email' => 'missing@example.com',
            '--force' => true,
        ])->assertExitCode(1);
    }
}
