{{--
    UI inventory (development only): the real components, section by section, for the theme
    chosen with ?theme= (core | a theme slug). Everything inside the sections is a real core
    or theme view; only the labels, the bar on top and the grid around them belong to this page.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex">
        <title>UI inventory – {{ request('theme', 'stored theme') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @include('partials.theme-head')
        @include('ui-inventory::partials.chrome')
    </head>
    <body class="bg-canvas font-sans text-body text-ink">
        @include('ui-inventory::partials.bar')

        <main class="og-container inv-main">
            @foreach ($sections as $key => $heading)
                <section id="{{ $key }}" class="inv-section" data-inv-section="{{ $key }}">
                    <h2 class="inv-heading">{{ $heading }}</h2>
                    @include('ui-inventory::sections.'.$key)
                </section>
            @endforeach

            <section id="frames" class="inv-section">
                <h2 class="inv-heading">Frames (overlays and full pages, one per page)</h2>
                <ul class="inv-links">
                    @foreach ($frames as $frame)
                        <li><a class="og-link" href="{{ route('ui-inventory.frame', ['frame' => $frame, ...request()->query()]) }}">{{ $frame }}</a></li>
                    @endforeach
                </ul>
            </section>
        </main>
    </body>
</html>
