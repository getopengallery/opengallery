{{--
    Block: album-tile (Scrapbook 2 theme). A taped-on polaroid with the title
    written underneath and the photo count on a sticker. A collection is a
    coloured folder with its cover print sticking out. Props: album.
--}}
@php
    $count = $album->photos_count ?? 0;
@endphp

@if ($album->isCollection())
    <a href="{{ route('albums.show', $album) }}" class="sb-folder">
        <span class="sb-folder-back" aria-hidden="true"></span>
        <span class="sb-print sb-folder-print">
            <span class="sb-polaroid-photo">
                <x-cover-image :photo="$album->coverPhoto" :focus="$album->coverFocusStyle(4 / 3)" sizes="(min-width: 1024px) 12rem, 9rem">
                    <svg viewBox="0 0 24 24" class="sb-polaroid-empty" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>
                </x-cover-image>
            </span>
        </span>
        <span class="sb-folder-front">
            <h3 class="sb-folder-title">
                <span>{{ $album->title }}</span>
                @if ($album->showsPasswordLock(auth()->user()))
                    <svg viewBox="0 0 20 20" class="sb-lock" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="{{ __('Needs a password') }}"><rect x="4" y="9" width="12" height="8" rx="1.5"/><path d="M7 9V6.5a3 3 0 0 1 6 0V9"/></svg>
                @endif
            </h3>
            <span class="sb-folder-count">{{ trans_choice('{0} Empty|{1} :count photo|[2,*] :count photos', $count) }}</span>
            @if ($collaboratorRole = $album->collaboratorRole(auth()->user()))
                <span class="sb-folder-count">{{ __('Your role: :role', ['role' => $collaboratorRole->getLabel()]) }}</span>
            @endif
        </span>
    </a>
@else
    <a href="{{ route('albums.show', $album) }}" class="sb-polaroid">
        <span class="sb-tape" aria-hidden="true"></span>

        <span class="sb-polaroid-photo">
            <x-cover-image :photo="$album->coverPhoto" :focus="$album->coverFocusStyle(4 / 3)" sizes="(min-width: 1024px) 14rem, 11rem">
                <svg viewBox="0 0 24 24" class="sb-polaroid-empty" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>
            </x-cover-image>
        </span>

        <h3 class="sb-polaroid-caption">
            <span>{{ $album->title }}</span>
            @if ($album->showsPasswordLock(auth()->user()))
                <svg viewBox="0 0 20 20" class="sb-lock" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="{{ __('Needs a password') }}"><rect x="4" y="9" width="12" height="8" rx="1.5"/><path d="M7 9V6.5a3 3 0 0 1 6 0V9"/></svg>
            @endif
        </h3>

        @if ($collaboratorRole = $album->collaboratorRole(auth()->user()))
            <span class="block text-center text-caption text-muted">{{ __('Your role: :role', ['role' => $collaboratorRole->getLabel()]) }}</span>
        @endif

        @if ($count > 0)
            <span class="sb-sticker" aria-hidden="true">{{ $count }}</span>
        @endif
        <span class="sr-only">{{ trans_choice('{0} Empty|{1} :count photo|[2,*] :count photos', $count) }}</span>
    </a>
@endif
