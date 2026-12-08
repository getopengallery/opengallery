{{--
    Block: site-header (Salon theme). The name in spaced capitals and quiet links.
    Over the featured photograph on the home page the header is transparent with
    white text (see salon.css). Uses the shared account and menu partials from core.
--}}
@php($links = \App\Support\Navigation::links())

<x-header-frame class="sl-header">
    <div class="sl-header-bar">
        <a href="{{ route('home') }}" class="sl-brand">
            <x-application-logo />
        </a>

        <nav class="sl-nav hidden md:flex" aria-label="{{ __('Main') }}">
            @foreach ($links as $link)
                <a href="{{ $link['href'] }}" class="sl-nav-link" @if ($link['active']) aria-current="page" @endif>{{ $link['label'] }}</a>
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
