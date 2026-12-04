{{--
    Block: pinned-tile. An entry among the albums on "My albums" that is no album
    (Favorites, a plugin's tile), built like album-tile. Props: href, title,
    count, photo (a Photo shown as the cover, or null), icon (the path of a
    filled 20×20 icon shown before the title).
--}}
@php
    $cover = ($photo ?? null)?->getFirstMedia(\App\Models\Photo::COLLECTION);
    $image = $cover ? \App\Support\ImageLoading::next() : null;
    $srcset = $cover ? \App\Support\Srcset::for($photo, [
        'small' => $cover->hasGeneratedConversion('small') ? route('media.show', [$cover, 'small']) : null,
        'thumb' => route('media.show', [$cover, 'thumb']),
    ]) : null;
@endphp

<a href="{{ $href }}" class="group block rounded-og">
    <div class="aspect-[3/2] overflow-hidden rounded-og bg-surface">
        @if ($cover)
            <img src="{{ route('media.show', [$cover, 'thumb']) }}" @if ($srcset) srcset="{{ $srcset }}" sizes="(min-width: 1024px) 25vw, (min-width: 640px) 34vw, 50vw" @endif alt="" loading="{{ $image['loading'] }}" fetchpriority="{{ $image['fetchpriority'] }}" decoding="{{ $image['decoding'] }}" class="h-full w-full object-cover">
        @else
            <div class="flex h-full items-center justify-center text-line">
                <svg viewBox="0 0 24 18" class="w-10" aria-hidden="true"><rect x="5" y="4" width="14" height="10" rx="0.5" fill="currentColor"/></svg>
            </div>
        @endif
    </div>
    <h3 class="mt-3 flex items-center gap-1.5 font-semibold leading-snug text-ink">
        <svg viewBox="0 0 20 20" class="h-4 w-4 shrink-0 text-primary" fill="currentColor" aria-hidden="true"><path d="{{ $icon }}"/></svg>
        <span class="decoration-1 underline-offset-4 group-hover:underline">{{ $title }}</span>
    </h3>
    <p class="mt-0.5 text-caption text-muted">{{ trans_choice('{0} Empty|{1} :count photo|[2,*] :count photos', $count) }}</p>
</a>
