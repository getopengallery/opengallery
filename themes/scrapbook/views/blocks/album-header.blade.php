{{--
    Block: album-header (Scrapbook theme). Like core's, with a tilted stamp of when and where the photos were taken.
    Props: album, photoCount, can (from albums.show).
--}}
@php($stamp = collect([$album->dateRange(), $album->place])->filter()->implode(' · '))
@if ($album->parent)
    <x-back-link :href="route('albums.show', $album->parent)">{{ $album->parent->title }}</x-back-link>
@endif

<div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-3">
    <div class="max-w-2xl">
        @if ($album->isCollection())
            <p class="mb-1 text-caption text-muted">{{ __('Collection') }}</p>
        @endif
        <h1>{{ $album->title }}</h1>
        @if ($stamp !== '')
            <p class="sb-stamp">{{ $stamp }}</p>
        @endif
        @if ($album->description)
            <p class="text-muted">{{ $album->description }}</p>
        @endif
    </div>

    <div class="flex flex-col items-start gap-3 sm:items-end">
        <p class="text-caption text-muted">
            {{ trans_choice('{0} No photos|{1} :count photo|[2,*] :count photos', $photoCount) }}
            @if ($album->visibility !== \App\Enums\Visibility::Public)
                <span class="ms-3 rounded-full bg-surface px-2.5 py-1 text-caption text-ink">{{ $album->visibility->getLabel() }}</span>
            @endif
        </p>

        @if (array_filter($can))
            <div class="flex flex-wrap gap-2">
                @include('albums.partials.actions', ['album' => $album, 'can' => $can])
            </div>
        @endif
    </div>
</div>
