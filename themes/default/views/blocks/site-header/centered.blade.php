{{-- Block: site-header, layout "Centered": logo centred above a row of links. --}}
@php
    $links = \App\Support\Navigation::links();
@endphp

<x-header-frame class="border-b border-line">
    {{-- Phones: the tools get a row of their own above the logo. Wider: logo in the middle, tools beside it; the grid never lets them overlap. --}}
    <div class="og-container flex flex-col items-center pt-3 md:grid md:grid-cols-[1fr_auto_1fr] md:gap-x-6 md:pb-2 md:pt-6">
        <a href="{{ route('home') }}" class="max-w-[90%] rounded-og md:col-start-2 md:row-start-1 md:max-w-full">
            <x-application-logo class="scale-110" />
        </a>

        <div class="order-first flex items-center gap-1 self-end md:order-none md:col-start-3 md:row-start-1 md:self-center md:justify-self-end">
            @include('blocks.partials.header-tools')
            <div class="hidden md:flex md:items-center">
                @include('blocks.partials.account')
            </div>
            <div class="md:hidden">
                @include('blocks.partials.menu-button')
            </div>
        </div>

        <nav class="mt-4 hidden flex-wrap justify-center gap-1 md:col-span-3 md:flex" aria-label="{{ __('Main') }}">
            @foreach ($links as $link)
                <a href="{{ $link['href'] }}" @class([
                    'border-b-2 px-3 pb-3 pt-1 text-caption font-medium',
                    'border-ink text-ink' => $link['active'],
                    'border-transparent text-muted hover:text-ink' => ! $link['active'],
                ]) @if ($link['active']) aria-current="page" @endif>{{ $link['label'] }}</a>
            @endforeach
        </nav>
    </div>

    <div class="mt-4 md:hidden">
        @include('blocks.partials.menu-panel')
    </div>
</x-header-frame>
