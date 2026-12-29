<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-bold text-xl text-slate-900 dark:text-slate-100 leading-tight">
                Como começar
            </h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Um guia rápido para usar seu controle financeiro.
            </p>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <section class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 sm:p-6">
                <h3 class="font-bold text-slate-900 dark:text-white">1. Proteja sua conta</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                    Se recebeu uma senha temporária do administrador, troque-a em Meu Perfil. A nova senha precisa ter pelo menos 8 caracteres. Se esquecer, peça ao administrador para redefini-la.
                </p>
                <a href="{{ route('profile.edit') }}" class="mt-3 inline-flex min-h-11 items-center font-semibold text-sm text-emerald-700 dark:text-emerald-400 hover:underline">
                    Abrir Meu Perfil
                </a>
            </section>

            <section class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 sm:p-6">
                <h3 class="font-bold text-slate-900 dark:text-white">2. Configure o Molde Mensal</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                    Cadastre uma vez as receitas e despesas que se repetem. Ao abrir um mês, os itens ativos que ainda não existem nele são incluídos no Controle Mensal; confira e ajuste os valores daquele mês quando necessário.
                </p>
                <a href="{{ route('recurring-templates.index') }}" class="mt-3 inline-flex min-h-11 items-center font-semibold text-sm text-emerald-700 dark:text-emerald-400 hover:underline">
                    Abrir Molde Mensal
                </a>
            </section>

            <section class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 sm:p-6">
                <h3 class="font-bold text-slate-900 dark:text-white">3. Registre receitas e despesas</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                    No Controle Mensal, escolha o mês e use Novo Lançamento. Informe valor, descrição e categoria. A observação é opcional; use-a para um detalhe útil, como local ou motivo.
                </p>
                <a href="{{ route('dashboard') }}" class="mt-3 inline-flex min-h-11 items-center font-semibold text-sm text-emerald-700 dark:text-emerald-400 hover:underline">
                    Abrir Controle Mensal
                </a>
            </section>

            <section class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 sm:p-6">
                <h3 class="font-bold text-slate-900 dark:text-white">4. Entenda os investimentos</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                    A carteira registra aportes por ativo. O Controle Mensal registra o efeito do aporte no orçamento. Ao cadastrar um aporte, marque a sincronização com o mês se quiser criar também essa saída; não registre a mesma saída manualmente de novo.
                </p>
                <a href="{{ route('investments.annual') }}" class="mt-3 inline-flex min-h-11 items-center font-semibold text-sm text-emerald-700 dark:text-emerald-400 hover:underline">
                    Abrir Investimentos
                </a>
            </section>

            <section class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-5 sm:p-6">
                <h3 class="font-bold text-slate-900 dark:text-white">5. Use a IA se quiser</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                    O assistente é opcional. Leia o aviso de privacidade antes de autorizar o envio de dados ao Google Gemini. Revise cada sugestão e confirme apenas se estiver correta; fotos exigem uma autorização específica.
                </p>
            </section>
        </div>
    </div>
</x-app-layout>
