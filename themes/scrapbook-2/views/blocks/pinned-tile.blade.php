{{-- Block: pinned-tile (Scrapbook 2 theme). Favorites and plugins' entries as polaroids, like album-tile. Props: href, title, count, photo, icon. --}}
<a href="{{ $href }}" class="sb-polaroid">
    <span class="sb-tape" aria-hidden="true"></span>

    <span class="sb-polaroid-photo">
        <x-cover-image :photo="$photo ?? null" sizes="(min-width: 1024px) 14rem, 11rem">
            <svg viewBox="0 0 24 24" class="sb-polaroid-empty" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>
        </x-cover-image>
    </span>

    <h3 class="sb-polaroid-caption">
        <span>{{ $title }}</span>
        <svg viewBox="0 0 20 20" class="sb-lock" fill="currentColor" aria-hidden="true"><path d="{{ $icon }}"/></svg>
    </h3>

    @if ($count > 0)
        <span class="sb-sticker" aria-hidden="true">{{ $count }}</span>
    @endif
    <span class="sr-only">{{ trans_choice('{0} Empty|{1} :count photo|[2,*] :count photos', $count) }}</span>
</a>
