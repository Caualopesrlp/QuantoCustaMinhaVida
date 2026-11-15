<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Investment;
use App\Models\User;
use App\Repositories\Contracts\InvestmentRepositoryInterface;
use App\Repositories\Contracts\TransactionRepositoryInterface;
use App\Support\Money;
use Illuminate\Support\Collection;

class InvestmentService
{
    public function __construct(
        private readonly InvestmentRepositoryInterface $investmentRepository,
        private readonly TransactionRepositoryInterface $transactionRepository,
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

        return [
            'year' => $year,
            'investments' => $investments,
            'monthly_investments' => $monthlyInvestments,
            'total_invested_cents' => $totalInvestedCents,
            'months_with_investments' => $monthsWithInvestments,
            'average_monthly_cents' => $averageMonthlyCents,
            'by_asset_type' => $byAssetType,
            'by_institution' => $byInstitution,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createForUser(User $user, array $data): Investment
    {
        $amountCents = Money::parseCents((string) ($data['amount'] ?? 0));

        return $this->investmentRepository->create([
            'user_id' => (int) $user->id,
            'name' => trim((string) $data['name']),
            'asset_type' => trim((string) $data['asset_type']),
            'institution' => isset($data['institution']) ? trim((string) $data['institution']) : null,
            'amount_cents' => $amountCents,
            'date' => $data['date'],
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
        ]);
    }

    public function deleteForUser(User $user, int $id): bool
    {
        $inv = $this->investmentRepository->findForUser((int) $user->id, $id);
        if (! $inv) {
            return false;
        }

        return $this->investmentRepository->delete($inv);
    }
}
