<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      x-data="{
          darkMode: localStorage.getItem('qcmv_theme') === 'dark' || (!('qcmv_theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches),
          toggleTheme() {
              this.darkMode = !this.darkMode;
              localStorage.setItem('qcmv_theme', this.darkMode ? 'dark' : 'light');
              document.documentElement.classList.toggle('dark', this.darkMode);
          }
      }"
      x-init="document.documentElement.classList.toggle('dark', darkMode)"
      :class="{ 'dark': darkMode }">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'QuantoCustaMinhaVida') }}</title>

        <link rel="icon" type="image/png" href="{{ asset('images/logo2.png') }}">

        <!-- Script imediato anti-FOUC para Dark Mode -->
        <script>
            (function () {
                const saved = localStorage.getItem('qcmv_theme') || localStorage.getItem('finanflow_theme');
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (saved === 'dark' || (!saved && prefersDark)) {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
            })();
        </script>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 transition-colors duration-200">
        <div class="min-h-screen flex flex-col bg-slate-50 dark:bg-slate-950">
            @include('layouts.navigation')

            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800">
                    <div class="max-w-7xl mx-auto py-4 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <!-- Page Content -->
            <main class="flex-1">
                @if (auth()->user()?->password_change_recommended)
                    <div class="mx-auto mt-4 max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100 sm:flex-row sm:items-center sm:justify-between">
                            <p>Você está usando uma senha temporária. Recomendamos que escolha uma senha pessoal para proteger sua conta.</p>
                            <a href="{{ route('profile.edit') }}#update-password" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg bg-amber-700 px-3.5 py-2 font-semibold text-white transition-colors hover:bg-amber-800 focus:outline-none focus:ring-2 focus:ring-amber-600 focus:ring-offset-2 dark:focus:ring-offset-amber-950">
                                Trocar senha no perfil
                            </a>
                        </div>
                    </div>
                @endif
                {{ $slot }}
            </main>

            <!-- Widget Global do Assistente IA -->
            <x-ai-chat-widget />
        </div>
    </body>
</html>
