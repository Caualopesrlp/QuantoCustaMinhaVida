<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Investment;
use Illuminate\Support\Collection;

interface InvestmentRepositoryInterface
{
    /**
     * @return Collection<int, Investment>
     */
    public function getByYear(int $userId, int $year): Collection;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Investment;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Investment $investment, array $data): bool;

    public function delete(Investment $investment): bool;

    public function findForUser(int $userId, int $id): ?Investment;

    public function findByTransactionForUser(int $userId, int $transactionId): ?Investment;
}
