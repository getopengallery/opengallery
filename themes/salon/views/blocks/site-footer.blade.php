{{-- Block: site-footer (Salon theme). The name in spaced capitals, a line of text and the page links. --}}
@php
    $pages = \App\Support\Theme::pages('footer_pages');
    $text = \App\Support\Theme::option('footer_text');
@endphp

<footer class="sl-footer">
    <p class="sl-footer-name">{{ config('app.name') }}</p>
    @if (filled($text))
        <p class="sl-footer-text">{{ $text }}</p>
    @endif
    <span class="flex-1"></span>
    @if ($pages->isNotEmpty())
        <nav aria-label="{{ __('Footer') }}">
            <ul role="list" class="sl-footer-links">
                @foreach ($pages as $page)
                    <li><a href="{{ route('pages.show', $page) }}">{{ $page->title }}</a></li>
                @endforeach
            </ul>
        </nav>
    @endif
</footer>
