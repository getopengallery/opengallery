{{-- Album lists, tiles and the top and foot of an album page. Real albums from the gallery, plus one with a long German title and one without photos. --}}
@php
    $album = $fx->album();
    $long = $fx->longAlbum();
    $empty = $fx->emptyAlbum();
    $favorites = $fx->paginate($fx->photos(5));
@endphp

@if (! $album)
    <p class="inv-value">No album is visible to you, so this section is empty. Seed the demo content or log in.</p>
@else
    @foreach ($inv->variants('album-grid') as $variant => $view)
        <h3 class="inv-sub">album-grid · {{ $variant }} <span class="inv-source">{{ $inv->source($view) }} · tile {{ $inv->source(app(\App\Extensions\ThemeManager::class)->blockView('album-tile')) }}</span></h3>
        {{ $inv->render($view, ['albums' => $fx->gridAlbums()]) }}
    @endforeach

    <h3 class="inv-sub">album-tile states</h3>
    <div class="inv-grid">
        <x-ui-inventory::spec label="default"><x-block name="album-tile" :album="$album" /></x-ui-inventory::spec>
        <x-ui-inventory::spec label="hover"><div data-inv-force="hover"><x-block name="album-tile" :album="$album" /></div></x-ui-inventory::spec>
        <x-ui-inventory::spec label="focus"><div data-inv-force="focus-visible"><x-block name="album-tile" :album="$album" /></div></x-ui-inventory::spec>
        <x-ui-inventory::spec label="long title"><x-block name="album-tile" :album="$long" /></x-ui-inventory::spec>
        <x-ui-inventory::spec label="no photos, long word"><x-block name="album-tile" :album="$empty" /></x-ui-inventory::spec>
    </div>

    <h3 class="inv-sub">pinned-tile (Favorites on My albums) <span class="inv-source">{{ $inv->source(app(\App\Extensions\ThemeManager::class)->blockView('pinned-tile')) }}</span></h3>
    <div class="inv-grid">
        <x-ui-inventory::spec label="with photos"><x-block name="favorites-tile" :favorites="$favorites" /></x-ui-inventory::spec>
        <x-ui-inventory::spec label="none yet"><x-block name="favorites-tile" :favorites="$fx->paginate(collect())" /></x-ui-inventory::spec>
    </div>

    <h3 class="inv-sub">album-header <span class="inv-source">{{ $inv->source(app(\App\Extensions\ThemeManager::class)->blockView('album-header')) }}</span></h3>
    <div class="inv-stack">
        <x-ui-inventory::spec label="someone who manages the album"><x-block name="album-header" :album="$album" :photo-count="$album->photos_count" :can="\Plugins\UiInventory\Fixtures::managerCan()" /></x-ui-inventory::spec>
        <x-ui-inventory::spec label="visitor, long title and description"><x-block name="album-header" :album="$long" :photo-count="1248" :can="\Plugins\UiInventory\Fixtures::visitorCan()" /></x-ui-inventory::spec>
        <x-ui-inventory::spec label="no photos"><x-block name="album-header" :album="$empty" :photo-count="0" :can="\Plugins\UiInventory\Fixtures::visitorCan()" /></x-ui-inventory::spec>
    </div>

    <h3 class="inv-sub">album-next <span class="inv-source">{{ $inv->source(app(\App\Extensions\ThemeManager::class)->blockView('album-next')) }}</span></h3>
    <div class="inv-frame-host">
        <x-block name="album-next" :next="fn () => $fx->albums()->get(1) ?? $album" />
    </div>

    <h3 class="inv-sub">load-more (themes that turn it on) <span class="inv-source">{{ $inv->source(app(\App\Extensions\ThemeManager::class)->blockView('load-more')) }}</span></h3>
    <div class="inv-row">
        <div><p class="inv-label">ready</p><div x-data="{ loading: false }"><x-block name="load-more" :paginator="$fx->paginator(1)" /></div></div>
        <div><p class="inv-label">loading</p><div x-data="{ loading: true }"><x-block name="load-more" :paginator="$fx->paginator(1)" /></div></div>
        <div><p class="inv-label">hover</p><div x-data="{ loading: false }" data-inv-force="hover"><x-block name="load-more" :paginator="$fx->paginator(1)" /></div></div>
    </div>
@endif
