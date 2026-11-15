<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\InvestmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AnnualInvestmentController extends Controller
{
    public function __construct(
        private readonly InvestmentService $investmentService,
    ) {}

    public function index(Request $request, ?int $year = null): View
    {
        $resolvedYear = $year ?? (int) $request->query('year', (int) now()->format('Y'));
        $resolvedYear = max(2000, min(2100, $resolvedYear));

        $report = $this->investmentService->getAnnualInvestmentReport($request->user(), $resolvedYear);

        return view('investments.annual', [
            'report' => $report,
            'year' => $resolvedYear,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'asset_type' => ['required', 'string', 'max:60'],
            'institution' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'string'],
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'sync_monthly' => ['nullable', 'boolean'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $this->investmentService->createForUser($request->user(), $validated);

        $year = (int) date('Y', strtotime($validated['date']));

        return redirect()
            ->route('investments.annual', ['year' => $year])
            ->with('status', 'Aporte registrado com sucesso no módulo de Investimentos.');
    }

    public function destroy(Request $request, int $investment): RedirectResponse
    {
        $this->investmentService->deleteForUser($request->user(), $investment);

        return redirect()
            ->back()
            ->with('status', 'Aporte removido com sucesso.');
    }
}
