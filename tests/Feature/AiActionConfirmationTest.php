<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CategoryType;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\Ai\AiToolExecutor;
use App\Services\Ai\GeminiService;
use App\Services\CategoryService;
use App\Services\InvestmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class AiActionConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_transaction_proposal_is_not_saved_until_confirmed_and_cannot_be_confirmed_twice(): void
    {
        $user = User::factory()->create(['ai_data_consent_at' => now()]);
        app(CategoryService::class)->ensureDefaultCategoriesForUser($user);
        $category = $user->categories()
            ->where('type', CategoryType::VariableExpense->value)
            ->firstOrFail();

        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('isConfigured')->once()->andReturn(true);
        $gemini->shouldReceive('generateContent')
            ->once()
            ->andReturn($this->functionCallResponse('add_transaction', [
                'description' => 'Almoço',
                'amount' => 45.5,
                'nature' => CategoryType::VariableExpense->value,
                'category_name' => $category->name,
                'date' => '2026-12-12',
            ]));
        $this->app->instance(GeminiService::class, $gemini);

        $this->actingAs($user)
            ->postJson(route('chat-ai.send'), ['message' => 'Gastei 45,50 no almoço'])
            ->assertOk()
            ->assertJsonPath('message.action_type', 'pending_add_transaction')
            ->assertJsonPath('message.content', fn (string $content): bool => str_contains($content, 'R$ 45,50'));

        $proposal = ChatMessage::query()->where('role', 'model')->firstOrFail();
        $this->assertDatabaseCount('transactions', 0);

        $this->postJson(route('chat-ai.confirm', $proposal->id))
            ->assertOk()
            ->assertJsonPath('message.action_type', 'transaction_created');

        $this->assertDatabaseCount('transactions', 1);
        $this->postJson(route('chat-ai.confirm', $proposal->id))->assertStatus(409);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_canceling_ai_transaction_proposal_makes_no_financial_change(): void
    {
        $user = User::factory()->create(['ai_data_consent_at' => now()]);
        app(CategoryService::class)->ensureDefaultCategoriesForUser($user);
        $category = $user->categories()
            ->where('type', CategoryType::VariableExpense->value)
            ->firstOrFail();

        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('isConfigured')->once()->andReturn(true);
        $gemini->shouldReceive('generateContent')
            ->once()
            ->andReturn($this->functionCallResponse('add_transaction', [
                'description' => 'Mercado',
                'amount' => 100,
                'nature' => CategoryType::VariableExpense->value,
                'category_name' => $category->name,
                'date' => '2026-12-12',
            ]));
        $this->app->instance(GeminiService::class, $gemini);

        $response = $this->actingAs($user)
            ->postJson(route('chat-ai.send'), ['message' => 'Gastei 100 no mercado'])
            ->assertOk();
        $proposalId = $response->json('message.id');

        $this->postJson(route('chat-ai.cancel', $proposalId))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseHas('chat_messages', [
            'id' => $proposalId,
            'action_type' => 'action_cancelled',
        ]);
    }

    public function test_ai_subcategory_proposal_is_only_created_after_confirmation(): void
    {
        $user = User::factory()->create(['ai_data_consent_at' => now()]);
        app(CategoryService::class)->ensureDefaultCategoriesForUser($user);
        $originalCategoryCount = $user->categories()->count();

        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('isConfigured')->once()->andReturn(true);
        $gemini->shouldReceive('generateContent')
            ->once()
            ->andReturn($this->functionCallResponse('create_subcategory', [
                'name' => 'Aulas de música',
                'target_group' => 'Despesas Variáveis',
            ]));
        $this->app->instance(GeminiService::class, $gemini);

        $response = $this->actingAs($user)
            ->postJson(route('chat-ai.send'), ['message' => 'Crie a categoria Aulas de música'])
            ->assertOk()
            ->assertJsonPath('message.action_type', 'pending_create_subcategory');
        $proposalId = $response->json('message.id');

        $this->assertSame($originalCategoryCount, $user->categories()->count());

        $this->postJson(route('chat-ai.confirm', $proposalId))
            ->assertOk()
            ->assertJsonPath('message.action_type', 'subcategory_created');

        $this->assertSame($originalCategoryCount + 1, $user->categories()->count());
        $this->assertDatabaseHas('categories', [
            'user_id' => $user->id,
            'name' => 'Aulas de música',
        ]);
    }

    public function test_ai_category_group_is_created_only_after_explicit_confirmation(): void
    {
        $user = User::factory()->create(['ai_data_consent_at' => now()]);
        app(CategoryService::class)->ensureDefaultCategoriesForUser($user);
        $originalCategoryCount = $user->categories()->count();

        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('isConfigured')->once()->andReturn(true);
        $gemini->shouldReceive('generateContent')
            ->once()
            ->andReturn($this->functionCallResponse('manage_finances', [
                'operation' => 'create_category_group',
                'group_name' => 'Casa',
                'nature' => CategoryType::FixedExpense->value,
                'subcategories' => ['Aluguel', 'Energia'],
            ]));
        $this->app->instance(GeminiService::class, $gemini);

        $response = $this->actingAs($user)
            ->postJson(route('chat-ai.send'), ['message' => 'Crie a categoria Casa com aluguel e energia'])
            ->assertOk()
            ->assertJsonPath('message.action_type', 'pending_manage_finances');
        $proposalId = $response->json('message.id');
        $this->assertSame($originalCategoryCount, $user->categories()->count());

        $this->postJson(route('chat-ai.confirm', $proposalId))
            ->assertOk()
            ->assertJsonPath('message.action_type', 'finance_action_completed')
            ->assertJsonPath('message.content', 'Categoria principal "Casa" criada com 2 subcategoria(s).');

        $this->assertSame($originalCategoryCount + 2, $user->categories()->count());
        $this->assertDatabaseHas('categories', [
            'user_id' => $user->id,
            'group_name' => 'Casa',
            'name' => 'Aluguel',
            'type' => CategoryType::FixedExpense->value,
        ]);
        $this->assertDatabaseHas('categories', [
            'user_id' => $user->id,
            'group_name' => 'Casa',
            'name' => 'Energia',
            'type' => CategoryType::FixedExpense->value,
        ]);
    }

    public function test_receipt_image_requires_specific_consent_and_saves_only_after_review(): void
    {
        $user = User::factory()->create(['ai_data_consent_at' => now()]);
        app(CategoryService::class)->ensureDefaultCategoriesForUser($user);
        $category = $user->categories()
            ->where('type', CategoryType::VariableExpense->value)
            ->firstOrFail();
        $image = UploadedFile::fake()->image('receipt.png');

        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('isConfigured')->once()->andReturn(true);
        $gemini->shouldReceive('generateContent')
            ->once()
            ->withArgs(function (array $contents) use ($image): bool {
                $expectedData = base64_encode(file_get_contents($image->getPathname()));

                return collect($contents)
                    ->flatMap(fn (array $content): array => $content['parts'])
                    ->contains(fn (array $part): bool => ($part['inlineData']['data'] ?? null) === $expectedData);
            })
            ->andReturn($this->functionCallResponse('propose_receipt_transactions', [
                'items' => [[
                    'description' => 'Compra no mercado',
                    'amount' => null,
                    'nature' => CategoryType::VariableExpense->value,
                    'category_name' => '',
                    'date' => '',
                    'merchant' => 'Mercado do Bairro',
                ], [
                    'description' => 'Pão',
                    'amount' => 8.5,
                    'nature' => CategoryType::VariableExpense->value,
                    'category_name' => $category->name,
                    'date' => '2026-12-28',
                    'merchant' => 'Padaria',
                ]],
            ]));
        $this->app->instance(GeminiService::class, $gemini);

        $this->actingAs($user)
            ->post(route('chat-ai.send'), ['image' => $image], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image_consent');
        $this->assertDatabaseCount('chat_messages', 0);

        $imageData = base64_encode(file_get_contents($image->getPathname()));
        $response = $this->post(route('chat-ai.send'), [
            'image' => $image,
            'image_consent' => '1',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('message.action_type', 'pending_receipt_transactions')
            ->assertJsonCount(2, 'message.action_payload.args.items')
            ->assertJsonPath('message.action_payload.args.items.0.amount', '')
            ->assertJsonPath('message.action_payload.args.items.0.date', '')
            ->assertJsonPath('message.action_payload.args.items.0.merchant', 'Mercado do Bairro');

        $proposalId = $response->json('message.id');
        $this->assertDatabaseCount('transactions', 0);
        $this->assertStringNotContainsString(
            $imageData,
            json_encode(ChatMessage::query()->get()->toArray(), JSON_THROW_ON_ERROR),
        );

        $this->postJson(route('chat-ai.confirm', $proposalId), [
            'receipt_items' => [[
                'description' => 'Compra no mercado',
                'amount' => '34.50',
                'nature' => CategoryType::VariableExpense->value,
                'category_name' => $category->name,
                'date' => '2026-12-28',
                'notes' => '',
                'merchant' => 'Mercado do Bairro',
            ], [
                'description' => 'Pão',
                'amount' => '8.50',
                'nature' => CategoryType::VariableExpense->value,
                'category_name' => $category->name,
                'date' => '2026-12-28',
                'notes' => '',
                'merchant' => 'Padaria',
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('message.action_type', 'receipt_transactions_created');

        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'category_id' => $category->id,
            'description' => 'Compra no mercado',
            'amount_cents' => 3450,
            'notes' => null,
        ]);
        $this->assertSame('2026-12-28', $user->transactions()->firstOrFail()->occurred_on->toDateString());
        $this->postJson(route('chat-ai.confirm', $proposalId))->assertStatus(409);
        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_ai_does_not_edit_an_investment_transaction_without_updating_its_portfolio_record(): void
    {
        $user = User::factory()->create();
        app(CategoryService::class)->ensureDefaultCategoriesForUser($user);
        $investment = app(InvestmentService::class)->createForUser($user, [
            'name' => 'Tesouro Direto',
            'asset_type' => 'Renda fixa',
            'amount' => '100.00',
            'date' => '2026-12-12',
            'sync_monthly' => true,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Edite o aporte na carteira');

        app(AiToolExecutor::class)->prepareForConfirmation($user, 'manage_finances', [
            'operation' => 'update_transaction',
            'transaction_id' => $investment->transaction_id,
            'description' => 'Aporte alterado',
            'amount' => '125.00',
            'nature' => CategoryType::Investment->value,
            'category_name' => $user->categories()
                ->where('type', CategoryType::Investment->value)
                ->firstOrFail()
                ->name,
            'date' => '2026-12-15',
        ]);
    }

    public function test_ai_summary_returns_the_actual_balance_status_and_budget_percentages(): void
    {
        $user = User::factory()->create();
        $categories = $user->categories()->get()->keyBy(fn ($category): string => $category->type->value);

        foreach ([
            [CategoryType::Income, 100000, 'Salário'],
            [CategoryType::FixedExpense, 40000, 'Moradia'],
            [CategoryType::VariableExpense, 15000, 'Alimentação fora'],
            [CategoryType::Investment, 10000, 'Investimento'],
        ] as [$type, $amountCents, $description]) {
            $user->transactions()->create([
                'category_id' => $categories[$type->value]->id,
                'year' => 2026,
                'month' => 12,
                'occurred_on' => '2026-12-12',
                'description' => $description,
                'amount_cents' => $amountCents,
            ]);
        }

        $result = app(AiToolExecutor::class)
            ->execute($user, 'get_financial_summary', ['year' => 2026, 'month' => 12])['result'];

        $this->assertSame('Sobrando', $result['balance_status']);
        $this->assertSame(40.0, $result['rule_50_30_20']['needs_actual_pct']);
        $this->assertSame(15.0, $result['rule_50_30_20']['wants_actual_pct']);
        $this->assertSame(10.0, $result['rule_50_30_20']['investments_actual_pct']);
    }

    public function test_ai_requests_are_blocked_until_the_user_grants_data_consent(): void
    {
        $user = User::factory()->create();

        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldNotReceive('generateContent');
        $this->app->instance(GeminiService::class, $gemini);

        $this->actingAs($user)
            ->postJson(route('chat-ai.send'), ['message' => 'Como estão meus gastos?'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Autorize o envio dos dados descritos no aviso de privacidade para usar o assistente.');

        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_user_can_grant_and_revoke_ai_data_consent(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('chat-ai.consent.update'), ['accepted' => true])
            ->assertOk()
            ->assertJsonPath('consented', true);
        $this->assertNotNull($user->fresh()->ai_data_consent_at);

        $this->postJson(route('chat-ai.consent.update'), ['accepted' => false])
            ->assertOk()
            ->assertJsonPath('consented', false);
        $this->assertNull($user->fresh()->ai_data_consent_at);
    }

    public function test_gemini_payload_excludes_identity_and_contains_only_five_recent_messages(): void
    {
        $user = User::factory()->create([
            'name' => 'Private Test Identity',
            'email' => 'private-test@example.test',
            'ai_data_consent_at' => now(),
        ]);

        foreach (range(1, 8) as $index) {
            ChatMessage::query()->create([
                'user_id' => $user->id,
                'role' => $index % 2 === 0 ? 'model' : 'user',
                'content' => "previous-message-{$index}",
            ]);
        }

        $gemini = Mockery::mock(GeminiService::class);
        $gemini->shouldReceive('isConfigured')->once()->andReturn(true);
        $gemini->shouldReceive('generateContent')
            ->once()
            ->withArgs(function (array $contents, array $tools, string $systemInstruction) use ($user): bool {
                $serializedContents = json_encode($contents);

                return count($contents) === 5
                    && ! str_contains($systemInstruction, $user->name)
                    && ! str_contains($systemInstruction, $user->email)
                    && ! str_contains($serializedContents, 'previous-message-3')
                    && str_contains($serializedContents, 'previous-message-8');
            })
            ->andReturn([
                'candidates' => [
                    ['content' => ['parts' => [['text' => 'Resumo disponível.']]]],
                ],
            ]);
        $this->app->instance(GeminiService::class, $gemini);

        $this->actingAs($user)
            ->postJson(route('chat-ai.send'), ['message' => 'Resuma minhas finanças'])
            ->assertOk()
            ->assertJsonPath('message.content', 'Resumo disponível.');
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function functionCallResponse(string $name, array $arguments): array
    {
        return [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            [
                                'functionCall' => [
                                    'name' => $name,
                                    'args' => $arguments,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
