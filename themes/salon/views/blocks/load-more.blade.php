{{--
    Block: load-more (Salon theme). Salon's quiet pager line for the album index: how many are shown,
    then "Show the next 24", which the ogLoadMore script adds below instead of leaving the page. Props: paginator.
--}}
@php
    $total = $paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $paginator->total() : null;
    $nextCount = $total === null ? $paginator->perPage() : min($paginator->perPage(), $total - $paginator->lastItem());
@endphp
<nav aria-label="{{ __('Pagination Navigation') }}" class="sl-pager">
    @if ($total !== null)
        {{-- Everything from the first album is on the page by now. --}}
        <span>{{ __('theme-salon::site.range', ['first' => 1, 'last' => $paginator->lastItem(), 'total' => $total]) }}</span>
    @endif
    <span class="flex-1"></span>
    <a href="{{ $paginator->nextPageUrl() }}" rel="next" x-bind:aria-busy="loading.toString()" x-bind:class="loading && 'opacity-40 pointer-events-none cursor-progress'">{{ __('theme-salon::site.next', ['count' => $nextCount]) }}</a>
</nav>
