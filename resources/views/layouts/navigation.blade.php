<nav x-data="{ open: false }" style="padding-top: env(safe-area-inset-top)" class="bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 shadow-xs transition-colors duration-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex items-center min-w-0">
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 font-bold text-slate-900 dark:text-white text-base sm:text-lg tracking-tight">
                        <img src="{{ asset('images/logo.png') }}" alt="Logo QuantoCustaMinhaVida" class="h-8 w-auto object-contain block dark:hidden">
                        <img src="{{ asset('images/logo2.png') }}" alt="Logo QuantoCustaMinhaVida" class="h-8 w-auto object-contain hidden dark:block">
                        <span class="sm:hidden">Quanto Custa</span>
                        <span class="hidden sm:inline">QuantoCustaMinhaVida</span>
                    </a>
                </div>

                <div class="hidden xl:flex xl:space-x-6 xl:-my-px xl:ms-8 h-16">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard') || request()->routeIs('dashboard.monthly')">
                        Controle Mensal
                    </x-nav-link>

                    <x-nav-link :href="route('investments.annual')" :active="request()->routeIs('investments.annual')">
                        Investimentos
                    </x-nav-link>

                    <x-nav-link :href="route('annual.summary')" :active="request()->routeIs('annual.summary')">
                        Resumo Anual
                    </x-nav-link>

                    <x-nav-link :href="route('recurring-templates.index')" :active="request()->routeIs('recurring-templates.*')">
                        Molde Mensal
                    </x-nav-link>

                    <x-nav-link :href="route('categories.index')" :active="request()->routeIs('categories.*')">
                        Categorias
                    </x-nav-link>

                    @if(Auth::user()->isAdmin())
                        <x-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.*')">
                            Admin
                        </x-nav-link>
                    @endif
                </div>
            </div>

            <div class="hidden xl:flex xl:items-center xl:ms-4 gap-2.5 shrink-0">
                <!-- Toggle Dark Mode -->
                <button type="button"
                        @click="toggleTheme()"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 transition"
                        title="Alternar Modo Claro / Escuro">
                    <svg x-show="!darkMode" class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/>
                    </svg>
                    <svg x-show="darkMode" x-cloak class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                    <span x-text="darkMode ? 'Claro' : 'Escuro'"></span>
                </button>

                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-slate-200 dark:border-slate-700 text-sm leading-4 font-medium rounded-xl text-slate-700 dark:text-slate-200 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 focus:outline-none transition ease-in-out duration-150">
                            <div class="flex items-center gap-1.5">
                                <span class="max-w-[140px] truncate">{{ Auth::user()->name }}</span>
                                @if(Auth::user()->isAdmin())
                                    <span class="px-1.5 py-0.5 text-[10px] font-bold uppercase rounded-md bg-emerald-100 dark:bg-emerald-900/70 text-emerald-700 dark:text-emerald-300">
                                        Admin
                                    </span>
                                @endif
                            </div>
                            <div class="ms-1.5">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('guide.index')">
                            Como começar
                        </x-dropdown-link>

                        <x-dropdown-link :href="route('profile.edit')">
                            Meu Perfil
                        </x-dropdown-link>

                        @if(Auth::user()->isAdmin())
                            <x-dropdown-link :href="route('admin.users.index')">
                                Gestão de Usuários
                            </x-dropdown-link>
                        @endif

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" data-loading-text="Saindo..."
                                    class="flex min-h-11 w-full items-center px-4 py-2 text-start text-sm leading-5 text-slate-700 dark:text-slate-200 enabled:hover:bg-slate-100 dark:enabled:hover:bg-slate-700 focus:outline-none focus:bg-slate-100 dark:focus:bg-slate-700 transition duration-150 ease-in-out">
                                Sair
                            </button>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <div class="-me-2 flex items-center gap-2 xl:hidden">
                <button type="button"
                        @click="toggleTheme()"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300"
                        aria-label="Alternar tema">
                    <svg x-show="!darkMode" class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/>
                    </svg>
                    <svg x-show="darkMode" x-cloak class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                </button>

                <button type="button"
                        @click="open = ! open"
                        :aria-label="open ? 'Fechar menu de navegação' : 'Abrir menu de navegação'"
                        :aria-expanded="open.toString()"
                        aria-controls="mobile-navigation"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-slate-500 dark:text-slate-400 hover:text-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 focus:outline-none">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <div id="mobile-navigation" :class="{'block': open, 'hidden': ! open}" class="hidden xl:hidden border-t border-slate-200 dark:border-slate-800">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard') || request()->routeIs('dashboard.monthly')">
                Controle Mensal
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('investments.annual')" :active="request()->routeIs('investments.annual')">
                Investimentos
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('annual.summary')" :active="request()->routeIs('annual.summary')">
                Resumo Anual
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('recurring-templates.index')" :active="request()->routeIs('recurring-templates.*')">
                Molde Mensal
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('categories.index')" :active="request()->routeIs('categories.*')">
                Categorias
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('guide.index')" :active="request()->routeIs('guide.*')">
                Como começar
            </x-responsive-nav-link>
            @if(Auth::user()->isAdmin())
                <x-responsive-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.*')">
                    Admin
                </x-responsive-nav-link>
            @endif
        </div>

        <div class="pt-4 pb-2 border-t border-slate-200 dark:border-slate-800">
            <div class="px-4">
                <div class="font-medium text-sm text-slate-800 dark:text-slate-100 break-words">{{ Auth::user()->name }}</div>
                <div class="font-normal text-xs text-slate-500 dark:text-slate-400 mt-0.5 break-all">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                @unless(request()->routeIs('profile.*'))
                    <x-responsive-nav-link :href="route('profile.edit')">
                        Meu Perfil
                    </x-responsive-nav-link>
                @endunless
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" data-loading-text="Saindo..."
                            class="flex min-h-11 w-full items-center ps-3 pe-4 py-2 border-l-4 border-transparent text-start text-base font-medium text-slate-600 dark:text-slate-300 enabled:hover:text-slate-900 dark:enabled:hover:text-white enabled:hover:bg-slate-50 dark:enabled:hover:bg-slate-800 enabled:hover:border-slate-300 focus:outline-none transition duration-150 ease-in-out">
                        Sair
                    </button>
                </form>
            </div>
        </div>
    </div>
</nav>
