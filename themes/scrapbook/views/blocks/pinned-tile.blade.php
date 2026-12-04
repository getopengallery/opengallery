{{-- Block: pinned-tile (Scrapbook theme). Favorites and plugins' entries as polaroids, like album-tile. Props: href, title, count, photo, icon. --}}
@php
    $cover = ($photo ?? null)?->getFirstMedia(\App\Models\Photo::COLLECTION);
    $image = $cover ? \App\Support\ImageLoading::next() : null;
    $srcset = $cover ? \App\Support\Srcset::for($photo, [
        'small' => $cover->hasGeneratedConversion('small') ? route('media.show', [$cover, 'small']) : null,
        'thumb' => route('media.show', [$cover, 'thumb']),
    ]) : null;
@endphp

<a href="{{ $href }}" class="sb-polaroid">
    <span class="sb-tape" aria-hidden="true"></span>

    <span class="sb-polaroid-photo">
        @if ($cover)
            <img src="{{ route('media.show', [$cover, 'thumb']) }}" @if ($srcset) srcset="{{ $srcset }}" sizes="(min-width: 640px) 11rem, 10rem" @endif alt="" loading="{{ $image['loading'] }}" fetchpriority="{{ $image['fetchpriority'] }}" decoding="{{ $image['decoding'] }}">
        @else
            <svg viewBox="0 0 24 24" class="sb-polaroid-empty" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>
        @endif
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
