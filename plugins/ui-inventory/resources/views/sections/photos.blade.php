{{-- Photo grids of the shown theme (every variant), with many, two and one photo of mixed shapes; photos and galleries in page text; search results. --}}
@php
    $photos = $fx->photos();
    $items = \App\Support\PhotoGridItems::from($photos);
    $first = $items->first();
@endphp

@if ($photos->isEmpty())
    <p class="inv-value">No photo is visible to you, so this section is empty. Seed the demo content or log in.</p>
@else
    @foreach ($inv->variants('photo-grid') as $variant => $view)
        <h3 class="inv-sub">photo-grid · {{ $variant }} <span class="inv-source">{{ $inv->source($view) }}</span></h3>
        <div class="inv-stack">
            @foreach ([$photos->count(), 2, 1] as $count)
                <x-ui-inventory::spec :label="$count.' photos'">
                    {{ $inv->render($view, ['photos' => $photos->take($count)]) }}
                </x-ui-inventory::spec>
            @endforeach
        </div>
    @endforeach

    <h3 class="inv-sub">In page text (rich editor Photo and Gallery)</h3>
    <div class="og-prose max-w-2xl">
        <p class="inv-label">page-photo · {{ $inv->source('blocks.page-photo') }}</p>
        <x-block name="page-photo" :src="$first['lightbox']['src']" :srcset="$first['srcset']" :alt="$first['lightbox']['title']" :caption="\Plugins\UiInventory\Fixtures::LONG_TITLE" :wide="false" :ratio="$first['ratio']" />

        <p class="inv-label">page-photo, wide</p>
        <x-block name="page-photo" :src="$first['lightbox']['src']" :srcset="$first['srcset']" :alt="$first['lightbox']['title']" caption="" :wide="true" :ratio="$first['ratio']" />

        @foreach ([2, 3, 4] as $columns)
            <p class="inv-label">page-gallery, grid, {{ $columns }} columns · {{ $inv->source('blocks.page-gallery') }}</p>
            <x-block name="page-gallery" :items="$items->take(6)" layout="grid" :columns="$columns" caption="" :wide="false" />
        @endforeach

        <p class="inv-label">page-gallery, justified, wide, with caption</p>
        <x-block name="page-gallery" :items="$items" layout="justified" :columns="3" :caption="\Plugins\UiInventory\Fixtures::LONG_TITLE" :wide="true" />
    </div>

    <h3 class="inv-sub">search-photos <span class="inv-source">{{ $inv->source('blocks.search-photos') }}</span></h3>
    <x-block name="search-photos" :photos="$fx->paginate($photos->take(6))" query="Sommerfest" />
@endif
