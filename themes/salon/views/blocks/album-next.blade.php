{{-- Block: album-next (Salon theme). "Next series": the next album's title large beside its cover, under a hairline. Props: next (see the core block). --}}
@php($album = $next())
@if ($album)
<section class="og-container sl-next" aria-label="{{ __('theme-salon::site.next_series') }}">
    <a href="{{ route('albums.show', $album) }}" class="sl-next-link">
        <span>
            <span class="sl-next-label">{{ __('theme-salon::site.next_series') }}</span>
            <span class="sl-next-title">{{ $album->title }}</span>
        </span>
        <span class="sl-next-cover">
            <x-cover-image :photo="$album->coverPhoto" :focus="$album->coverFocusStyle(3 / 2)" sizes="(min-width: 1024px) 360px, 100vw" class="sl-cover" />
        </span>
    </a>
</section>
@endif
