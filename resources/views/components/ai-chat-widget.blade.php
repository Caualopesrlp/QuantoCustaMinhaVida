<div x-data="{
    open: false,
    expanded: false,
    loading: false,
    messageText: '',
    messages: [],
    csrfToken: document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content'),

    init() {
        this.$watch('open', value => {
            if (value && this.messages.length === 0) {
                this.loadHistory();
            }
            if (value) {
                this.$nextTick(() => this.scrollToBottom());
            }
        });
    },

    async loadHistory() {
        try {
            const res = await fetch('{{ route('chat-ai.history') }}');
            if (res.ok) {
                const data = await res.json();
                this.messages = data.messages || [];
                this.$nextTick(() => this.scrollToBottom());
            }
        } catch (e) {
            console.error('Erro ao carregar histórico do chat', e);
        }
    },

    async sendMessage() {
        const text = this.messageText.trim();
        if (!text || this.loading) return;

        this.messageText = '';
        this.messages.push({
            id: 'temp-' + Date.now(),
            role: 'user',
            content: text,
            created_at: new Date().toISOString()
        });

        this.loading = true;
        this.$nextTick(() => this.scrollToBottom());

        try {
            const res = await fetch('{{ route('chat-ai.send') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ message: text })
            });

            if (res.ok) {
                const data = await res.json();
                if (data.message) {
                    this.messages.push(data.message);
                }
            } else {
                this.messages.push({
                    role: 'model',
                    content: 'Ocorreu um erro ao processar sua mensagem. Verifique sua conexão e tente novamente.'
                });
            }
        } catch (e) {
            this.messages.push({
                role: 'model',
                content: 'Falha de comunicação com o servidor.'
            });
        } finally {
            this.loading = false;
            this.$nextTick(() => this.scrollToBottom());
        }
    },

    async undoAction(messageId) {
        if (!confirm('Deseja realmente desfazer este lançamento/ação?')) return;

        try {
            const res = await fetch(`{{ url('/chat-ai/undo') }}/${messageId}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken,
                    'Accept': 'application/json'
                }
            });

            if (res.ok) {
                const data = await res.json();
                if (data.success) {
                    const msg = this.messages.find(m => m.id === messageId);
                    if (msg) {
                        msg.is_undone = true;
                    }
                    alert('Ação desfeita com sucesso!');
                } else {
                    alert(data.message || 'Não foi possível desfazer.');
                }
            }
        } catch (e) {
            alert('Erro ao tentar desfazer a ação.');
        }
    },

    async clearChat() {
        if (!confirm('Deseja limpar todo o histórico da conversa?')) return;

        try {
            const res = await fetch('{{ route('chat-ai.clear') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': this.csrfToken,
                    'Accept': 'application/json'
                }
            });

            if (res.ok) {
                this.messages = [];
            }
        } catch (e) {
            console.error('Erro ao limpar conversa', e);
        }
    },

    scrollToBottom() {
        const box = this.$refs.chatBody;
        if (box) {
            box.scrollTop = box.scrollHeight;
        }
    }
}" class="fixed bottom-5 end-5 z-40">

    <!-- Botão Flutuante Circular -->
    <button type="button"
            @click="open = !open"
            x-show="!open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-75"
            x-transition:enter-end="opacity-100 scale-100"
            class="flex items-center gap-2.5 px-4 py-3 rounded-full bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-semibold text-sm shadow-xl shadow-emerald-950/20 active:scale-95 transition-all">
        <svg class="w-5 h-5 text-emerald-200 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
        </svg>
        <span>Assistente IA</span>
    </button>

    <!-- Painel Drawer do Chat -->
    <div x-show="open"
         x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-4 scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         :class="expanded ? 'w-[95vw] sm:w-[680px] h-[85vh]' : 'w-[92vw] sm:w-[410px] h-[560px]'"
         class="bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 flex flex-col overflow-hidden transition-all duration-200">

        <!-- Topo do Chat -->
        <div class="px-5 py-4 bg-gradient-to-r from-slate-900 via-emerald-950 to-slate-900 text-white flex items-center justify-between shrink-0">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-8 h-8 rounded-xl bg-emerald-500/20 border border-emerald-400/30 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                    </svg>
                </span>
                <div class="min-w-0">
                    <h3 class="font-bold text-sm leading-tight truncate">Assistente IA</h3>
                    <p class="text-[11px] text-emerald-200/80 truncate">Controle financeiro inteligente</p>
                </div>
            </div>

            <div class="flex items-center gap-1 shrink-0 text-slate-300">
                <button type="button" @click="clearChat()" class="p-1.5 hover:text-white rounded-lg transition" title="Limpar conversa">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                </button>
                <button type="button" @click="expanded = !expanded" class="p-1.5 hover:text-white rounded-lg transition hidden sm:inline-flex" :title="expanded ? 'Reduzir janela' : 'Expandir janela'">
                    <svg x-show="!expanded" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                    </svg>
                    <svg x-show="expanded" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="display: none;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9L4 4m0 0h4m-4 0v4m11-4l5 5m0-5h-4m4 0v4M9 15l-5 5m0 0h4m-4 0v-4m11 4l5-5m0 5h-4m4 0v-4" />
                    </svg>
                </button>
                <button type="button" @click="open = false" class="p-1.5 hover:text-white rounded-lg transition" title="Fechar">
                    ✕
                </button>
            </div>
        </div>

        <!-- Corpo das Mensagens -->
        <div x-ref="chatBody" class="flex-1 overflow-y-auto p-4 space-y-3.5 text-xs bg-slate-50/50 dark:bg-slate-950/40">
            <!-- Boas-vindas Inicial -->
            <template x-if="messages.length === 0 && !loading">
                <div class="text-center py-6 px-4 space-y-3 text-slate-500 dark:text-slate-400">
                    <div class="w-12 h-12 rounded-2xl bg-emerald-100 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center mx-auto">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                        </svg>
                    </div>
                    <div>
                        <p class="font-bold text-slate-800 dark:text-slate-200 text-sm">Como posso ajudar suas finanças?</p>
                        <p class="text-[11px] mt-1 text-slate-500 dark:text-slate-400">Você pode me pedir para lançar despesas, criar subcategorias ou analisar seus gastos.</p>
                    </div>

                    <div class="grid grid-cols-1 gap-1.5 pt-2 text-left">
                        <button type="button" @click="messageText = 'Gastei R$ 45,00 no almoço hoje'; sendMessage()"
                                class="p-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-emerald-500 text-[11px] text-slate-700 dark:text-slate-300 transition">
                            💡 "Gastei R$ 45,00 no almoço hoje"
                        </button>
                        <button type="button" @click="messageText = 'Como estão meus gastos este mês?'; sendMessage()"
                                class="p-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-emerald-500 text-[11px] text-slate-700 dark:text-slate-300 transition">
                            📊 "Como estão meus gastos este mês?"
                        </button>
                        <button type="button" @click="messageText = 'Crie a subcategoria Cursos em Despesas Variáveis'; sendMessage()"
                                class="p-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-emerald-500 text-[11px] text-slate-700 dark:text-slate-300 transition">
                            🏷️ "Crie a subcategoria Cursos em Despesas Variáveis"
                        </button>
                    </div>
                </div>
            </template>

            <!-- Renderizador de Mensagens -->
            <template x-for="msg in messages" :key="msg.id || msg.content">
                <div :class="msg.role === 'user' ? 'flex justify-end' : 'flex justify-start'">
                    <div :class="msg.role === 'user'
                            ? 'bg-emerald-600 text-white rounded-2xl rounded-tr-xs px-4 py-2.5 max-w-[85%] shadow-xs'
                            : 'bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-800 rounded-2xl rounded-tl-xs px-4 py-3 max-w-[88%] shadow-xs space-y-2'">

                        <div class="whitespace-pre-wrap leading-relaxed" x-text="msg.content"></div>

                        <!-- Card de Ação Executada com Botão Desfazer -->
                        <template x-if="msg.action_type && !msg.is_undone">
                            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                                <span class="text-[11px] text-emerald-600 dark:text-emerald-400 font-semibold flex items-center gap-1">
                                    <span>✓ Lançado no sistema</span>
                                </span>
                                <button type="button"
                                        @click="undoAction(msg.id)"
                                        class="px-2 py-1 rounded-lg bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-100 dark:hover:bg-rose-900 text-rose-600 dark:text-rose-300 text-[11px] font-bold transition">
                                    Desfazer
                                </button>
                            </div>
                        </template>

                        <!-- Indicativo de Ação Desfeita -->
                        <template x-if="msg.action_type && msg.is_undone">
                            <div class="pt-1.5 text-[11px] text-slate-400 italic">
                                ↺ Lançamento desfeito
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            <!-- Indicador de Carregamento -->
            <div x-show="loading" class="flex justify-start">
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl rounded-tl-xs px-4 py-3 text-slate-500 dark:text-slate-400 flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                    <span class="text-[11px] font-medium">Analisando suas finanças...</span>
                </div>
            </div>
        </div>

        <!-- Rodapé com Input -->
        <div class="p-3 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800 shrink-0">
            <form @submit.prevent="sendMessage()" class="flex items-center gap-2">
                <input type="text"
                       x-model="messageText"
                       :disabled="loading"
                       placeholder="Pergunte ou diga o que você gastou..."
                       class="flex-1 rounded-xl border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80 text-slate-900 dark:text-white text-xs py-2.5 px-3.5 focus:border-emerald-500 focus:ring-emerald-500 transition">
                <button type="submit"
                        :disabled="loading || !messageText.trim()"
                        class="p-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white transition shrink-0"
                        title="Enviar mensagem">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                    </svg>
                </button>
            </form>
        </div>
    </div>
</div>
