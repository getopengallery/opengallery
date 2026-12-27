{{-- Header and footer layouts of the shown theme (each variant file it has), filters, search and paging. The open phone menu and account menu are frames. --}}
@foreach ($inv->variants('site-header') as $variant => $view)
    <h3 class="inv-sub">site-header · {{ $variant }} <span class="inv-source">{{ $inv->source($view) }}</span></h3>
    <div class="inv-stack">
        <div class="inv-frame-host">
            <p class="inv-label">logged in</p>
            {{ $inv->render($view) }}
        </div>
        <div class="inv-frame-host">
            <p class="inv-label">visitor</p>
            {{ $inv->asGuest(fn () => $inv->render($view)) }}
        </div>
    </div>
@endforeach

@foreach ($inv->variants('site-footer') as $variant => $view)
    <h3 class="inv-sub">site-footer · {{ $variant }} <span class="inv-source">{{ $inv->source($view) }}</span></h3>
    <div class="inv-frame-host">{{ $inv->render($view) }}</div>
@endforeach

<h3 class="inv-sub">album-filter <span class="inv-source">{{ $inv->source('blocks.album-filter') }}</span></h3>
<div class="inv-stack">
    <x-ui-inventory::spec label="all chosen"><x-block name="album-filter" :tags="$fx->tags()" :tag="null" /></x-ui-inventory::spec>
    <x-ui-inventory::spec label="one tag chosen, All hovered">
        <div data-inv-force="hover">
            <x-block name="album-filter" :tags="$fx->tags()" :tag="$fx->tags()->first()" />
        </div>
    </x-ui-inventory::spec>
    <x-ui-inventory::spec label="long tag chosen, narrow box (wraps from sm up; on phones one row that scrolls, see the 390 shot)">
        <div class="inv-narrow"><x-block name="album-filter" :tags="$fx->tags()" :tag="$fx->tags()->last()" /></div>
    </x-ui-inventory::spec>
</div>

<h3 class="inv-sub">album-search <span class="inv-source">{{ $inv->source('blocks.album-search') }}</span></h3>
<div class="inv-grid">
    <x-ui-inventory::spec label="empty"><x-block name="album-search" query="" /></x-ui-inventory::spec>
    <x-ui-inventory::spec label="with a search"><x-block name="album-search" query="Sommerfest" /></x-ui-inventory::spec>
    <x-ui-inventory::spec label="focus"><div data-inv-force="focus-visible"><x-block name="album-search" query="" /></div></x-ui-inventory::spec>
</div>

<h3 class="inv-sub">pagination <span class="inv-source">{{ $inv->source(app(\App\Extensions\ThemeManager::class)->blockView('pagination')) }}</span></h3>
<div class="inv-stack">
    @foreach ([1, 5, 10] as $page)
        <x-ui-inventory::spec :label="'page '.$page.' of 10'">{{ $fx->paginator($page)->links() }}</x-ui-inventory::spec>
    @endforeach
</div>
