<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CategoryType;
use App\Models\Investment;
use App\Models\User;
use App\Repositories\Contracts\CategoryRepositoryInterface;
use App\Repositories\Contracts\InvestmentRepositoryInterface;
use App\Repositories\Contracts\TransactionRepositoryInterface;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class InvestmentService
{
    public function __construct(
        private readonly InvestmentRepositoryInterface $investmentRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly CategoryRepositoryInterface $categoryRepository,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getAnnualInvestmentReport(User $user, int $year): array
    {
        $investments = $this->investmentRepository->getByYear((int) $user->id, $year);

        // Agrupamento mensal dos investimentos dedicados
        $monthlyInvestments = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthItems = $investments->filter(fn (Investment $inv) => (int) $inv->date->format('n') === $m);
            $totalMonthCents = (int) $monthItems->sum('amount_cents');

            $monthlyInvestments[$m] = [
                'month' => $m,
                'name' => MonthlySummaryService::MONTH_NAMES[$m],
                'invested_cents' => $totalMonthCents,
                'items' => $monthItems,
            ];
        }

        $totalInvestedCents = (int) $investments->sum('amount_cents');
        $monthsWithInvestments = collect($monthlyInvestments)->filter(fn ($m) => $m['invested_cents'] > 0)->count();
        $averageMonthlyCents = $monthsWithInvestments > 0
            ? (int) round($totalInvestedCents / $monthsWithInvestments)
            : 0;

        // Distribuição por classe de ativo
        $byAssetType = $investments->groupBy('asset_type')->map(function (Collection $items, string $type) use ($totalInvestedCents) {
            $sum = (int) $items->sum('amount_cents');
            $pct = $totalInvestedCents > 0 ? round(($sum / $totalInvestedCents) * 100, 1) : 0.0;

            return [
                'asset_type' => $type,
                'total_cents' => $sum,
                'pct' => $pct,
                'count' => $items->count(),
            ];
        })->sortByDesc('total_cents')->values();

        // Distribuição por Instituição / Corretora
        $byInstitution = $investments->groupBy(fn (Investment $inv) => $inv->institution ?: 'Outros')->map(function (Collection $items, string $institution) use ($totalInvestedCents) {
            $sum = (int) $items->sum('amount_cents');
            $pct = $totalInvestedCents > 0 ? round(($sum / $totalInvestedCents) * 100, 1) : 0.0;

            return [
                'institution' => $institution,
                'total_cents' => $sum,
                'pct' => $pct,
                'count' => $items->count(),
            ];
        })->sortByDesc('total_cents')->values();

        // Subcategorias de Investimento para seleção no formulário
        $investmentCategories = $this->categoryRepository->getByType((int) $user->id, CategoryType::Investment, true);

        return [
            'year' => $year,
            'investments' => $investments,
            'monthly_investments' => $monthlyInvestments,
            'total_invested_cents' => $totalInvestedCents,
            'months_with_investments' => $monthsWithInvestments,
            'average_monthly_cents' => $averageMonthlyCents,
            'by_asset_type' => $byAssetType,
            'by_institution' => $byInstitution,
            'investment_categories' => $investmentCategories,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createForUser(User $user, array $data): Investment
    {
        return DB::transaction(function () use ($user, $data): Investment {
            $amountCents = Money::toCents((string) ($data['amount'] ?? ''));
            if ($amountCents <= 0) {
                throw new InvalidArgumentException('O valor do aporte deve ser maior que zero.');
            }

            $date = Carbon::parse($data['date']);
            $syncMonthly = ! empty($data['sync_monthly']);
            $transactionId = null;

            if ($syncMonthly) {
                $categoryId = ! empty($data['category_id']) ? (int) $data['category_id'] : null;

                $category = $categoryId
                    ? $this->categoryRepository->findForUser((int) $user->id, $categoryId)
                    : $this->categoryRepository
                        ->getByType((int) $user->id, CategoryType::Investment, true)
                        ->first();

                if (! $category || $category->type !== CategoryType::Investment) {
                    throw new AccessDeniedHttpException('Selecione uma categoria de investimento do seu próprio perfil.');
                }

                $transaction = $this->transactionRepository->create([
                    'user_id' => (int) $user->id,
                    'category_id' => $category->id,
                    'year' => (int) $date->year,
                    'month' => (int) $date->month,
                    'description' => 'Aporte: '.trim((string) $data['name']),
                    'amount_cents' => $amountCents,
                    'occurred_on' => $date->format('Y-m-d'),
                    'notes' => isset($data['notes']) ? trim((string) $data['notes']) : 'Sincronizado do módulo de investimentos',
                ]);
                $transactionId = $transaction->id;
            }

            return $this->investmentRepository->create([
                'user_id' => (int) $user->id,
                'transaction_id' => $transactionId,
                'name' => trim((string) $data['name']),
                'asset_type' => trim((string) $data['asset_type']),
                'institution' => isset($data['institution']) ? trim((string) $data['institution']) : null,
                'amount_cents' => $amountCents,
                'date' => $data['date'],
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateForUser(User $user, int $id, array $data): Investment
    {
        return DB::transaction(function () use ($user, $id, $data): Investment {
            $investment = $this->investmentRepository->findForUser((int) $user->id, $id);
            if (! $investment) {
                throw new AccessDeniedHttpException('Aporte não encontrado.');
            }

            $amountCents = Money::toCents((string) ($data['amount'] ?? ''));
            if ($amountCents <= 0) {
                throw new InvalidArgumentException('O valor do aporte deve ser maior que zero.');
            }

            $date = Carbon::parse($data['date']);
            $name = trim((string) $data['name']);
            $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : null;

            if ($investment->transaction_id) {
                $transaction = $this->transactionRepository->findForUser(
                    (int) $user->id,
                    (int) $investment->transaction_id,
                );

                if ($transaction) {
                    $this->transactionRepository->update($transaction, [
                        'description' => 'Aporte: '.$name,
                        'amount_cents' => $amountCents,
                        'occurred_on' => $date->toDateString(),
                        'year' => $date->year,
                        'month' => $date->month,
                        'notes' => $notes,
                    ]);
                }
            }

            $this->investmentRepository->update($investment, [
                'name' => $name,
                'asset_type' => trim((string) $data['asset_type']),
                'institution' => isset($data['institution']) && trim((string) $data['institution']) !== ''
                    ? trim((string) $data['institution'])
                    : null,
                'amount_cents' => $amountCents,
                'date' => $date->toDateString(),
                'notes' => $notes,
            ]);

            return $investment->refresh();
        });
    }

    public function deleteForUser(User $user, int $id): bool
    {
        return DB::transaction(function () use ($user, $id): bool {
            $inv = $this->investmentRepository->findForUser((int) $user->id, $id);
            if (! $inv) {
                return false;
            }

            // Se possuir transação vinculada no controle mensal, remove para manter consistência
            if ($inv->transaction_id) {
                $tx = $this->transactionRepository->findForUser((int) $user->id, (int) $inv->transaction_id);
                if ($tx) {
                    $this->transactionRepository->delete($tx);
                }
            }

            return $this->investmentRepository->delete($inv);
        });
    }
}
