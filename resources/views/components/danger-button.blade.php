<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center min-h-11 px-4 py-2 bg-red-600 border border-transparent rounded-xl font-semibold text-xs text-white uppercase tracking-widest enabled:hover:bg-red-500 enabled:active:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:pointer-events-none disabled:opacity-50 disabled:saturate-50 disabled:shadow-none disabled:transition-none transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
