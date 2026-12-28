<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasDuplicates = DB::table('transactions')
            ->select('user_id', 'year', 'month', 'recurring_template_id')
            ->whereNotNull('recurring_template_id')
            ->groupBy('user_id', 'year', 'month', 'recurring_template_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicates) {
            throw new RuntimeException(
                'Duplicate recurring transactions exist. Resolve them before applying the unique template/month index.'
            );
        }

        Schema::table('transactions', function (Blueprint $table): void {
            $table->unique(
                ['user_id', 'year', 'month', 'recurring_template_id'],
                'transactions_template_month_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropUnique('transactions_template_month_unique');
        });
    }
};
