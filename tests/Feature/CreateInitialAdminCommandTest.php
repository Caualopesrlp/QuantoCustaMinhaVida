<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateInitialAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_first_admin_with_a_user_provided_password(): void
    {
        $this->artisan('users:create-admin', [
            'name' => 'Initial Admin',
            'email' => 'initial-admin@example.test',
            '--force' => true,
        ])
            ->expectsQuestion('Senha inicial (mínimo 12 caracteres)', 'a-long-test-password')
            ->expectsQuestion('Confirme a senha inicial', 'a-long-test-password')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'initial-admin@example.test')->firstOrFail();

        $this->assertTrue($admin->isAdmin());
        $this->assertTrue(Hash::check('a-long-test-password', $admin->password));
        $this->assertFalse($admin->password_change_recommended);
    }

    public function test_it_refuses_to_create_another_admin_once_one_exists(): void
    {
        User::factory()->create(['role' => 'admin', 'is_admin' => true]);

        $this->artisan('users:create-admin', [
            'name' => 'Second Admin',
            'email' => 'second-admin@example.test',
            '--force' => true,
        ])->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'second-admin@example.test']);
    }

    public function test_it_rejects_a_short_or_unconfirmed_password(): void
    {
        $this->artisan('users:create-admin', [
            'name' => 'Initial Admin',
            'email' => 'initial-admin@example.test',
            '--force' => true,
        ])
            ->expectsQuestion('Senha inicial (mínimo 12 caracteres)', 'short')
            ->expectsQuestion('Confirme a senha inicial', 'short')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'initial-admin@example.test']);
    }
}
