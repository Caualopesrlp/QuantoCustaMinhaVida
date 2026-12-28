<x-app-layout>
    <div class="py-6 sm:py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if (session('status'))
                <div class="rounded-xl bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 px-4 py-3 text-sm font-medium text-emerald-800 dark:text-emerald-300">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-xl bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 px-4 py-3 text-sm text-rose-800 dark:text-rose-300">
                    <ul class="list-disc ms-5 space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Cabeçalho do Painel Admin -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-emerald-50 dark:bg-emerald-950/70 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-xs font-semibold mb-2">
                        Acesso Restrito — Administrador
                    </div>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white">Painel Admin &amp; Gestão de Usuários</h1>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                        Crie contas e redefina senhas sem depender de envio de e-mail.
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-2 w-full sm:w-auto sm:flex sm:items-center sm:gap-3 sm:text-right">
                    <div class="px-3 sm:px-4 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700">
                        <div class="text-xs text-slate-500 dark:text-slate-400">Total de Usuários</div>
                        <div class="text-lg font-extrabold text-slate-900 dark:text-white">{{ $users->count() }}</div>
                    </div>
                    <div class="px-3 sm:px-4 py-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800">
                        <div class="text-xs text-emerald-600 dark:text-emerald-300">Administradores</div>
                        <div class="text-lg font-extrabold text-emerald-700 dark:text-emerald-300">{{ $users->filter(fn($u) => $u->isAdmin())->count() }}</div>
                    </div>
                </div>
            </div>

            <!-- Formulário de Cadastro de Novo Usuário -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs p-5 sm:p-6">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white uppercase tracking-wider mb-4">Cadastrar Novo Usuário</h2>
                <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">
                    A senha temporária será aleatória e única, a menos que <code>ADMIN_DEFAULT_USER_PASSWORD</code> esteja configurada. Passe-a ao usuário por um canal privado; ele verá um aviso para trocá-la no perfil.
                </p>
                @if (config('auth.admin_default_user_password'))
                    <p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
                        A senha configurada é compartilhada entre contas. Qualquer pessoa que a conheça e saiba o e-mail de outro usuário pode tentar acessar a conta dele.
                    </p>
                @endif

                <form method="POST" action="{{ route('admin.users.store') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3.5 items-end">
                    @csrf
                    <div class="sm:col-span-3">
                        <label for="admin-user-name" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Nome Completo</label>
                        <input id="admin-user-name" type="text" name="name" value="{{ old('name') }}" required placeholder="Ex: Maria Souza"
                               class="w-full rounded-xl border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:border-emerald-500 focus:ring-emerald-500">
                    </div>

                    <div class="sm:col-span-3">
                        <label for="admin-user-email" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">E-mail</label>
                        <input id="admin-user-email" type="email" name="email" value="{{ old('email') }}" required placeholder="usuario@exemplo.com"
                               class="w-full rounded-xl border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:border-emerald-500 focus:ring-emerald-500">
                    </div>

                    <div class="sm:col-span-2">
                        <label for="admin-user-role" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Perfil (Role)</label>
                        <select id="admin-user-role" name="role" class="w-full rounded-xl border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-sm focus:border-emerald-500 focus:ring-emerald-500">
                            <option value="user" @selected(old('role') === 'user')>Usuário Padrão</option>
                            <option value="admin" @selected(old('role') === 'admin')>Administrador</option>
                        </select>
                    </div>

                    <div class="sm:col-span-4">
                        <button type="submit" class="w-full min-h-11 py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold shadow-xs transition">
                            Criar conta e gerar senha
                        </button>
                    </div>
                </form>
            </div>

            <!-- Lista de Usuários Cadastrados -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs overflow-hidden">
                <div class="px-5 py-4 bg-slate-900 dark:bg-slate-800/90 text-white flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1">
                    <span class="font-bold text-sm uppercase tracking-wider">Usuários Cadastrados ({{ $users->count() }})</span>
                    <span class="text-xs text-slate-300">A senha temporária aparece uma vez após criar ou redefinir.</span>
                </div>

                <div class="xl:hidden divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($users as $u)
                        <article class="p-4 space-y-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h3 class="font-semibold text-slate-900 dark:text-slate-100 break-words">
                                        {{ $u->name }}
                                        @if ($u->id === auth()->id())
                                            <span class="ms-1.5 inline-flex text-[10px] px-1.5 py-0.5 rounded bg-emerald-100 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 font-semibold">Você</span>
                                        @endif
                                    </h3>
                                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">ID #{{ $u->id }}</p>
                                </div>
                                @if ($u->isAdmin())
                                    <span class="shrink-0 inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                        Admin
                                    </span>
                                @else
                                    <span class="shrink-0 inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                        Usuário
                                    </span>
                                @endif
                            </div>

                            <dl class="space-y-2 text-sm">
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-slate-400">E-mail</dt>
                                    <dd class="break-all text-slate-700 dark:text-slate-300">{{ $u->email }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-slate-400">Criado em</dt>
                                    <dd class="text-slate-700 dark:text-slate-300">{{ $u->created_at?->format('d/m/Y H:i') }}</dd>
                                </div>
                            </dl>

                            <form method="POST" action="{{ route('admin.users.reset-password', $u->id) }}"
                                  onsubmit="return confirm('Gerar uma nova senha temporária para {{ addslashes($u->email) }}?')">
                                @csrf
                                <button type="submit"
                                        class="inline-flex items-center justify-center min-h-11 w-full gap-1.5 px-3 rounded-lg bg-amber-50 dark:bg-amber-950/60 hover:bg-amber-100 dark:hover:bg-amber-900/60 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800 text-xs font-semibold transition">
                                    Redefinir senha
                                </button>
                            </form>
                        </article>
                    @endforeach
                </div>

                <div class="hidden xl:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-sm">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-xs font-semibold uppercase text-slate-600 dark:text-slate-400">
                            <tr>
                                <th class="px-5 py-3.5 text-left">ID</th>
                                <th class="px-5 py-3.5 text-left">Nome</th>
                                <th class="px-5 py-3.5 text-left">E-mail</th>
                                <th class="px-5 py-3.5 text-center">Perfil</th>
                                <th class="px-5 py-3.5 text-center">Criado em</th>
                                <th class="px-5 py-3.5 text-right">Ações de Segurança</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($users as $u)
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">
                                    <td class="px-5 py-3.5 font-mono text-xs text-slate-500 dark:text-slate-400 whitespace-nowrap">#{{ $u->id }}</td>
                                    <td class="px-5 py-3.5 font-semibold text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                        {{ $u->name }}
                                        @if ($u->id === auth()->id())
                                            <span class="ms-1.5 text-[10px] px-1.5 py-0.5 rounded bg-emerald-100 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 font-semibold">Você</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5 text-slate-600 dark:text-slate-300 whitespace-nowrap">{{ $u->email }}</td>
                                    <td class="px-5 py-3.5 text-center whitespace-nowrap">
                                        @if ($u->isAdmin())
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                                Admin
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                                Usuário
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5 text-center text-xs text-slate-500 dark:text-slate-400 whitespace-nowrap">
                                        {{ $u->created_at?->format('d/m/Y H:i') }}
                                    </td>
                                    <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                        <form method="POST" action="{{ route('admin.users.reset-password', $u->id) }}"
                                              onsubmit="return confirm('Gerar uma nova senha temporária para {{ addslashes($u->email) }}?')"
                                              class="inline-block">
                                            @csrf
                                            <button type="submit"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-50 dark:bg-amber-950/60 hover:bg-amber-100 dark:hover:bg-amber-900/60 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800 text-xs font-semibold transition">
                                                Redefinir senha
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
