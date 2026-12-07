{{--
    Block: album-next. A link to the album after this one in the list it sits in, at the foot of an album's page.
    Props: album (the next album; shows no more than its tile in the list would).
--}}
@php($label = $album->isCollection() ? __('Next collection') : __('Next album'))
<nav aria-label="{{ $label }}" class="og-container mt-20 border-t border-line pt-8">
    <a href="{{ route('albums.show', $album) }}" class="group inline-flex items-center gap-4">
        <span class="h-16 w-24 shrink-0 overflow-hidden rounded-og bg-surface">
            <x-cover-image :photo="$album->coverPhoto" :focus="$album->coverFocusStyle(3 / 2)" sizes="6rem" class="h-full w-full object-cover" />
        </span>
        <span>
            <span class="block text-caption text-muted">{{ $label }}</span>
            <span class="font-semibold text-ink decoration-1 underline-offset-4 group-hover:underline">{{ $album->title }}</span>
        </span>
    </a>
</nav>
