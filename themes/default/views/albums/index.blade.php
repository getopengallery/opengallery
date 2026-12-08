{{--
    Album list at "/" (Default theme). Default's, with a line under the
    heading that counts every listed album and its photos, and the tag
    chips the theme settings ask for.
--}}
@php
    $showLanding = $search === '' && $albums->onFirstPage() && match (\App\Support\Theme::option('landing_on_home', 'never')) {
        'everyone' => true,
        'guests' => auth()->guest(),
        default => false,
    };
    $totals = $search === '' && $albums->isNotEmpty()
        ? __('theme-default::site.totals', [
            'albums' => trans_choice('theme-default::site.albums', $albums->total(), ['count' => \Illuminate\Support\Number::format($albums->total())]),
            'photos' => trans_choice('theme-default::site.photos', $photoTotal ?? 0, ['count' => \Illuminate\Support\Number::format($photoTotal ?? 0)]),
        ])
        : null;
    // Tag chips (theme setting "Tag filter"): every tag of the listed albums, only the chosen ones in their order, or none.
    $tagFilter = \App\Support\Theme::option('tag_filter', 'all');
    if ($tagFilter === 'chosen' && isset($tags)) {
        $tags = collect((array) \App\Support\Theme::option('tag_filter_tags', []))
            ->map(fn (mixed $id) => $tags->firstWhere('id', (int) $id))
            ->filter()
            ->values();
    }
@endphp

<x-app-layout :meta="filled($search ?? null) ? \App\Support\PageMeta::hidden() : null">
    <x-slot:title>{{ __('Albums') }}</x-slot:title>

    @unless ($showLanding)
        <x-slot name="header">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-heading font-semibold">{{ __('Albums') }}</h1>
                    @if ($totals)
                        <p class="mt-2 text-muted">{{ $totals }}</p>
                    @endif
                </div>
                @if ($search !== '' || $albums->isNotEmpty())
                    <x-block name="album-search" :query="$search" />
                @endif
            </div>
        </x-slot>
    @endunless

    @if ($showLanding)
        <x-block name="landing" :on-home="true" />

        <div id="albums" class="scroll-mt-16">
            <x-block name="page-header">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h2 class="text-heading font-semibold">{{ __('Albums') }}</h2>
                        @if ($totals)
                            <p class="mt-2 text-muted">{{ $totals }}</p>
                        @endif
                    </div>
                    @if ($albums->isNotEmpty())
                        <x-block name="album-search" query="" />
                    @endif
                </div>
            </x-block>
        </div>
    @endif

    @include('albums.partials.list', ['hideFilter' => $tagFilter === 'off'])
</x-app-layout>
