{{--
    Block: pagination (Scrapbook 2 theme). Round page numbers, the current one
    on a sticker in the first pop colour, and "Next page" as a button. Renders
    every ->links() on the site. Props: paginator, elements.
--}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="sb-pager">
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="og-btn-secondary">{{ __('theme-scrapbook-2::site.previous_page') }}</a>
        @endif

        @foreach ($elements as $element)
            {{-- A string is the "..." gap, an array maps page numbers to links. --}}
            @if (is_string($element))
                <span class="sb-pager-gap" aria-hidden="true">{{ $element }}</span>
            @else
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span aria-current="page" class="sb-pager-page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" class="sb-pager-page" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="og-btn-secondary">{{ __('theme-scrapbook-2::site.next_page') }}</a>
        @endif
    </nav>
@endif
