<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class PromoteUserToAdminCommand extends Command
{
    protected $signature = 'users:promote-admin
                            {email : E-mail exato de uma conta existente}
                            {--force : Confirma sem prompt interativo}';

    protected $description = 'Promove explicitamente uma conta existente a administradora sem alterar sua senha';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->error('Nenhuma conta encontrada para o e-mail informado. Nenhuma conta foi criada.');

            return self::FAILURE;
        }

        if ($user->isAdmin()) {
            $this->info("{$user->email} já tem permissão de administradora.");

            return self::SUCCESS;
        }

        if (! (bool) $this->option('force') && ! $this->confirm(
            "Conceder permissão administrativa a {$user->email}? Esta conta terá acesso a dados e gestão de usuários."
        )) {
            $this->warn('Operação cancelada.');

            return self::SUCCESS;
        }

        $user->forceFill([
            'role' => 'admin',
            'is_admin' => true,
        ])->save();

        $this->info("Permissão administrativa concedida a {$user->email}.");

        return self::SUCCESS;
    }
}
