<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\RecurringTemplate;
use App\Models\Transaction;
use App\Models\User;
use App\Services\SpreadsheetImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ImportFinanceSpreadsheetCommand extends Command
{
    protected $signature = 'finance:import
                            {file=Finanças.xlsx : Caminho do arquivo .xlsx}
                            {--email= : E-mail do usuário destino}
                            {--name=Cauã Lopes : Nome do usuário caso precise ser criado}
                            {--password=password : Senha inicial caso o usuário seja criado}
                            {--fresh : Remove transações e moldes recorrentes existentes do usuário antes de reimportar}';

    protected $description = 'Importa os dados da planilha Finanças.xlsx localmente para a conta de um usuário sem expor dados no código-fonte';

    public function handle(SpreadsheetImportService $importService): int
    {
        $fileArg = (string) $this->argument('file');
        $filePath = str_starts_with($fileArg, '/') ? $fileArg : base_path($fileArg);

        if (! is_file($filePath)) {
            $this->error("Arquivo não encontrado em: {$filePath}");

            return self::FAILURE;
        }

        $email = (string) ($this->option('email') ?: '');
        $user = $email !== ''
            ? User::query()->where('email', $email)->first()
            : User::query()->first();

        if (! $user) {
            $targetEmail = $email !== '' ? $email : 'caua@quantocustaminhavida.local';
            $user = User::query()->create([
                'name' => (string) $this->option('name'),
                'email' => $targetEmail,
                'password' => Hash::make((string) $this->option('password')),
                'rule_needs_pct' => 50,
                'rule_wants_pct' => 30,
                'rule_investments_pct' => 20,
            ]);

            $this->info("Usuário criado: {$user->name} <{$user->email}>");
        } else {
            $this->info("Importando para o usuário: {$user->name} <{$user->email}>");
        }

        if ((bool) $this->option('fresh')) {
            $backupPath = $this->createSqliteBackupIfApplicable();
            if ($backupPath !== null) {
                $this->info("Backup do SQLite criado em: {$backupPath}");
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
        $this->info('Meses processados: ' . implode(', ', $result['months_processed']));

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

        $backupPath = $dbPath . '.bak-' . now()->format('Ymd-His');
        if (! copy($dbPath, $backupPath)) {
            $this->warn("Não foi possível criar o backup automático em: {$backupPath}");

            return null;
        }

        return $backupPath;
    }
}
