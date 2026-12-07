{{--
    Albums at "/" (Scrapbook 2 theme). On the first page, without a search, the
    newest top-level album the visitor can list (not a system album) opens the
    scrapbook as a spread (setting "Show the newest album first"): its title,
    description and a few taped prints. Queried on its own, because the list
    below is sorted by the admin's order and paginated. Only an
    album the visitor may open gets it, so nothing of a password album shows.
    Then "All albums" with a highlighter and the count. The list itself is core's
    albums.partials.list.
--}}
@php
    $latest = \App\Support\Theme::enabled('latest_album') && $search === '' && ! ($tag ?? null) && $albums->onFirstPage()
        ? \App\Models\Album::query()->listableFor(auth()->user())->whereNull('parent_id')->whereNull('system_album')
            ->where('albums.kind', \App\Enums\AlbumKind::Album->value)->withPhotoCount()->latest()->first()
        : null;
    $latest = $latest && \App\Support\AlbumAccess::canView(auth()->user(), $latest) ? $latest : null;
    $prints = $latest ? \App\Support\PhotoGridItems::from($latest->photos()->with('media')->limit(3)->get()) : collect();
    $hasAlbums = $search !== '' || $albums->isNotEmpty() || ($collections ?? collect())->isNotEmpty();
    $totals = __('theme-scrapbook-2::site.totals', [
        'albums' => trans_choice('theme-scrapbook-2::site.albums', $albums->total(), ['count' => \Illuminate\Support\Number::format($albums->total())]),
        'photos' => trans_choice('theme-scrapbook-2::site.photos', $photoTotal ?? 0, ['count' => \Illuminate\Support\Number::format($photoTotal ?? 0)]),
    ]);
    // The tag chips sit under "All albums" here, so the list below leaves them out.
    $hideFilter = (bool) $latest;
    $addedBy = $latest ? collect($latest->uploaderNames(auth()->user()))->join(', ', __('theme-scrapbook-2::site.and')) : '';
@endphp

<x-app-layout :meta="filled($search ?? null) ? \App\Support\PageMeta::hidden() : null">
    <x-slot:title>{{ __('Albums') }}</x-slot:title>

    @if ($latest)
        <h1 class="sr-only">{{ __('Albums') }}</h1>

        <section class="og-container sb-spread-wrap" aria-labelledby="latest-album">
            <div class="sb-spread">
                <div class="sb-spread-text">
                    <span class="sb-label">{{ $latest->created_at?->gt(now()->subWeek()) ? __('theme-scrapbook-2::site.added_this_week') : __('theme-scrapbook-2::site.newest_album') }}</span>
                    <h2 id="latest-album" class="sb-spread-title">{{ $latest->title }}</h2>
                    @if (filled($latest->description))
                        <p class="sb-spread-note">{{ $latest->description }}</p>
                    @endif
                    <p class="sb-spread-meta">
                        {{ trans_choice('{0} No photos|{1} :count photo|[2,*] :count photos', $latest->photos_count ?? 0) }}@if ($addedBy !== ''){{ __('theme-scrapbook-2::site.added_by', ['names' => $addedBy]) }}@endif
                    </p>
                    <div class="sb-spread-actions">
                        <a href="{{ route('albums.show', $latest) }}" class="og-btn-primary sb-spread-open">{{ __('theme-scrapbook-2::site.open_album') }}</a>
                        @if (\App\Support\SiteSettings::slideshowEnabled() && ($latest->photos_count ?? 0) > 1)
                            <a href="{{ route('albums.show', $latest) }}#slideshow" class="og-link sb-spread-slideshow">{{ __('theme-scrapbook-2::site.start_slideshow') }}</a>
                        @endif
                    </div>
                </div>

                @if ($prints->isNotEmpty())
                    <div class="sb-spread-prints" aria-hidden="true">
                        @foreach ($prints as $print)
                            <span class="sb-print sb-spread-print">
                                <span class="sb-tape"></span>
                                <img src="{{ $print['thumb'] }}" @if ($print['srcset']) srcset="{{ $print['srcset'] }}" sizes="20rem" @endif alt="" style="aspect-ratio: {{ $print['ratio'] }}" decoding="async">
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        <div class="og-container sb-section-head">
            <div>
                <h2 class="sb-hl">{{ __('theme-scrapbook-2::site.all_albums') }}</h2>
                <p>{{ $totals }}</p>
                @if (($tags ?? collect())->isNotEmpty())
                    <div class="mt-4"><x-block name="album-filter" :tags="$tags" :tag="$tag" /></div>
                @endif
            </div>
            <x-block name="album-search" :query="$search" />
        </div>
    @else
        <x-slot name="header">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <h1 class="text-heading font-semibold">{{ __('Albums') }}</h1>
                @if ($hasAlbums)
                    <x-block name="album-search" :query="$search" />
                @endif
            </div>
        </x-slot>
    @endif

    @include('albums.partials.list', ['loadMore' => true])
</x-app-layout>
