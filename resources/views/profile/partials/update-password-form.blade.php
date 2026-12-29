<section id="update-password">
    <header>
        <h2 class="text-lg font-semibold text-slate-900 dark:text-slate-100">
            Alterar senha
        </h2>

        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
            Use uma senha forte e exclusiva para proteger sua conta.
        </p>
    </header>

    <form method="post" action="{{ route('password.update') }}" class="mt-6 space-y-5">
        @csrf
        @method('put')

        <div>
            <x-input-label for="update_password_current_password" value="Senha atual" />
            <x-text-input id="update_password_current_password" name="current_password" type="password" class="mt-1.5 block w-full" autocomplete="current-password" />
            <x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="update_password_password" value="Nova senha" />
            <x-text-input id="update_password_password" name="password" type="password" minlength="8" class="mt-1.5 block w-full" autocomplete="new-password" />
            <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">Use pelo menos 8 caracteres.</p>
            <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="update_password_password_confirmation" value="Confirme a nova senha" />
            <x-text-input id="update_password_password_confirmation" name="password_confirmation" type="password" class="mt-1.5 block w-full" autocomplete="new-password" />
            <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center gap-4 pt-1">
            <x-primary-button data-loading-text="Salvando...">Salvar senha</x-primary-button>

            @if (session('status') === 'password-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-emerald-600 dark:text-emerald-400 font-medium"
                >Senha atualizada.</p>
            @endif
        </div>
    </form>
</section>
