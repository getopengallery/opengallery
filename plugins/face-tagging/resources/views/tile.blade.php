{{-- The "Images of you" entry next to Favorites on "My albums", styled like the favorites-tile block. --}}
@php($media = $cover->getFirstMedia(\App\Models\Photo::COLLECTION))

<a href="{{ route('face-tagging.images-of-you') }}" class="group block rounded-og">
    <div class="aspect-[3/2] overflow-hidden rounded-og bg-surface">
        @if ($media)
            <img src="{{ route('media.show', [$media, 'thumb']) }}" alt="" loading="lazy" class="h-full w-full object-cover">
        @endif
    </div>
    <h3 class="mt-3 flex items-center gap-1.5 font-semibold leading-snug text-ink">
        <svg viewBox="0 0 20 20" class="h-4 w-4 shrink-0 text-primary" fill="currentColor" aria-hidden="true"><path d="M10 10a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm-7 7a7 7 0 0 1 14 0H3Z"/></svg>
        <span class="decoration-1 underline-offset-4 group-hover:underline">{{ __('face-tagging::faces.images_of_you') }}</span>
    </h3>
    <p class="mt-0.5 text-caption text-muted">{{ trans_choice('{0} Empty|{1} :count photo|[2,*] :count photos', $count) }}</p>
</a>
