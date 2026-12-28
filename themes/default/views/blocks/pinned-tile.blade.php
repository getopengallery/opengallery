{{--
    Block: pinned-tile (Default variant). An entry among the albums on "My albums" that is no album
    (Favorites, a plugin's tile), built like album-tile. Props: href, title,
    count, photo (a Photo shown as the cover, or null), icon (the path of a
    filled 20×20 icon shown before the title).
--}}
<a href="{{ $href }}" class="d2-tile group block rounded-og">
    <div class="d2-cover aspect-[var(--og-cover-ratio,4/3)] overflow-hidden rounded-og bg-surface">
        <x-cover-image :photo="$photo ?? null" sizes="(min-width: 1024px) 25vw, (min-width: 640px) 34vw, 50vw" class="h-full w-full object-cover">
            <div class="flex h-full items-center justify-center text-muted">
                <svg class="h-10 w-10" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909M3.75 19.5h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"/></svg>
            </div>
        </x-cover-image>
    </div>
    <h3 class="mt-3 flex items-center gap-1.5 text-body font-semibold leading-snug text-ink">
        <svg viewBox="0 0 20 20" class="h-4 w-4 shrink-0 text-primary" fill="currentColor" aria-hidden="true"><path d="{{ $icon }}"/></svg>
        <span class="decoration-1 underline-offset-4 group-hover:underline group-focus-visible:underline">{{ $title }}</span>
    </h3>
    <p class="mt-0.5 text-caption text-muted">{{ trans_choice('{0} Empty|{1} :count photo|[2,*] :count photos', $count) }}</p>
</a>
