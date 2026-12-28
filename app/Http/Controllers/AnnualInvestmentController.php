<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreInvestmentRequest;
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

    public function store(StoreInvestmentRequest $request): RedirectResponse
    {
        $validated = $request->validated();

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
