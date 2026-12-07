{{-- Block: site-footer (Scrapbook 2 theme). A dashed rule, the site name, a short line and the page links. --}}
@php
    $pages = \App\Support\Theme::pages('footer_pages');
    $text = \App\Support\Theme::option('footer_text', __('theme-scrapbook-2::site.footer_tagline'));
@endphp

<footer class="sb-footer">
    <div class="og-container sb-footer-inner">
        <div class="flex flex-wrap items-center gap-x-6 gap-y-1">
            <p class="sb-footer-name">{{ config('app.name') }}</p>
            <p class="sb-footer-text">{{ $text }}</p>
        </div>

        @if ($pages->isNotEmpty())
            <nav aria-label="{{ __('Footer') }}">
                <ul role="list" class="sb-footer-links">
                    @foreach ($pages as $page)
                        <li><a href="{{ route('pages.show', $page) }}" class="sb-tag">{{ $page->title }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </div>
</footer>
