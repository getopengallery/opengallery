{{--
    The album page's buttons (Add photos, Edit album, Download all, Copy link).
    Props: album, can (the flags albums.show works out; never work them out again here).
    Shared by the core album-header block and themes that restyle the header.
--}}
@php $isCollection = $album->isCollection(); @endphp
@if ($can['upload'])
    <a href="{{ \App\Filament\Resources\Albums\RelationManagers\PhotosRelationManager::addPhotosUrl($album) }}" class="og-btn-primary">{{ __('Add photos') }}</a>
@endif
@if ($can['manage'])
    <a href="{{ \App\Filament\Resources\Albums\AlbumResource::getUrl('edit', ['record' => $album]) }}" class="og-btn-secondary">{{ $isCollection ? __('Edit collection') : __('Edit album') }}</a>
@endif
@if ($can['collaborate'])
    <a href="{{ \App\Filament\Resources\Albums\AlbumResource::getUrl('edit', ['record' => $album]) }}" class="og-btn-secondary">{{ $isCollection ? __('Manage collection') : __('Manage album') }}</a>
@endif
@if ($can['download'])
    <a href="{{ route('albums.download', $album) }}" class="og-btn-secondary" download>{{ __('Download all') }}</a>
@endif
@if ($can['shareUrl'])
    <button type="button" class="og-btn-secondary inline-grid place-items-center"
            x-data="{
                copied: false,
                copy() {
                    const url = @js($can['shareUrl']);
                    if (! navigator.clipboard) { window.prompt(@js(__('Share link')), url); return; }
                    navigator.clipboard.writeText(url).then(
                        () => { this.copied = true; setTimeout(() => this.copied = false, 2000); },
                        () => window.prompt(@js(__('Share link')), url),
                    );
                },
            }"
            x-on:click="copy()">
        {{-- Both labels share one grid cell, so the button keeps its width. --}}
        <span class="[grid-area:1/1]" :class="copied && 'invisible'">{{ __('Copy link') }}</span>
        <span class="[grid-area:1/1]" x-cloak :class="copied ? '' : 'invisible'" role="status">{{ __('Link copied') }}</span>
    </button>
@endif
