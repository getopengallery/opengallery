<x-app-layout :meta="$meta ?? null">
    <x-slot:title>{{ $album->title }}</x-slot:title>

    @php
        // Shortcuts into the admin for people who manage this album (the admin is where albums are edited).
        $user = auth()->user();
        $isCollection = $album->isCollection();
        $managesAlbum = $user?->can(\App\Enums\Permission::AccessAdmin->value) && $user->can('update', $album);
        // Collaborators work on the album on the same admin page, with what their role allows.
        $worksHere = ! $managesAlbum && $album->collaboratorRole($user) !== null;
        // What the header may offer this visitor; the album-header block only shows it.
        $can = [
            'upload' => ($managesAlbum || $worksHere) && $user->can('upload', $album),
            'manage' => $managesAlbum,
            'collaborate' => $worksHere,
            // While downloads are on (Settings → Photos): visitors of albums that allow them, and people who may edit the album.
            'download' => $photos->total() > 0 && \App\Support\SiteSettings::downloadsEnabled() && ($album->allow_downloads || $user?->can('update', $album)),
            'shareUrl' => $managesAlbum && $album->visibility === \App\Enums\Visibility::Unlisted && $album->share_token
                ? route('albums.shared', $album->share_token)
                : null,
        ];
    @endphp

    <x-slot name="header">
        <x-block name="album-header" :album="$album" :photo-count="$photos->total()" :can="$can" />
    </x-slot>

    <div class="og-container space-y-14">
        @if ($children->isNotEmpty())
            <section aria-labelledby="sub-albums">
                <h2 id="sub-albums" class="mb-5 text-title font-semibold">{{ __('Albums in :album', ['album' => $album->title]) }}</h2>
                <x-block name="album-grid" :albums="$children" />
                <div class="mt-14">{{ $children->links() }}</div>
            </section>
        @endif

        @if ($collectionChildren->isNotEmpty())
            <section aria-labelledby="sub-collections">
                <h2 id="sub-collections" class="mb-5 text-title font-semibold">{{ __('Collections in :album', ['album' => $album->title]) }}</h2>
                <x-block name="album-grid" :albums="$collectionChildren" />
                <div class="mt-14">{{ $collectionChildren->links() }}</div>
            </section>
        @endif

        @if ($photos->isEmpty())
            @if ($children->isEmpty() && $collectionChildren->isEmpty())
                <x-block name="empty-state" :message="$isCollection ? __('This collection has no photos yet.') : __('This album has no photos yet.')" />
            @endif
        @else
            <section aria-label="{{ __('Photos') }}">
                <x-block name="photo-grid" :photos="$photos" />
                <div class="mt-14">{{ $photos->links() }}</div>
            </section>
        @endif
    </div>

    @if ($next ?? null)
        <x-block name="album-next" :album="$next" />
    @endif
</x-app-layout>
