{{--
    Block: pagination (Default). One calm row: "Previous", rounded page
    numbers with the current one in the primary colour, "Next". Renders every
    ->links() on the site. Props: paginator, elements.
--}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="d2-pager tabular-nums">
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('theme-default::site.previous') }}</a>
        @else
            <span class="d2-pager-off" aria-disabled="true">{{ __('theme-default::site.previous') }}</span>
        @endif

        @foreach ($elements as $element)
            {{-- A string is the "..." gap, an array maps page numbers to links. --}}
            @if (is_string($element))
                <span class="d2-pager-gap" aria-hidden="true">{{ $element }}</span>
            @else
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('theme-default::site.next') }}</a>
        @else
            <span class="d2-pager-off" aria-disabled="true">{{ __('theme-default::site.next') }}</span>
        @endif
    </nav>
@endif
