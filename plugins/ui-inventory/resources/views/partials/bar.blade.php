{{-- Theme, language and light/dark for this page. Light/dark uses the real setting the site and admin share. --}}
<nav class="inv-bar" aria-label="Inventory">
    <span><strong>UI inventory</strong></span>
    <span>
        <strong>Theme</strong>
        @foreach (['core', ...app(\App\Extensions\ThemeManager::class)->all()->keys()] as $slug)
            <a href="{{ request()->fullUrlWithQuery(['theme' => $slug]) }}" @if (request('theme') === $slug) aria-current="true" @endif>{{ $slug }}</a>
        @endforeach
    </span>
    <span>
        <strong>Language</strong>
        @foreach (\App\Support\Locales::available() as $code => $name)
            <a href="{{ request()->fullUrlWithQuery(['locale' => $code]) }}" @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $code }}</a>
        @endforeach
    </span>
    <span>
        <strong>Mode</strong>
        @foreach (['light', 'dark', 'system'] as $mode)
            <a href="#" onclick="localStorage.setItem('filament:theme:mode', '{{ $mode }}'); location.reload(); return false;">{{ $mode }}</a>
        @endforeach
    </span>
    <span>
        <strong>Go to</strong>
        @foreach ($sections as $key => $heading)
            <a href="#{{ $key }}">{{ $key }}</a>
        @endforeach
        <a href="#frames">frames</a>
    </span>
</nav>
