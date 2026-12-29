<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AnnualInvestmentController;
use App\Http\Controllers\AnnualSummaryController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChatAiController;
use App\Http\Controllers\MonthlyDashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecurringTemplateController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

// Healthcheck leve que tambem mantem o banco (Supabase) ativo quando pingado por UptimeRobot / Cron-Job.org
Route::get('/health/db', function () {
    try {
        DB::select('SELECT 1');

        return response()->json(['status' => 'ok'], 200);
    } catch (Throwable $e) {
        Log::warning('Database health check failed.', ['exception' => $e::class]);

        return response()->json(['status' => 'error'], 500);
    }
})->name('health.db');

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [MonthlyDashboardController::class, 'index'])->name('dashboard');
    Route::view('/como-usar', 'guide.index')->name('guide.index');
    Route::get('/financas/{year?}/{month?}', [MonthlyDashboardController::class, 'index'])
        ->whereNumber(['year', 'month'])
        ->name('dashboard.monthly');
    Route::post('/financas/{year}/{month}/gerar-fixas', [MonthlyDashboardController::class, 'generateRecurring'])
        ->whereNumber(['year', 'month'])
        ->name('dashboard.generate-recurring');

    // Lançamentos individuais (Transactions)
    Route::post('/lancamentos', [TransactionController::class, 'store'])->name('transactions.store');
    Route::put('/lancamentos/{transaction}', [TransactionController::class, 'update'])
        ->whereNumber('transaction')
        ->name('transactions.update');
    Route::delete('/lancamentos/{transaction}', [TransactionController::class, 'destroy'])
        ->whereNumber('transaction')
        ->name('transactions.destroy');

    // Tela Independente 1: Investimentos
    Route::get('/investimentos/{year?}', [AnnualInvestmentController::class, 'index'])
        ->whereNumber('year')
        ->name('investments.annual');
    Route::post('/investimentos', [AnnualInvestmentController::class, 'store'])
        ->name('investments.store');
    Route::delete('/investimentos/{investment}', [AnnualInvestmentController::class, 'destroy'])
        ->whereNumber('investment')
        ->name('investments.destroy');

    // Tela Independente 2: Resumo Anual (Ano)
    Route::get('/ano/{year?}', [AnnualSummaryController::class, 'index'])
        ->whereNumber('year')
        ->name('annual.summary');

    // Molde Mensal (Recorrências)
    Route::get('/modelo-fixo', [RecurringTemplateController::class, 'index'])->name('recurring-templates.index');
    Route::post('/modelo-fixo', [RecurringTemplateController::class, 'store'])->name('recurring-templates.store');
    Route::put('/modelo-fixo/{recurringTemplate}', [RecurringTemplateController::class, 'update'])
        ->whereNumber('recurringTemplate')
        ->name('recurring-templates.update');
    Route::delete('/modelo-fixo/{recurringTemplate}', [RecurringTemplateController::class, 'destroy'])
        ->whereNumber('recurringTemplate')
        ->name('recurring-templates.destroy');

    // Categorias Principais, Tipos & Regra 50-30-20
    Route::get('/categorias', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('/categorias', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('/categorias/bloco', [CategoryController::class, 'updateGroup'])->name('categories.groups.update');
    Route::delete('/categorias/bloco', [CategoryController::class, 'destroyGroup'])->name('categories.groups.destroy');
    Route::put('/categorias/{category}', [CategoryController::class, 'update'])
        ->whereNumber('category')
        ->name('categories.update');
    Route::delete('/categorias/{category}', [CategoryController::class, 'destroy'])
        ->whereNumber('category')
        ->name('categories.destroy');
    Route::post('/categorias/{category}/tipos', [CategoryController::class, 'storeExpenseType'])
        ->whereNumber('category')
        ->name('categories.expense-types.store');
    Route::put('/tipos-despesa/{expenseType}', [CategoryController::class, 'updateExpenseType'])
        ->whereNumber('expenseType')
        ->name('categories.expense-types.update');
    Route::delete('/tipos-despesa/{expenseType}', [CategoryController::class, 'destroyExpenseType'])
        ->whereNumber('expenseType')
        ->name('categories.expense-types.destroy');
    Route::patch('/categorias/regra-orcamento', [CategoryController::class, 'updateBudgetRule'])
        ->name('categories.budget-rule.update');

    // Assistente Financeiro IA
    Route::prefix('chat-ai')->name('chat-ai.')->group(function () {
        Route::get('/history', [ChatAiController::class, 'history'])->name('history');
        Route::post('/send', [ChatAiController::class, 'send'])->name('send');
        Route::post('/consent', [ChatAiController::class, 'updateConsent'])->name('consent.update');
        Route::post('/clear', [ChatAiController::class, 'clear'])->name('clear');
        Route::post('/confirm/{messageId}', [ChatAiController::class, 'confirm'])
            ->whereNumber('messageId')
            ->name('confirm');
        Route::post('/cancel/{messageId}', [ChatAiController::class, 'cancel'])
            ->whereNumber('messageId')
            ->name('cancel');
        Route::post('/undo/{messageId}', [ChatAiController::class, 'undo'])
            ->whereNumber('messageId')
            ->name('undo');
    });
});

// Painel Admin & Gestão de Usuários
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('/users', [AdminUserController::class, 'index'])->name('users.list');
    Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
    Route::post('/users/{user}/reset-password', [AdminUserController::class, 'resetPassword'])
        ->whereNumber('user')
        ->name('users.reset-password');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
