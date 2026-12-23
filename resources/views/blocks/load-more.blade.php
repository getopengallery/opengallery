{{--
    Block: load-more. "Show 24 more albums" under an album grid, for themes that turn it on
    (@include('albums.partials.list', ['loadMore' => true])). A link to the next page with rel="next":
    the ogLoadMore script adds that page's albums here instead of leaving the page. Props: paginator.
--}}
@php
    $total = $paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $paginator->total() : null;
    $nextCount = $total === null ? $paginator->perPage() : min($paginator->perPage(), $total - $paginator->lastItem());
@endphp
<div class="mt-14 flex justify-center">
    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="og-btn-secondary" x-bind:aria-busy="loading.toString()" x-bind:class="loading && 'opacity-40 pointer-events-none cursor-progress'">
        {{ trans_choice('{1} Show :count more album|[2,*] Show :count more albums', $nextCount) }}
    </a>
</div>
