<section>
    <header>
        <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">
            Privacidade do Assistente IA
        </h2>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
            Com sua autorização, mensagens e até quatro mensagens anteriores, nomes das categorias e percentuais da regra orçamentária podem ser enviados ao Google Gemini. Pedidos de resumo também enviam totais mensais e valores por categoria. Seu nome e e-mail não são enviados automaticamente.
        </p>
        <p class="mt-2 text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
            O histórico fica armazenado nesta aplicação até você limpá-lo no assistente. Revogar a autorização bloqueia novos envios, mas não apaga o histórico existente. Evite incluir dados que identifiquem você ou terceiros nas mensagens.
        </p>
    </header>

    <form method="post" action="{{ route('chat-ai.consent.update') }}" class="mt-5 space-y-4">
        @csrf
        <input type="hidden" name="accepted" value="0">
        <label for="ai-data-consent" class="flex items-start gap-3 text-sm text-slate-700 dark:text-slate-300">
            <input id="ai-data-consent" type="checkbox" name="accepted" value="1" @checked($user->ai_data_consent_at)
                   class="mt-0.5 rounded border-slate-300 dark:border-slate-600 text-emerald-600 focus:ring-emerald-500">
            <span>Autorizo o envio descrito acima para usar o Assistente IA. Posso revogar esta autorização a qualquer momento.</span>
        </label>

        <div class="flex items-center gap-4">
            <x-primary-button>Salvar preferência</x-primary-button>
            @if (session('status') === 'ai-consent-updated')
                <p class="text-sm text-emerald-600 dark:text-emerald-400 font-medium" role="status">Preferência de privacidade salva.</p>
            @endif
        </div>
    </form>
</section>
