<x-app-layout :meta="\App\Support\PageMeta::hidden()">
    <x-slot:title>{{ __('My albums') }}</x-slot:title>

    @php
        // Only people who may create albums (in the admin) get the "own albums" part.
        $createsAlbums = auth()->user()->can('create', \App\Models\Album::class)
            && auth()->user()->can(\App\Enums\Permission::AccessAdmin->value);
        // Albums worked on as a collaborator are managed in the admin's Albums section.
        $worksOnAlbums = \App\Support\AlbumCollaboration::albumIdsFor(auth()->user()) !== [];
    @endphp

    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <h1 class="text-heading font-semibold">{{ __('My albums') }}</h1>
            <div class="flex flex-wrap gap-2">
                @if ($worksOnAlbums)
                    <a href="{{ \App\Filament\Resources\Albums\AlbumResource::getUrl() }}" class="og-btn-secondary">{{ __('Manage albums') }}</a>
                @endif
                @if ($createsAlbums)
                    @if (\App\Support\SiteSettings::collectionsEnabled())
                        <a href="{{ \App\Filament\Resources\Collections\CollectionResource::getUrl('create') }}" class="og-btn-secondary">{{ __('New collection') }}</a>
                    @endif
                    <a href="{{ \App\Filament\Resources\Albums\AlbumResource::getUrl('create') }}" class="og-btn-primary">{{ __('New album') }}</a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="og-container space-y-14">
        <x-auth-session-status :status="session('collaboration_status')" />

        {{-- Favorites, plugins' tiles (PinnedTiles) and "Unsorted uploads" come first, each only while it holds photos. --}}
        @if ($favorites || $inbox || $tiles)
            <section aria-labelledby="pinned">
                <h2 id="pinned" class="sr-only">{{ collect([$favorites ? __('Favorites') : null, ...array_column($tiles, 'label'), $inbox ? __('Unsorted uploads') : null])->filter()->join(' · ') }}</h2>
                <x-block name="album-grid" :albums="$inbox ? [$inbox] : []">
                    @if ($favorites)
                        <li><x-block name="favorites-tile" :favorites="$favorites" /></li>
                    @endif
                    @foreach ($tiles as $tile)
                        <li>@include($tile['view'], $tile['data'])</li>
                    @endforeach
                </x-block>
            </section>
        @endif

        @if ($own->isNotEmpty())
            <section aria-labelledby="own">
                <h2 id="own" class="sr-only">{{ __('Albums you own') }}</h2>
                <x-block name="album-grid" :albums="$own" />
                <div class="mt-14">{{ $own->links() }}</div>
            </section>
        @elseif ($createsAlbums && $ownCollections->isEmpty())
            <x-block name="empty-state" :message="__('You don\'t have any albums of your own yet.')">
                <a href="{{ \App\Filament\Resources\Albums\AlbumResource::getUrl('create') }}" class="og-btn-primary">{{ __('New album') }}</a>
            </x-block>
        @endif

        @if ($ownCollections->isNotEmpty())
            <section aria-labelledby="own-collections">
                <h2 id="own-collections" class="mb-5 text-title font-semibold">{{ __('Your collections') }}</h2>
                <x-block name="album-grid" :albums="$ownCollections" />
                <div class="mt-14">{{ $ownCollections->links() }}</div>
            </section>
        @endif

        @if ($shared->isNotEmpty())
            <section aria-labelledby="shared">
                <h2 id="shared" class="mb-5 text-title font-semibold">{{ __('Shared with you') }}</h2>
                <x-block name="album-grid" :albums="$shared" />
                <div class="mt-14">{{ $shared->links() }}</div>
            </section>
        @endif

        @if ($sharedCollections->isNotEmpty())
            <section aria-labelledby="shared-collections">
                <h2 id="shared-collections" class="mb-5 text-title font-semibold">{{ __('Collections shared with you') }}</h2>
                <x-block name="album-grid" :albums="$sharedCollections" />
                <div class="mt-14">{{ $sharedCollections->links() }}</div>
            </section>
        @endif

        @if ($shared->isEmpty() && $sharedCollections->isEmpty() && $own->isEmpty() && $ownCollections->isEmpty() && ! $createsAlbums)
            <x-block name="empty-state" :message="__('Albums that are shared with you will appear here. Ask the people who run this gallery to share an album with you.')">
                <a href="{{ route('home') }}" class="og-btn-secondary">{{ __('Browse albums') }}</a>
            </x-block>
        @endif
    </div>
</x-app-layout>
