{{--
    Block: pagination. Rendered by every ->links() call (Paginator::defaultView
    is set to this block by the theme). Props: paginator, elements.
    Variants: blocks/pagination/{variant}.blade.php, or override the block.
--}}
@if ($paginator->hasPages())
    @php
        $cell = 'inline-flex items-center tabular-nums border border-line py-2 text-caption font-medium leading-5';
        $link = 'bg-canvas transition duration-150 ease-in-out hover:bg-surface';
        $arrows = [
            'prev' => [$paginator->previousPageUrl(), __('pagination.previous'), 'rounded-l-og', 'M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z'],
            'next' => [$paginator->nextPageUrl(), __('pagination.next'), '-ml-px rounded-r-og', 'M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z'],
        ];
    @endphp

    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}">

        <div class="flex items-center justify-between gap-2 sm:hidden">
            @foreach ($arrows as $rel => [$url, $label])
                @if ($url)
                    <a href="{{ $url }}" rel="{{ $rel }}" class="og-btn-secondary">{!! $label !!}</a>
                @else
                    <span aria-disabled="true" class="og-btn-secondary pointer-events-none opacity-40">{!! $label !!}</span>
                @endif
            @endforeach
        </div>

        <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between sm:gap-2">

            <div>
                <p class="text-caption leading-5 text-muted">
                    @php
                        $number = fn (int $value): string => '<span class="font-medium tabular-nums text-ink">'.$value.'</span>';
                    @endphp
                    @if ($paginator->firstItem())
                        {!! __('Showing :first to :last of :total results', ['first' => $number($paginator->firstItem()), 'last' => $number($paginator->lastItem()), 'total' => $number($paginator->total())]) !!}
                    @else
                        {!! __('Showing :count of :total results', ['count' => $paginator->count(), 'total' => $number($paginator->total())]) !!}
                    @endif
                </p>
            </div>

            <div>
                <span class="inline-flex rounded-og rtl:flex-row-reverse">
                    @foreach (['prev', 'numbers', 'next'] as $part)
                        @if ($part === 'numbers')
                            @foreach ($elements as $element)
                                {{-- A string is the "..." gap, an array maps page numbers to links. --}}
                                @if (is_string($element))
                                    <span aria-disabled="true" class="{{ $cell }} -ml-px cursor-default bg-canvas px-4 text-muted">{{ $element }}</span>
                                @else
                                    @foreach ($element as $page => $url)
                                        @if ($page == $paginator->currentPage())
                                            <span aria-current="page" class="{{ $cell }} -ml-px cursor-default bg-primary px-4 font-semibold text-on-primary">{{ $page }}</span>
                                        @else
                                            <a href="{{ $url }}" class="{{ $cell }} {{ $link }} -ml-px px-4 text-ink" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                                        @endif
                                    @endforeach
                                @endif
                            @endforeach
                        @else
                            @php
                                [$url, $label, $edge, $path] = $arrows[$part];
                            @endphp
                            <{{ $url ? 'a' : 'span' }} @if ($url) href="{{ $url }}" rel="{{ $part }}" @else aria-disabled="true" @endif aria-label="{!! $label !!}" class="{{ $cell }} {{ $edge }} px-2 text-muted {{ $url ? $link.' hover:text-ink' : 'cursor-not-allowed bg-canvas' }}">
                                <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                    <path fill-rule="evenodd" d="{{ $path }}" clip-rule="evenodd" />
                                </svg>
                            </{{ $url ? 'a' : 'span' }}>
                        @endif
                    @endforeach
                </span>
            </div>
        </div>
    </nav>
@endif
