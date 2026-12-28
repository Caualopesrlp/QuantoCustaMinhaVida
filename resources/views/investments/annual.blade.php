@php
    use App\Support\Money;

    $year = $report['year'];
    $investments = $report['investments'];
    $monthlyInvestments = $report['monthly_investments'];
    $byAssetType = $report['by_asset_type'];
    $byInstitution = $report['by_institution'];
    $investmentCategories = $report['investment_categories'] ?? collect();
@endphp

<x-app-layout>
    <div x-data="{ showModal: false }" class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if (session('status'))
                <div class="rounded-xl bg-teal-50 dark:bg-teal-950/60 border border-teal-200 dark:border-teal-800 px-4 py-3 text-sm font-medium text-teal-800 dark:text-teal-200">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-xl bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 px-4 py-3 text-sm text-rose-800 dark:text-rose-200">
                    <ul class="list-disc ms-5 space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Cabeçalho de Investimentos -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white">Módulo de Investimentos ({{ $year }})</h1>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                        Controle dedicado de aportes por ativo, instituição e classe (Renda Fixa, Ações, FIIs, etc.).
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" @click="showModal = true"
                            class="inline-flex items-center justify-center min-h-11 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold transition shadow-xs gap-1.5">
                        <span>+ Registrar Aporte</span>
                    </button>

                    <div class="flex items-center gap-2">
                        <a href="{{ route('investments.annual', ['year' => $year - 1]) }}"
                           class="inline-flex items-center justify-center min-h-11 px-3.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-sm font-semibold text-slate-700 dark:text-slate-200 transition">
                            &larr; {{ $year - 1 }}
                        </a>
                        <span class="inline-flex items-center min-h-11 px-4 rounded-xl bg-teal-600 text-white text-sm font-bold">{{ $year }}</span>
                        <a href="{{ route('investments.annual', ['year' => $year + 1]) }}"
                           class="inline-flex items-center justify-center min-h-11 px-3.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-sm font-semibold text-slate-700 dark:text-slate-200 transition">
                            {{ $year + 1 }} &rarr;
                        </a>
                    </div>
                </div>
            </div>

            <!-- KPIs Dedicados de Investimentos -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div class="bg-teal-600 text-white rounded-2xl p-5 shadow-xs">
                    <div class="text-xs font-semibold uppercase tracking-wider text-teal-100">Total Investido em {{ $year }}</div>
                    <div class="text-2xl font-extrabold mt-2">{{ Money::format($report['total_invested_cents']) }}</div>
                    <div class="text-xs text-teal-200 mt-1.5">{{ $investments->count() }} aporte(s) registrados no ano</div>
                </div>

                <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-200 dark:border-slate-800 shadow-xs">
                    <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Média Mensal Aportada</div>
                    <div class="text-2xl font-bold text-slate-900 dark:text-white mt-2">
                        {{ Money::format($report['average_monthly_cents']) }}
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 mt-1.5">
                        Em {{ $report['months_with_investments'] }} mês(es) com aporte
                    </div>
                </div>

                <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-200 dark:border-slate-800 shadow-xs">
                    <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Diversificação</div>
                    <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-2">
                        {{ $byAssetType->count() }} classes / {{ $byInstitution->count() }} instituições
                    </div>
                    <div class="text-xs text-slate-500 dark:text-slate-400 mt-1.5">
                        Alocação do patrimônio aportado
                    </div>
                </div>
            </div>

            <!-- Distribuição por Classe e Instituição -->
            @if($byAssetType->isNotEmpty())
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Classes de Ativos -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs p-5">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider mb-4">
                            Alocação por Classe de Ativo
                        </h3>
                        <div class="space-y-3">
                            @foreach($byAssetType as $asset)
                                <div>
                                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1 text-xs mb-1">
                                        <span class="font-semibold break-words text-slate-700 dark:text-slate-200">{{ $asset['asset_type'] }} ({{ $asset['count'] }})</span>
                                        <span class="font-bold break-words text-slate-900 dark:text-white">{{ Money::format($asset['total_cents']) }} ({{ $asset['pct'] }}%)</span>
                                    </div>
                                    <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-2 overflow-hidden">
                                        <div class="bg-teal-500 h-2 rounded-full" style="width: {{ $asset['pct'] }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <!-- Instituições / Corretoras -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs p-5">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider mb-4">
                            Alocação por Instituição / Corretora
                        </h3>
                        <div class="space-y-3">
                            @foreach($byInstitution as $inst)
                                <div>
                                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1 text-xs mb-1">
                                        <span class="font-semibold break-words text-slate-700 dark:text-slate-200">{{ $inst['institution'] }} ({{ $inst['count'] }})</span>
                                        <span class="font-bold break-words text-slate-900 dark:text-white">{{ Money::format($inst['total_cents']) }} ({{ $inst['pct'] }}%)</span>
                                    </div>
                                    <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-2 overflow-hidden">
                                        <div class="bg-emerald-500 h-2 rounded-full" style="width: {{ $inst['pct'] }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            <!-- Tabela de Meses -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs overflow-hidden">
                <div class="px-5 py-4 bg-slate-900 dark:bg-slate-800/90 text-white flex items-center justify-between">
                    <span class="font-bold text-sm uppercase tracking-wider">Aportes Mês a Mês — {{ $year }}</span>
                </div>
                <div class="lg:hidden divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach($monthlyInvestments as $m)
                        <article class="p-4 sm:p-5">
                            <div class="flex items-start justify-between gap-3">
                                <h3 class="min-w-0 flex-1 font-semibold break-words text-slate-900 dark:text-white">{{ $m['name'] }}</h3>
                                <span class="max-w-[55%] text-right font-bold break-words {{ $m['invested_cents'] > 0 ? 'text-teal-600 dark:text-teal-400' : 'text-slate-400 dark:text-slate-500' }}">
                                    {{ $m['invested_cents'] > 0 ? Money::format($m['invested_cents']) : '—' }}
                                </span>
                            </div>
                            <p class="mt-2 text-xs text-slate-600 dark:text-slate-300 break-words">
                                <span class="font-semibold text-slate-500 dark:text-slate-400">Ativos no mês: </span>
                                @if($m['items']->isNotEmpty())
                                    {{ $m['items']->pluck('name')->unique()->join(', ') }}
                                @else
                                    —
                                @endif
                            </p>
                        </article>
                    @endforeach
                </div>

                <div class="hidden lg:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs font-semibold uppercase text-slate-600 dark:text-slate-400">
                            <tr>
                                <th class="px-5 py-3 text-left">Mês</th>
                                <th class="px-5 py-3 text-right">Total Aportado (R$)</th>
                                <th class="px-5 py-3 text-left">Ativos no Mês</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach($monthlyInvestments as $m)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">
                                    <td class="px-5 py-3 font-semibold text-slate-900 dark:text-slate-100">
                                        {{ $m['name'] }}
                                    </td>
                                    <td class="px-5 py-3 text-right font-bold {{ $m['invested_cents'] > 0 ? 'text-teal-600 dark:text-teal-400' : 'text-slate-300 dark:text-slate-700' }}">
                                        {{ $m['invested_cents'] > 0 ? Money::format($m['invested_cents']) : '—' }}
                                    </td>
                                    <td class="px-5 py-3 text-xs text-slate-600 dark:text-slate-300">
                                        @if($m['items']->isNotEmpty())
                                            {{ $m['items']->pluck('name')->unique()->join(', ') }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Lista de Aportes com Exclusão -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs overflow-hidden">
                <div class="px-5 py-4 bg-slate-900 dark:bg-slate-800/90 text-white flex items-center justify-between">
                    <span class="font-bold text-sm uppercase tracking-wider">Histórico de Aportes em {{ $year }}</span>
                    <span class="text-xs text-slate-300">{{ $investments->count() }} aporte(s)</span>
                </div>

                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($investments as $inv)
                        <div class="px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">
                            <div class="flex flex-wrap items-center gap-2 min-w-0">
                                <span class="font-semibold text-sm break-words text-slate-900 dark:text-white">{{ $inv->name }}</span>
                                <span class="text-xs px-2.5 py-0.5 rounded-full bg-teal-50 dark:bg-teal-950/70 text-teal-700 dark:text-teal-300 font-medium">
                                    {{ $inv->asset_type }}
                                </span>
                                @if($inv->institution)
                                    <span class="text-xs px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-medium">
                                        {{ $inv->institution }}
                                    </span>
                                @endif
                                @if($inv->transaction_id)
                                    <span class="text-[11px] px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/70 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 font-semibold" title="Refletido no controle financeiro mensal">
                                        ✓ No Caixa Mensal
                                    </span>
                                @endif
                                @if($inv->notes)
                                    <span class="text-xs break-words text-slate-500 dark:text-slate-400">&mdash; {{ $inv->notes }}</span>
                                @endif
                            </div>

                            <div class="flex items-center justify-between sm:justify-end gap-4 shrink-0">
                                <span class="text-xs text-slate-400 dark:text-slate-500">
                                    {{ $inv->date->format('d/m/Y') }}
                                </span>
                                <span class="font-bold text-sm text-teal-600 dark:text-teal-400">
                                    {{ Money::format($inv->amount_cents) }}
                                </span>
                                <form method="POST" action="{{ route('investments.destroy', $inv->id) }}"
                                      onsubmit="return confirm('Deseja excluir o aporte {{ $inv->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="inline-flex items-center min-h-11 px-2 text-xs text-rose-500 hover:text-rose-700 font-semibold" title="Remover aporte">
                                        Excluir
                                    </button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="p-8 text-center text-sm text-slate-500 dark:text-slate-400">
                            Nenhum aporte registrado ainda em {{ $year }}. Clique em "+ Registrar Aporte" para começar.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Modal Registrar Novo Aporte -->
        <div x-show="showModal" x-cloak
             class="fixed inset-0 z-50 flex items-start sm:items-center justify-center bg-slate-900/60 backdrop-blur-xs overflow-y-auto p-3 sm:p-4">
            <div @click.away="showModal = false"
                 class="my-auto bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-800 max-w-lg w-full max-h-[calc(100dvh-1.5rem)] overflow-y-auto p-4 sm:p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-bold text-slate-900 dark:text-white">Registrar Novo Aporte</h3>
                    <button type="button" @click="showModal = false" class="inline-flex items-center justify-center min-h-11 min-w-11 -me-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" aria-label="Fechar">✕</button>
                </div>

                <form method="POST" action="{{ route('investments.store') }}" class="space-y-4">
                    @csrf

                    <div>
                        <label for="investment-name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase mb-1.5">Ativo / Aplicação</label>
                        <input id="investment-name" type="text" name="name" required placeholder="Ex: Tesouro Selic 2029, CDB Inter 100% CDI, MXRF11, Bitcoin..."
                               class="w-full rounded-xl border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:border-teal-500 focus:ring-teal-500">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="investment-asset-type" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase mb-1.5">Classe do Ativo</label>
                            <select id="investment-asset-type" name="asset_type" required
                                    class="w-full rounded-xl border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:border-teal-500 focus:ring-teal-500">
                                <option value="Renda Fixa">Renda Fixa (CDB, Tesouro, LCI)</option>
                                <option value="Ações">Ações</option>
                                <option value="FIIs">Fundos Imobiliários (FIIs)</option>
                                <option value="Cripto">Criptomoedas</option>
                                <option value="ETFs / Internacional">ETFs / Internacional</option>
                                <option value="Previdência Privada">Previdência Privada</option>
                                <option value="Outros">Outros</option>
                            </select>
                        </div>

                        <div>
                            <label for="investment-institution" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase mb-1.5">Corretora / Banco</label>
                            <input id="investment-institution" type="text" name="institution" placeholder="Ex: NuInvest, Rico, XP, Inter..."
                                   class="w-full rounded-xl border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:border-teal-500 focus:ring-teal-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="investment-amount" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase mb-1.5">Valor Aportado (R$)</label>
                            <input id="investment-amount" type="text" name="amount" required placeholder="Ex: 500,00"
                                   class="w-full rounded-xl border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:border-teal-500 focus:ring-teal-500">
                        </div>

                        <div>
                            <label for="investment-date" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase mb-1.5">Data do Aporte</label>
                            <input id="investment-date" type="date" name="date" required value="{{ date('Y-m-d') }}"
                                   class="w-full rounded-xl border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:border-teal-500 focus:ring-teal-500">
                        </div>
                    </div>

                    <div>
                        <label for="investment-notes" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase mb-1.5">Observações (Opcional)</label>
                        <input id="investment-notes" type="text" name="notes" placeholder="Ex: Taxa IPCA + 6,5% a.a., meta reserva de emergência..."
                               class="w-full rounded-xl border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white text-sm focus:border-teal-500 focus:ring-teal-500">
                    </div>

                    <!-- Sincronização Opcional com o Fluxo de Caixa Mensal -->
                    <div x-data="{ syncMonthly: false }" class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/80 space-y-3">
                        <div class="rounded-lg border border-teal-200 dark:border-teal-800 bg-teal-50 dark:bg-teal-950/40 p-3 text-xs leading-relaxed text-teal-900 dark:text-teal-100">
                            <p class="font-bold">Carteira de investimentos e Controle Mensal são registros diferentes.</p>
                            <p class="mt-1">
                                Este aporte sempre entra na carteira. Se marcar a opção abaixo, ele também será lançado como saída no mês correspondente. Se marcar, não cadastre a mesma saída manualmente no Controle Mensal.
                            </p>
                        </div>

                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" name="sync_monthly" value="1" x-model="syncMonthly"
                                   class="mt-0.5 rounded border-slate-300 dark:border-slate-600 text-teal-600 focus:ring-teal-500">
                            <div>
                                <span class="text-xs font-bold text-slate-900 dark:text-white block">
                                    Refletir saída no Controle Mensal de Caixa
                                </span>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 block mt-0.5 leading-relaxed">
                                    Cria automaticamente um lançamento vinculado na categoria de Investimentos.
                                </span>
                            </div>
                        </label>

                        <div x-show="syncMonthly" x-cloak class="pt-2 border-t border-slate-200 dark:border-slate-700">
                            <label for="investment-category-id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase mb-1.5">
                                Subcategoria de Destino no Caixa
                            </label>
                            <select id="investment-category-id" name="category_id"
                                    class="w-full rounded-xl border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-900 dark:text-white text-xs py-2 focus:border-teal-500 focus:ring-teal-500">
                                @foreach($investmentCategories as $invCat)
                                    <option value="{{ $invCat->id }}">{{ $invCat->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-2">
                        <button type="button" @click="showModal = false"
                                class="min-h-11 px-4 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-sm font-medium hover:bg-slate-50 dark:hover:bg-slate-800">
                            Cancelar
                        </button>
                        <button type="submit"
                                class="min-h-11 px-5 rounded-xl bg-teal-600 hover:bg-teal-500 text-white text-sm font-semibold">
                            Salvar Aporte
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
