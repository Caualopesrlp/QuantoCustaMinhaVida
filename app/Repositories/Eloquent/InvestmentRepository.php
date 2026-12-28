<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Investment;
use App\Repositories\Contracts\InvestmentRepositoryInterface;
use Illuminate\Support\Collection;

class InvestmentRepository implements InvestmentRepositoryInterface
{
    /**
     * @return Collection<int, Investment>
     */
    public function getByYear(int $userId, int $year): Collection
    {
        return Investment::query()
            ->with(['transaction.category'])
            ->where('user_id', $userId)
            ->whereYear('date', $year)
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Investment
    {
        return Investment::create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Investment $investment, array $data): bool
    {
        return $investment->update($data);
    }

    public function delete(Investment $investment): bool
    {
        return (bool) $investment->delete();
    }

    public function findForUser(int $userId, int $id): ?Investment
    {
        return Investment::query()
            ->where('user_id', $userId)
            ->where('id', $id)
            ->first();
    }

    public function findByTransactionForUser(int $userId, int $transactionId): ?Investment
    {
        return Investment::query()
            ->where('user_id', $userId)
            ->where('transaction_id', $transactionId)
            ->first();
    }
}
