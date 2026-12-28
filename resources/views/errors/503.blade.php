{{--
    "Maintenance" page. Self-contained on purpose: it can render while the database is
    down, so it uses no settings, theme lookup, route() or DB-backed component.
    Themes can replace it with views/errors/503.blade.php.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('Back soon') }} – {{ config('app.name', 'OpenGallery') }}</title>
        {{-- Light or dark as chosen on the site (the same key as resources/views/partials/theme-head), with core's colours. --}}
        <script>
            (() => {
                const mode = localStorage.getItem('filament:theme:mode') ?? 'system';
                const dark = mode === 'dark' || (mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
            })();
        </script>
        @vite(['resources/css/app.css'])
    </head>
    <body class="min-h-screen bg-canvas font-sans text-body text-ink">
        <main class="flex min-h-screen flex-col items-center justify-center px-6 text-center">
            <h1 class="text-heading og-display text-balance">{{ __('We will be back soon') }}</h1>
            <p class="mt-2 max-w-md text-muted">{{ __('The gallery is being updated. Please check back in a little while.') }}</p>
            <a href="{{ url('/') }}" class="og-btn-secondary mt-8">{{ __('Go to the gallery') }}</a>
        </main>
    </body>
</html>
