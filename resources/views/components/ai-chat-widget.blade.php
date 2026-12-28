<div x-data="{
    open: false,
    expanded: false,
    loading: false,
    undoingMessageId: null,
    clearing: false,
    chatError: '',
    messageText: '',
    messages: [],
    consented: @json((bool) auth()->user()->ai_data_consent_at),
    consentChecked: false,
    consentLoading: false,
    consentError: '',
    imageFile: null,
    imagePreviewUrl: null,
    imageConsent: false,
    csrfToken: document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content'),

    init() {
        this.$watch('open', value => {
            if (value && this.messages.length === 0 && this.consented) {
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

    async grantConsent() {
        if (!this.consentChecked || this.consentLoading) return;

        this.consentLoading = true;
        this.consentError = '';

        try {
            const res = await fetch('{{ route('chat-ai.consent.update') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ accepted: true })
            });

            if (!res.ok) {
                this.consentError = 'Não foi possível salvar sua autorização. Tente novamente.';
                return;
            }

            this.consented = true;
            this.loadHistory();
        } catch (e) {
            this.consentError = 'Falha de comunicação ao salvar sua autorização.';
        } finally {
            this.consentLoading = false;
        }
    },

    async sendMessage() {
        const text = this.messageText.trim();
        if ((!text && !this.imageFile) || this.loading || !this.consented) return;
        if (this.imageFile && !this.imageConsent) {
            this.chatError = 'Autorize o envio desta imagem ao Google Gemini para continuar.';
            return;
        }

        const imageFile = this.imageFile;
        this.messageText = '';
        this.imageFile = null;
        this.imageConsent = false;
        if (this.imagePreviewUrl) URL.revokeObjectURL(this.imagePreviewUrl);
        this.imagePreviewUrl = null;
        this.chatError = '';
        this.messages.push({
            id: 'temp-' + Date.now(),
            role: 'user',
            content: text || 'Imagem anexada para análise.',
            created_at: new Date().toISOString()
        });

        this.loading = true;
        this.$nextTick(() => this.scrollToBottom());

        try {
            const formData = new FormData();
            if (text) formData.append('message', text);
            if (imageFile) {
                formData.append('image', imageFile);
                formData.append('image_consent', '1');
            }

            const res = await fetch('{{ route('chat-ai.send') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': this.csrfToken,
                    'Accept': 'application/json'
                },
                body: formData
            });

            if (res.ok) {
                const data = await res.json();
                if (data.message) {
                    this.messages.push(data.message);
                }
            } else if (res.status === 403) {
                const data = await res.json();
                this.consented = false;
                this.consentError = data.message || 'Autorize o envio de dados para usar o assistente.';
            } else {
                const data = await res.json().catch(() => ({}));
                this.chatError = data.message || Object.values(data.errors || {}).flat()[0] ||
                    'Ocorreu um erro ao processar sua mensagem. Verifique sua conexão e tente novamente.';
            }
        } catch (e) {
            this.chatError = 'Falha de comunicação com o servidor.';
        } finally {
            this.loading = false;
            this.$nextTick(() => this.scrollToBottom());
        }
    },

    selectImage(event) {
        const file = event.target.files?.[0] || null;
        if (this.imagePreviewUrl) URL.revokeObjectURL(this.imagePreviewUrl);
        this.imageFile = file;
        this.imageConsent = false;
        this.chatError = '';
        this.imagePreviewUrl = file ? URL.createObjectURL(file) : null;
        event.target.value = '';
    },

    removeImage() {
        if (this.imagePreviewUrl) URL.revokeObjectURL(this.imagePreviewUrl);
        this.imageFile = null;
        this.imagePreviewUrl = null;
        this.imageConsent = false;
    },

    canConfirmReceipt(message) {
        const items = message.action_payload?.args?.items || [];
        return items.length > 0 && items.every(item =>
            item.description?.trim() &&
            Number(item.amount) > 0 &&
            item.nature &&
            item.category_name?.trim() &&
            /^\d{4}-\d{2}-\d{2}$/.test(item.date)
        );
    },

    async resolveAction(message, action) {
        if (message.is_processing) return;
        message.is_processing = true;
        message.processingAction = action;

        try {
            const res = await fetch(`{{ url('/chat-ai') }}/${action}/${message.id}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(
                    action === 'confirm' && message.action_type === 'pending_receipt_transactions'
                        ? { receipt_items: message.action_payload.args.items }
                        : {}
                )
            });
            const data = await res.json();

            if (res.ok && data.success) {
                if (action === 'confirm' && data.message) {
                    Object.assign(message, data.message);
                } else {
                    message.content += '\n\nAção cancelada. Nenhuma alteração foi feita.';
                    message.action_type = 'action_cancelled';
                    message.action_payload = null;
                }
            } else {
                alert(data.message || 'Não foi possível concluir a ação.');
            }
        } catch (e) {
            alert('Erro ao comunicar com o servidor.');
        } finally {
            message.is_processing = false;
            message.processingAction = null;
        }
    },

    async undoAction(messageId) {
        if (this.undoingMessageId || this.clearing || !confirm('Deseja realmente desfazer este lançamento/ação?')) return;

        this.undoingMessageId = messageId;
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
            } else {
                alert('Não foi possível desfazer a ação. Tente novamente.');
            }
        } catch (e) {
            alert('Erro ao tentar desfazer a ação.');
        } finally {
            this.undoingMessageId = null;
        }
    },

    async clearChat() {
        if (this.clearing || this.loading || this.undoingMessageId || !confirm('Deseja limpar todo o histórico da conversa?')) return;

        this.clearing = true;
        this.chatError = '';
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
            } else {
                this.chatError = 'Não foi possível limpar o histórico. Tente novamente.';
            }
        } catch (e) {
            console.error('Erro ao limpar conversa', e);
            this.chatError = 'Falha de comunicação ao limpar o histórico.';
        } finally {
            this.clearing = false;
        }
    },

    scrollToBottom() {
        const box = this.$refs.chatBody;
        if (box) {
            box.scrollTop = box.scrollHeight;
        }
    }
}" class="fixed inset-x-3 bottom-[calc(env(safe-area-inset-bottom)+1rem)] z-40 flex justify-end sm:inset-x-auto sm:bottom-5 sm:right-5">

    <!-- Botão Flutuante Circular -->
    <button type="button"
            @click="open = !open"
            x-show="!open"
            aria-label="Abrir Assistente IA"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-75"
            x-transition:enter-end="opacity-100 scale-100"
            class="flex min-h-11 items-center gap-2.5 px-3 py-3 sm:px-4 rounded-full bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-semibold text-sm shadow-xl shadow-emerald-950/20 active:scale-95 transition-all">
        <svg class="w-5 h-5 text-emerald-200 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
        </svg>
        <span class="hidden sm:inline">Assistente IA</span>
    </button>

    <!-- Painel Drawer do Chat -->
    <div x-show="open"
         x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-4 scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         :class="expanded ? 'w-full sm:w-[680px] h-[85dvh] sm:h-[85vh]' : 'w-full sm:w-[410px] h-[560px]'"
         style="max-height: calc(100dvh - 2rem)"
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
                <button type="button" @click="clearChat()" :disabled="clearing || loading || undoingMessageId" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg enabled:hover:text-white disabled:cursor-not-allowed disabled:opacity-50 disabled:transition-none transition" :title="clearing ? 'Limpando conversa...' : 'Limpar conversa'" :aria-label="clearing ? 'Limpando conversa' : 'Limpar conversa'">
                    <svg x-show="!clearing" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                    <svg x-show="clearing" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke-width="3" class="opacity-25" />
                        <path d="M21 12a9 9 0 00-9-9" stroke-width="3" class="opacity-75" />
                    </svg>
                </button>
                <button type="button" @click="expanded = !expanded" class="hidden min-h-11 min-w-11 items-center justify-center hover:text-white rounded-lg transition sm:inline-flex" :title="expanded ? 'Reduzir janela' : 'Expandir janela'" :aria-label="expanded ? 'Reduzir janela' : 'Expandir janela'">
                    <svg x-show="!expanded" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                    </svg>
                    <svg x-show="expanded" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="display: none;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9L4 4m0 0h4m-4 0v4m11-4l5 5m0-5h-4m4 0v4M9 15l-5 5m0 0h4m-4 0v-4m11 4l5-5m0 5h-4m4 0v-4" />
                    </svg>
                </button>
                <button type="button" @click="open = false" class="inline-flex min-h-11 min-w-11 items-center justify-center hover:text-white rounded-lg transition" title="Fechar" aria-label="Fechar assistente">
                    ✕
                </button>
            </div>
        </div>

            <div x-show="!consented" x-cloak class="flex-1 overflow-y-auto p-5 text-sm text-slate-700 dark:text-slate-300 bg-slate-50/50 dark:bg-slate-950/40">
                <div class="h-full flex flex-col justify-center gap-4">
                    <div>
                        <h4 class="font-bold text-base text-slate-900 dark:text-white">Antes de usar o assistente</h4>
                        <p class="mt-2 leading-relaxed">
                            Se autorizar, sua mensagem e até quatro mensagens anteriores, nomes das categorias e percentuais da regra orçamentária poderão ser enviados ao Google Gemini. Ao pedir um resumo, também serão enviados totais mensais e valores por categoria. Seu nome e e-mail não são enviados automaticamente.
                        </p>
                        <p class="mt-2 leading-relaxed">
                            O histórico é armazenado nesta aplicação até você limpá-lo no assistente. Revogar a autorização impede novos envios, mas não apaga o histórico guardado. Evite incluir identificadores pessoais ou dados de terceiros.
                        </p>
                        <p class="mt-2 leading-relaxed">
                            Fotos de comprovantes ou listas só serão enviadas após uma autorização específica no momento do anexo. A imagem não será armazenada nesta aplicação.
                        </p>
                    </div>
                    <label for="ai-chat-consent" class="flex items-start gap-2.5">
                        <input id="ai-chat-consent" type="checkbox" x-model="consentChecked"
                               class="mt-0.5 rounded border-slate-300 dark:border-slate-600 text-emerald-600 focus:ring-emerald-500">
                        <span>Li e autorizo o envio desses dados para usar o Assistente IA.</span>
                    </label>
                    <button type="button" @click="grantConsent()" :disabled="!consentChecked || consentLoading"
                            class="w-full min-h-11 rounded-xl bg-emerald-600 enabled:hover:bg-emerald-500 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 disabled:transition-none px-4 py-2.5 text-white text-sm font-semibold">
                        <span x-text="consentLoading ? 'Salvando...' : 'Autorizar e continuar'"></span>
                    </button>
                    <p x-show="consentError" x-text="consentError" role="alert" class="text-xs text-rose-600 dark:text-rose-400"></p>
                </div>
            </div>

            <!-- Corpo das Mensagens -->
            <div x-ref="chatBody" x-show="consented" x-cloak class="flex-1 overflow-y-auto p-4 space-y-3.5 text-xs bg-slate-50/50 dark:bg-slate-950/40">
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
                        <p class="text-[11px] mt-1 text-slate-500 dark:text-slate-400">Você pode pedir lançamentos ou análises. Toda alteração será detalhada para sua confirmação.</p>
                    </div>

                    <div class="grid grid-cols-1 gap-1.5 pt-2 text-left">
                        <button type="button" @click="messageText = 'Gastei R$ 45,00 no almoço hoje'; sendMessage()"
                                class="min-h-11 p-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-emerald-500 text-[11px] text-slate-700 dark:text-slate-300 transition">
                            💡 "Gastei R$ 45,00 no almoço hoje"
                        </button>
                        <button type="button" @click="messageText = 'Como estão meus gastos este mês?'; sendMessage()"
                                class="min-h-11 p-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-emerald-500 text-[11px] text-slate-700 dark:text-slate-300 transition">
                            📊 "Como estão meus gastos este mês?"
                        </button>
                        <button type="button" @click="messageText = 'Crie a subcategoria Cursos em Despesas Variáveis'; sendMessage()"
                                class="min-h-11 p-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-emerald-500 text-[11px] text-slate-700 dark:text-slate-300 transition">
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

                        <div class="break-words whitespace-pre-wrap leading-relaxed" x-text="msg.content"></div>

                        <template x-if="msg.action_type && msg.action_type.startsWith('pending_')">
                            <div class="pt-2 border-t border-amber-100 dark:border-amber-900 flex flex-col gap-2">
                                <span class="w-full text-[11px] text-amber-700 dark:text-amber-300 font-semibold">
                                    Confira os detalhes antes de confirmar.
                                </span>
                                <template x-if="msg.action_type === 'pending_receipt_transactions'">
                                    <div class="space-y-3">
                                        <template x-for="(item, index) in msg.action_payload.args.items" :key="index">
                                            <fieldset class="rounded-xl border border-slate-200 dark:border-slate-700 p-2.5 space-y-2">
                                        <legend class="px-1 text-[11px] font-bold text-slate-600 dark:text-slate-300">
                                            Lançamento <span x-text="index + 1"></span>
                                            <button type="button" @click="msg.action_payload.args.items.splice(index, 1)" class="ml-2 inline-flex min-h-11 items-center px-2 text-rose-600 hover:underline">Remover</button>
                                        </legend>
                                                <label class="block text-[10px] font-medium text-slate-500">Descrição
                                                    <input type="text" x-model="item.description" maxlength="150" class="mt-0.5 min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-2 py-1.5 text-xs">
                                                </label>
                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                    <label class="block text-[10px] font-medium text-slate-500">Valor (R$)
                                                        <input type="number" x-model="item.amount" min="0.01" step="0.01" class="mt-0.5 min-h-11 w-full min-w-0 rounded-lg border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-2 py-1.5 text-xs">
                                                    </label>
                                                    <label class="block text-[10px] font-medium text-slate-500">Data
                                                        <input type="date" x-model="item.date" class="mt-0.5 min-h-11 w-full min-w-0 rounded-lg border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-2 py-1.5 text-xs">
                                                    </label>
                                                </div>
                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                    <label class="block text-[10px] font-medium text-slate-500">Natureza
                                                        <select x-model="item.nature" class="mt-0.5 min-h-11 w-full min-w-0 rounded-lg border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-2 py-1.5 text-xs">
                                                            <option value="">Selecione</option>
                                                            <option value="income">Receita</option>
                                                            <option value="fixed_expense">Despesa fixa</option>
                                                            <option value="variable_expense">Despesa variável</option>
                                                            <option value="investment">Investimento</option>
                                                        </select>
                                                    </label>
                                                    <label class="block text-[10px] font-medium text-slate-500">Categoria
                                                        <input type="text" x-model="item.category_name" list="ai-chat-category-options" maxlength="100" class="mt-0.5 min-h-11 w-full min-w-0 rounded-lg border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-2 py-1.5 text-xs">
                                                    </label>
                                                </div>
                                                <label class="block text-[10px] font-medium text-slate-500">Observações
                                                    <input type="text" x-model="item.notes" maxlength="255" class="mt-0.5 min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-2 py-1.5 text-xs">
                                                </label>
                                                <p x-show="item.merchant" class="text-[10px] text-slate-500">
                                                    Estabelecimento identificado: <span x-text="item.merchant"></span> (não será salvo automaticamente)
                                                </p>
                                            </fieldset>
                                        </template>
                                        <p x-show="!canConfirmReceipt(msg)" class="text-[10px] text-amber-700 dark:text-amber-300">
                                            Preencha descrição, valor, natureza, categoria e data de cada lançamento para habilitar a confirmação.
                                        </p>
                                    </div>
                                </template>
                                <div class="flex flex-wrap items-center gap-2">
                                <button type="button"
                                        @click="resolveAction(msg, 'confirm')"
                                        :disabled="msg.is_processing || (msg.action_type === 'pending_receipt_transactions' && !canConfirmReceipt(msg))"
                                        class="min-h-11 px-3 rounded-lg bg-emerald-600 enabled:hover:bg-emerald-500 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 disabled:transition-none text-white text-[11px] font-bold transition">
                                    <span x-text="msg.processingAction === 'confirm' ? 'Confirmando...' : 'Confirmar'"></span>
                                </button>
                                <button type="button"
                                        @click="resolveAction(msg, 'cancel')"
                                        :disabled="msg.is_processing"
                                        class="min-h-11 px-3 rounded-lg bg-slate-100 dark:bg-slate-800 enabled:hover:bg-slate-200 dark:enabled:hover:bg-slate-700 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 disabled:transition-none text-slate-700 dark:text-slate-200 text-[11px] font-bold transition">
                                    <span x-text="msg.processingAction === 'cancel' ? 'Cancelando...' : 'Cancelar'"></span>
                                </button>
                                </div>
                            </div>
                        </template>

                        <template x-if="msg.action_type === 'action_cancelled'">
                            <div class="pt-1.5 text-[11px] text-slate-400 italic">
                                Nenhuma alteração foi feita.
                            </div>
                        </template>

                        <!-- Card de Ação Executada com Botão Desfazer -->
                        <template x-if="['transaction_created', 'subcategory_created'].includes(msg.action_type) && !msg.is_undone">
                            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                                <span class="text-[11px] text-emerald-600 dark:text-emerald-400 font-semibold flex items-center gap-1">
                                    <span>✓ Lançado no sistema</span>
                                </span>
                                <button type="button"
                                        @click="undoAction(msg.id)"
                                        :disabled="undoingMessageId === msg.id"
                                        class="inline-flex items-center min-h-11 px-2 rounded-lg bg-rose-50 dark:bg-rose-950/60 enabled:hover:bg-rose-100 dark:enabled:hover:bg-rose-900 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 disabled:transition-none text-rose-600 dark:text-rose-300 text-[11px] font-bold transition">
                                    <span x-text="undoingMessageId === msg.id ? 'Desfazendo...' : 'Desfazer'"></span>
                                </button>
                            </div>
                        </template>

                        <!-- Indicativo de Ação Desfeita -->
                        <template x-if="['transaction_created', 'subcategory_created'].includes(msg.action_type) && msg.is_undone">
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
            <datalist id="ai-chat-category-options">
                @foreach (auth()->user()->categories()->where('is_active', true)->orderBy('name')->get() as $category)
                    <option value="{{ $category->name }}">{{ $category->resolvedGroupName() }}</option>
                @endforeach
            </datalist>
        </div>

        <!-- Rodapé com Input -->
        <div x-show="consented" x-cloak class="p-3 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800 shrink-0">
            <p x-show="chatError" x-text="chatError" role="alert" class="mb-2 text-xs text-rose-600 dark:text-rose-400"></p>
            <div x-show="imagePreviewUrl" x-cloak class="mb-2 flex items-start gap-2 rounded-xl border border-slate-200 dark:border-slate-700 p-2">
                <img :src="imagePreviewUrl" alt="Prévia da imagem anexada" class="h-14 w-14 rounded-lg object-cover">
                <div class="min-w-0 flex-1 text-[11px] text-slate-600 dark:text-slate-300">
                    <p class="font-semibold">Imagem pronta para análise</p>
                    <p class="mt-0.5">A imagem será enviada ao Google Gemini e não será guardada no histórico.</p>
                    <label class="mt-1.5 flex items-start gap-1.5">
                        <input type="checkbox" x-model="imageConsent" class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        <span>Autorizo o envio desta imagem para extração dos dados.</span>
                    </label>
                </div>
                <button type="button" @click="removeImage()" aria-label="Remover imagem" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-slate-500 enabled:hover:text-rose-600">✕</button>
            </div>
            <form @submit.prevent="sendMessage()" class="flex items-center gap-2">
                <input type="file"
                       x-ref="imageInput"
                       @change="selectImage($event)"
                       accept="image/jpeg,image/png,image/webp"
                       class="hidden"
                       aria-label="Selecionar foto de comprovante">
                <button type="button"
                        @click="$refs.imageInput.click()"
                        :disabled="loading"
                        aria-label="Anexar foto de comprovante ou lista"
                        title="Anexar foto de comprovante ou lista"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-xl border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 enabled:hover:bg-slate-100 dark:enabled:hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-50">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l7.07-7.07a4 4 0 00-5.656-5.657L5.757 10.757a6 6 0 108.485 8.486L20 13.485" />
                    </svg>
                </button>
                <input type="text"
                       x-model="messageText"
                       :disabled="loading"
                       aria-label="Mensagem para o Assistente IA"
                       placeholder="Pergunte ou diga o que você gastou..."
                       class="min-w-0 min-h-11 flex-1 rounded-xl border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80 text-slate-900 dark:text-white text-xs py-2.5 px-3.5 focus:border-emerald-500 focus:ring-emerald-500 transition">
                <button type="submit"
                        :disabled="loading || (!messageText.trim() && !imageFile) || (imageFile && !imageConsent)"
                        :aria-label="loading ? 'Enviando mensagem' : 'Enviar mensagem'"
                        :title="loading ? 'Enviando mensagem...' : 'Enviar mensagem'"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-xl bg-emerald-600 enabled:hover:bg-emerald-500 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 disabled:transition-none text-white transition shrink-0"
                        title="Enviar mensagem">
                    <svg x-show="!loading" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                    </svg>
                    <svg x-show="loading" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke-width="3" class="opacity-25" />
                        <path d="M21 12a9 9 0 00-9-9" stroke-width="3" class="opacity-75" />
                    </svg>
                </button>
            </form>
        </div>
    </div>
</div>
