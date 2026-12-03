{{--
    Pages of the chosen photos in MediaPickerField, in the markup and wording of
    Filament's table pagination. The paging itself is the field's Alpine data:
    all chosen ids are already in the browser, so no request is needed.
--}}
<nav class="fi-pagination" aria-label="{{ __('filament::components/pagination.label') }}" x-show="items.length > {{ $pageSizes[0] }}">
    <x-filament::button color="gray" class="fi-pagination-previous-btn" x-show="currentPage > 1" x-on:click="goTo(currentPage - 1)">
        {{ __('filament::components/pagination.actions.previous.label') }}
    </x-filament::button>

    <span
        class="fi-pagination-overview"
        x-text="@js(trans_choice('filament::components/pagination.overview', 2, ['first' => ':first', 'last' => ':last', 'total' => ':total']))
            .replace(':first', (currentPage - 1) * perPage + 1)
            .replace(':last', Math.min(currentPage * perPage, items.length))
            .replace(':total', items.length)"
    ></span>

    <div class="fi-pagination-records-per-page-select-ctn">
        @foreach ([true, false] as $isCompact)
            <label @class(['fi-pagination-records-per-page-select', 'fi-compact' => $isCompact])>
                <x-filament::input.wrapper :prefix="$isCompact ? null : __('filament::components/pagination.fields.records_per_page.label')">
                    <x-filament::input.select x-model.number="perPage" x-on:change="page = 1">
                        @foreach ($pageSizes as $size)
                            <option value="{{ $size }}">{{ $size }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>

                @if ($isCompact)
                    <span class="fi-sr-only">{{ __('filament::components/pagination.fields.records_per_page.label') }}</span>
                @endif
            </label>
        @endforeach
    </div>

    <x-filament::button color="gray" class="fi-pagination-next-btn" x-show="currentPage < lastPage" x-on:click="goTo(currentPage + 1)">
        {{ __('filament::components/pagination.actions.next.label') }}
    </x-filament::button>

    <ol class="fi-pagination-items" x-show="lastPage > 1">
        <li class="fi-pagination-item" x-show="currentPage > 1">
            <button type="button" class="fi-pagination-item-btn" aria-label="{{ __('filament::components/pagination.actions.previous.label') }}" x-on:click="goTo(currentPage - 1)">
                <x-filament::icon icon="heroicon-m-chevron-left" class="fi-pagination-item-icon" />
            </button>
        </li>

        <template x-for="entry in pages" :key="entry.key">
            <li class="fi-pagination-item" :class="{ 'fi-active': entry.page === currentPage, 'fi-disabled': ! entry.page }">
                <button
                    type="button"
                    class="fi-pagination-item-btn"
                    :disabled="! entry.page"
                    :aria-current="entry.page === currentPage ? 'page' : null"
                    :aria-label="entry.page ? @js(trans_choice('filament::components/pagination.actions.go_to_page.label', 2, ['page' => ':page'])).replace(':page', entry.page) : null"
                    x-on:click="goTo(entry.page)"
                >
                    <span class="fi-pagination-item-label" x-text="entry.page ?? '...'"></span>
                </button>
            </li>
        </template>

        <li class="fi-pagination-item" x-show="currentPage < lastPage">
            <button type="button" class="fi-pagination-item-btn" aria-label="{{ __('filament::components/pagination.actions.next.label') }}" x-on:click="goTo(currentPage + 1)">
                <x-filament::icon icon="heroicon-m-chevron-right" class="fi-pagination-item-icon" />
            </button>
        </li>
    </ol>
</nav>
