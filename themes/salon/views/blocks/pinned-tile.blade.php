{{-- Block: pinned-tile (Salon theme). Favorites and plugins' entries as index cells, like album-tile. Props: href, title, count, photo, icon. --}}
<a href="{{ $href }}" class="sl-cell">
    <span class="sl-frame">
        <x-cover-image :photo="$photo ?? null" sizes="(min-width: 1024px) 25vw, 50vw" class="sl-cover">
            <svg viewBox="0 0 24 18" class="sl-empty" aria-hidden="true"><rect x="5" y="4" width="14" height="10" fill="currentColor"/></svg>
        </x-cover-image>
    </span>

    <span class="sl-meta">
        <span class="sl-no" aria-hidden="true"></span>
        <span class="sl-title">
            {{ $title }}
            <svg viewBox="0 0 20 20" class="sl-lock" fill="currentColor" aria-hidden="true"><path d="{{ $icon }}"/></svg>
        </span>
        @if (\App\Support\Theme::option('meta_line', 'year') !== 'none')
            <span class="sl-year" aria-hidden="true">{{ $count }}</span>
        @endif
    </span>
    <span class="sr-only">{{ trans_choice('{0} Empty|{1} :count photo|[2,*] :count photos', $count) }}</span>
</a>
