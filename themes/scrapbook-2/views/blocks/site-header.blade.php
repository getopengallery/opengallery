{{--
    Block: site-header (Scrapbook 2 theme). The logo on a slightly tilted
    sticker and plain links, the current one marked with a highlighter stripe.
    Uses the shared account and menu partials from core.
--}}
@php($links = \App\Support\Navigation::links())

<x-header-frame class="sb-header">
    <div class="og-container sb-header-bar">
        <a href="{{ route('home') }}" class="sb-logo-sticker">
            <x-application-logo />
        </a>

        <nav class="sb-nav hidden md:flex" aria-label="{{ __('Main') }}">
            @foreach ($links as $link)
                <a href="{{ $link['href'] }}" class="sb-nav-link" @if ($link['active']) aria-current="page" @endif>{{ $link['label'] }}</a>
            @endforeach

            @include('blocks.partials.header-tools')

            @include('blocks.partials.account')
        </nav>

        <div class="flex items-center gap-1 md:hidden">
            @include('blocks.partials.header-tools')
            @include('blocks.partials.menu-button')
        </div>
    </div>

    <div class="md:hidden">
        @include('blocks.partials.menu-panel')
    </div>
</x-header-frame>
