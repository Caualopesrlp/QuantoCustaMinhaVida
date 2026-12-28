<section class="space-y-6">
    <header>
        <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">
            Excluir conta
        </h2>

        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
            Ao excluir sua conta, os dados associados serão removidos permanentemente. Antes, salve as informações que deseja manter.
        </p>
    </header>

    <x-danger-button
        x-data=""
        x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
    >Excluir conta</x-danger-button>

    <x-modal name="confirm-user-deletion" :show="$errors->userDeletion->isNotEmpty()" focusable>
        <form method="post" action="{{ route('profile.destroy') }}" class="p-6">
            @csrf
            @method('delete')

            <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">
                Tem certeza de que deseja excluir sua conta?
            </h2>

            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
                Esta ação é permanente. Informe sua senha para confirmar a exclusão da conta.
            </p>

            <div class="mt-6">
                <x-input-label for="password" value="Senha" class="sr-only" />

                <x-text-input
                    id="password"
                    name="password"
                    type="password"
                    class="mt-1 block w-full sm:w-3/4"
                    placeholder="Digite sua senha"
                />

                <x-input-error :messages="$errors->userDeletion->get('password')" class="mt-2" />
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <x-secondary-button x-on:click="$dispatch('close')">
                    Cancelar
                </x-secondary-button>

                <x-danger-button data-loading-text="Excluindo conta...">
                    Excluir conta
                </x-danger-button>
            </div>
        </form>
    </x-modal>
</section>
