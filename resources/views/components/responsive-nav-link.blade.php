@props(['active'])

@php
$classes = ($active ?? false)
            ? 'flex min-h-11 w-full items-center ps-3 pe-4 py-2 border-l-4 border-emerald-500 text-start text-base font-medium text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 focus:outline-none transition duration-150 ease-in-out'
            : 'flex min-h-11 w-full items-center ps-3 pe-4 py-2 border-l-4 border-transparent text-start text-base font-medium text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-slate-800 hover:border-slate-300 transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
