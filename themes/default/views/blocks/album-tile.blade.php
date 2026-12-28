{{-- Block: album-tile (Default). The cover zooms slightly on hover; a collection's cover sits on two sheets, like a stack. Its shape is the "Cover shape" setting ("w / h", 4:3 when empty), which also places the focus point. Props: album. --}}
@php
    [$coverWidth, $coverHeight] = array_map('floatval', explode('/', (string) (\App\Support\Theme::option('cover_ratio') ?: '4 / 3'))) + [0, 0];
    $coverRatio = $coverWidth > 0 && $coverHeight > 0 ? $coverWidth / $coverHeight : 4 / 3;
@endphp
<a href="{{ route('albums.show', $album) }}" class="d2-tile group block rounded-og">
    <div @class(['d2-stack' => $album->isCollection()])>
        <div class="d2-cover aspect-[var(--og-cover-ratio,4/3)] overflow-hidden rounded-og bg-surface">
            <x-cover-image :photo="$album->coverPhoto" :focus="$album->coverFocusStyle($coverRatio)" sizes="(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw" class="h-full w-full object-cover">
                <div class="flex h-full items-center justify-center text-muted">
                    <svg class="h-10 w-10" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909M3.75 19.5h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"/></svg>
                </div>
            </x-cover-image>
        </div>
    </div>
    <h3 class="mt-3 flex items-center gap-1.5 text-body font-semibold leading-snug text-ink">
        <span class="decoration-1 underline-offset-4 group-hover:underline group-focus-visible:underline">{{ $album->title }}</span>
        @if ($album->showsPasswordLock(auth()->user()))
            <svg viewBox="0 0 20 20" class="h-3.5 w-3.5 shrink-0 text-muted" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="{{ __('Needs a password') }}"><rect x="4" y="9" width="12" height="8" rx="1.5"/><path d="M7 9V6.5a3 3 0 0 1 6 0V9"/></svg>
        @endif
    </h3>
    <p class="mt-0.5 text-caption text-muted">{{ trans_choice('{0} Empty|{1} :count photo|[2,*] :count photos', $album->photos_count ?? 0) }}</p>
    @if ($collaboratorRole = $album->collaboratorRole(auth()->user()))
        <p class="mt-0.5 text-caption text-muted">{{ __('Your role: :role', ['role' => $collaboratorRole->getLabel()]) }}</p>
    @endif
</a>
