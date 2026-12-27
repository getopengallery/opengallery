{{-- The albums at "/": search note, grid, empty state, matching photos. Shared with themes that override albums.index. --}}
@php
    $collections ??= collect();
    $tags ??= collect();
    $tag ??= null;
@endphp
<div class="og-container">
    @if ($search !== '')
        <p class="mb-6 text-muted" role="status">
            {{ trans_choice('{0} No albums match ":query".|{1} :count album matches ":query".|[2,*] :count albums match ":query".', $albums->total(), ['query' => $search]) }}
            <a href="{{ route('home') }}" class="og-link ms-2 text-ink">{{ __('Show all albums') }}</a>
        </p>
    @endif

    @if ($search === '' && $tags->isNotEmpty() && ! ($hideFilter ?? false))
        <div class="mb-8"><x-block name="album-filter" :tags="$tags" :tag="$tag" /></div>
    @endif

    @if ($albums->isEmpty() && $collections->isEmpty())
        {{-- An empty search result is announced by the line above. --}}
        @if ($search === '')
            <x-block name="empty-state" :message="auth()->check()
                ? __('No albums have been shared with you yet.')
                : __('There are no public albums yet. Log in to see albums shared with you.')">
                @guest
                    <a href="{{ route('login') }}" class="og-btn-primary">{{ __('Log in') }}</a>
                @else
                    @if (auth()->user()->can('create', \App\Models\Album::class) && auth()->user()->can(\App\Enums\Permission::AccessAdmin->value))
                        <a href="{{ \App\Filament\Resources\Albums\AlbumResource::getUrl('create') }}" class="og-btn-primary">{{ __('New album') }}</a>
                    @endif
                @endguest
            </x-block>
        @endif
    @else
        @if ($albums->isNotEmpty())
            @if ($loadMore ?? false)
                {{-- A theme asked for "Show N more" instead of page numbers (@include('albums.partials.list', ['loadMore' => true])). --}}
                <div x-data="ogLoadMore" data-og-more="albums" x-on:click="more($event)">
                    @unless ($albums->onFirstPage())
                        {{-- Opened on a later page: a way back, outside the parts "Show more" copies from the next page. --}}
                        <p class="mb-8 text-caption"><a href="{{ $albums->previousPageUrl() }}" rel="prev" class="text-muted underline decoration-1 decoration-muted/70 underline-offset-[0.2em] hover:text-ink hover:decoration-ink">{{ __('Show earlier albums') }}</a></p>
                    @endunless
                    <div data-og-more-list><x-block name="album-grid" :albums="$albums" /></div>
                    {{-- The button needs the script (x-cloak hides it until then); without it, the usual pager shows. --}}
                    <div data-og-more-pager>
                        @if ($albums->hasMorePages())
                            <div x-cloak x-show="true"><x-block name="load-more" :paginator="$albums" /></div>
                        @endif
                        <div class="mt-14" x-show="false">{{ $albums->links() }}</div>
                    </div>
                </div>
            @else
                <x-block name="album-grid" :albums="$albums" />

                <div class="mt-14">{{ $albums->links() }}</div>
            @endif
        @endif

        @if ($collections->isNotEmpty())
            <section aria-labelledby="collections" @class(['mt-14' => $albums->isNotEmpty()])>
                <div class="mb-5 flex flex-wrap items-baseline justify-between gap-4">
                    <h2 id="collections" class="text-title font-semibold">{{ __('Collections') }}</h2>
                    @if ($search === '' && $collections instanceof \Illuminate\Contracts\Pagination\Paginator && $collections->hasPages())
                        <a href="{{ route('collections.index') }}" class="og-link text-caption">{{ __('See all') }}</a>
                    @endif
                </div>
                <x-block name="album-grid" :albums="$collections" />

                @if ($collections instanceof \Illuminate\Contracts\Pagination\Paginator)
                    <div class="mt-14">{{ $collections->links() }}</div>
                @endif
            </section>
        @endif
    @endif

    @if (($photos ?? null)?->isNotEmpty())
        <div @class(['mt-14' => $albums->isNotEmpty() || $collections->isNotEmpty()])>
            <x-block name="search-photos" :photos="$photos" :query="$search" />
        </div>
    @endif
</div>
