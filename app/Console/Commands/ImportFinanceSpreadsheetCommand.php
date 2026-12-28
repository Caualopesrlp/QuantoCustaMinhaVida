<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\RecurringTemplate;
use App\Models\Transaction;
use App\Models\User;
use App\Services\SpreadsheetImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportFinanceSpreadsheetCommand extends Command
{
    protected $signature = 'finance:import
                            {file : Caminho do arquivo .xlsx}
                            {--email= : E-mail exato do usuário destino}
                            {--fresh : Remove transações e moldes recorrentes existentes antes de reimportar}
                            {--force : Confirma a remoção solicitada com --fresh}';

    protected $description = 'Importa uma planilha .xlsx local para a conta existente de um usuário';

    public function handle(SpreadsheetImportService $importService): int
    {
        $fileArg = (string) $this->argument('file');
        $filePath = is_file($fileArg) ? $fileArg : base_path($fileArg);

        if (! is_file($filePath)) {
            $this->error("Arquivo não encontrado em: {$filePath}");

            return self::FAILURE;
        }

        $email = (string) ($this->option('email') ?: '');
        if ($email === '') {
            $this->error('Informe --email com o endereço exato da conta que receberá os dados.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            $this->error('Nenhuma conta encontrada para o endereço informado.');

            return self::FAILURE;
        }

        $this->info("Importando para o usuário: {$user->name} <{$user->email}>");

        if ((bool) $this->option('fresh') && ! (bool) $this->option('force') && ! $this->confirm(
            'Isto removerá as transações e moldes recorrentes desta conta antes da importação. Continuar?'
        )) {
            $this->warn('Importação cancelada.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('fresh')) {
            $backupPath = $this->createSqliteBackupIfApplicable();
            if ($backupPath !== null) {
                $this->info("Backup do SQLite criado em: {$backupPath}");
            } elseif (config('database.default') !== 'sqlite') {
                $this->warn('O banco não é SQLite; confirme que existe um backup externo antes de usar --fresh.');
            }

            [$deletedTransactions, $deletedTemplates, $result] = DB::transaction(function () use ($user, $importService, $filePath): array {
                $deletedTx = Transaction::query()->where('user_id', $user->id)->delete();
                $deletedTpl = RecurringTemplate::query()->where('user_id', $user->id)->delete();
                $importResult = $importService->importForUser($user, $filePath);

                return [$deletedTx, $deletedTpl, $importResult];
            });

            $this->info("Limpeza concluída (--fresh): {$deletedTransactions} transação(ões) e {$deletedTemplates} molde(s) removidos.");
        } else {
            $result = $importService->importForUser($user, $filePath);
        }

        $this->info("Templates fixos (X26) importados: {$result['templates_imported']}");
        $this->info("Transações mensais importadas: {$result['transactions_imported']}");
        $this->info('Meses processados: '.implode(', ', $result['months_processed']));

        return self::SUCCESS;
    }

    private function createSqliteBackupIfApplicable(): ?string
    {
        if (config('database.default') !== 'sqlite') {
            return null;
        }

        $dbPath = (string) config('database.connections.sqlite.database');
        if ($dbPath === '' || $dbPath === ':memory:' || ! is_file($dbPath)) {
            return null;
        }

        $backupPath = $dbPath.'.bak-'.now()->format('Ymd-His');
        if (! copy($dbPath, $backupPath)) {
            $this->warn("Não foi possível criar o backup automático em: {$backupPath}");

            return null;
        }

        return $backupPath;
    }
}
