<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AdminUserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateInitialAdminCommand extends Command
{
    protected $signature = 'users:create-admin
                            {name : Nome da primeira conta administradora}
                            {email : E-mail da primeira conta administradora}
                            {--force : Cria sem confirmação interativa}';

    protected $description = 'Cria a primeira conta administradora sem senha padrão';

    public function handle(AdminUserService $adminUserService): int
    {
        if (User::query()->where('is_admin', true)->orWhere('role', 'admin')->exists()) {
            $this->error('Já existe uma conta administradora. Use o painel admin para gerenciar usuários.');

            return self::FAILURE;
        }

        $name = trim((string) $this->argument('name'));
        $email = mb_strtolower(trim((string) $this->argument('email')));

        $validator = Validator::make(compact('name', 'email'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
        ]);

        if ($validator->fails() || User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                $this->error('Já existe uma conta com esse e-mail.');
            }

            return self::FAILURE;
        }

        if (! (bool) $this->option('force') && ! $this->confirm(
            "Criar a primeira conta administradora para {$email}? Esta conta poderá gerenciar todos os usuários."
        )) {
            $this->warn('Operação cancelada.');

            return self::SUCCESS;
        }

        $password = $this->secret('Senha inicial (mínimo 12 caracteres)');
        $passwordConfirmation = $this->secret('Confirme a senha inicial');

        if (! is_string($password) || strlen($password) < 12 || $password !== $passwordConfirmation) {
            $this->error('A senha deve ter pelo menos 12 caracteres e as confirmações devem ser iguais.');

            return self::FAILURE;
        }

        $user = $adminUserService->createUser([
            'name' => $name,
            'email' => $email,
            'role' => 'admin',
            'password' => $password,
        ]);

        $this->info("Conta administradora criada para {$user->email}. Faça login com a senha informada.");

        return self::SUCCESS;
    }
}
