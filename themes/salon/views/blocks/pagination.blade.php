{{--
    Block: pagination (Salon theme). A quiet line instead of numbered buttons:
    "1 to 24 of 80", then "Previous" and "Show the next 24" as text links.
    Renders every ->links() on the site. Props: paginator, elements.
--}}
@if ($paginator->hasPages())
    @php
        $total = $paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $paginator->total() : null;
        $nextCount = $total === null ? $paginator->perPage() : min($paginator->perPage(), $total - $paginator->lastItem());
    @endphp

    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="sl-pager">
        @if ($total !== null && $paginator->firstItem())
            <span>{{ __('theme-salon::site.range', ['first' => $paginator->firstItem(), 'last' => $paginator->lastItem(), 'total' => $total]) }}</span>
        @endif
        <span class="flex-1"></span>
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('theme-salon::site.previous') }}</a>
        @endif
        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('theme-salon::site.next', ['count' => $nextCount]) }}</a>
        @endif
    </nav>
@endif
