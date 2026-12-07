{{--
    Albums at "/" (Salon theme). On the first page, without a search, a full-bleed
    featured photograph (the "Featured photograph" setting, else the first album's
    cover) sits under the header, followed by an optional introduction. The list
    itself is core's albums.partials.list.
--}}
@php
    $featuredUrl = \App\Support\Theme::image('featured_photo');
    $coverMedia = $albums->first()?->coverPhoto?->getFirstMedia(\App\Models\Photo::COLLECTION);
    $featuredUrl ??= $coverMedia ? route('media.show', [$coverMedia, 'preview']) : null;
    $hasHero = $featuredUrl && $search === '' && $albums->onFirstPage();
    $caption = \App\Support\Theme::option('featured_caption');
    $intro = \App\Support\Theme::option('intro');
@endphp

<x-app-layout :meta="filled($search ?? null) ? \App\Support\PageMeta::hidden() : null">
    <x-slot:title>{{ __('Albums') }}</x-slot:title>

    @if ($hasHero)
        <section class="sl-hero" aria-label="{{ __('theme-salon::site.featured') }}">
            <img src="{{ $featuredUrl }}" alt="" class="sl-hero-img" fetchpriority="high" decoding="async">
            @if (filled($caption))
                <p class="sl-hero-caption">{{ $caption }}</p>
            @endif
        </section>

        @if (filled($intro))
            <section class="og-container sl-intro" aria-label="{{ __('theme-salon::site.introduction') }}">
                <p>{{ $intro }}</p>
            </section>
        @endif

        <div class="og-container sl-index-bar">
            <h1 class="sl-index-title">{{ __('Albums') }}</h1>
            <span>{{ trans_choice('{0} No albums|{1} :count album|[2,*] :count albums', $albums->total()) }}</span>
            <span class="flex-1"></span>
            <x-block name="album-search" :query="$search" />
        </div>
    @else
        <x-slot name="header">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <h1 class="text-heading font-semibold">{{ __('Albums') }}</h1>
                @if ($search !== '' || $albums->isNotEmpty() || ($collections ?? collect())->isNotEmpty())
                    <x-block name="album-search" :query="$search" />
                @endif
            </div>
        </x-slot>
    @endif

    @include('albums.partials.list')
</x-app-layout>
