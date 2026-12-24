{{--
    Filter chips above an admin table (App\Filament\Tables\FilterBar). Each
    chip opens a popover (a bottom sheet on phones) whose fields are bound
    straight to the table's live filter state, so the table updates as you
    pick. Filament's own filter panel is hidden for these tables.
--}}
@php
    $activeCount = collect($chips)->where('active', true)->count();
    $hasMore = collect($chips)->contains(fn (array $chip): bool => ! $chip['primary']);
@endphp

<div
    class="og-filter-bar"
    wire:key="og-filter-bar"
    x-data="{
        open: null,
        more: false,
        lazy: @js(collect($chips)->where('lazy', true)->pluck('name')->values()),
        status: {},
        opening: 0,
        /** Below 640px a popover is a bottom sheet, which holds the focus and locks the page. */
        isSheet() {
            return window.matchMedia('(max-width: 39.99rem)').matches
        },
        /** Whether focus moved out of a desktop popover and its chip (a phone sheet holds the focus itself). A click on empty space has no target and is left to the outside click. */
        leftChip(event, el) {
            return ! this.isSheet() && event.relatedTarget !== null && ! el.closest('.og-filter-chip-wrap').contains(event.relatedTarget)
        },
        /** Escape closes the popover and goes back to the chip that opened it, or to More filters if that chip is hidden again. A dialog above the page (a Filament modal) keeps its own Escape. */
        escape(event) {
            if ((this.open === null && ! this.more) || event.target.closest?.('.fi-modal')) return
            const trigger = this.$root.querySelector(`.og-filter-chip[aria-expanded='true']`)
            this.open = null
            this.more = false
            this.$nextTick(() => (trigger?.offsetParent ? trigger : this.$root.querySelector('.og-filter-chip.is-ghost'))?.focus())
        },
        async load(name) {
            if (! this.lazy.includes(name)) return
            const opening = ++this.opening
            const list = this.$root.querySelector(`[data-filter-options='${name}']`)
            list.replaceChildren()
            this.status[name] = 'loading'
            try {
                const html = await $wire.filterOptions(name)
                if (opening !== this.opening) return
                list.innerHTML = html
                this.status[name] = 'ready'
            } catch {
                if (opening === this.opening) this.status[name] = 'failed'
            }
        },
    }"
    x-init="$watch('open', (name) => load(name))"
    x-on:keydown.escape.window="escape($event)"
>
    <div class="og-filter-bar-row" role="group" aria-label="{{ __('Filters') }}">
        @foreach ($chips as $chip)
            @php
                $path = 'tableFilters.'.$chip['name'];
                $visible = $chip['primary'] || $chip['active'];
            @endphp

            <div
                class="og-filter-chip-wrap"
                wire:key="og-filter-chip-{{ $chip['name'] }}"
                @unless ($visible) x-show="open === @js($chip['name'])" x-cloak @endunless
                @if ($chip['kind'] === 'toggle') x-data="{ on: @js($chip['active']) }" @endif
            >
                @if ($chip['kind'] === 'toggle')
                    {{-- Shows the new state at once; the marker hands over what the server rendered. --}}
                    <span hidden wire:key="og-filter-on-{{ $chip['name'] }}-{{ $chip['active'] ? 1 : 0 }}" x-init="on = @js($chip['active'])"></span>
                    <button
                        type="button"
                        class="og-filter-chip @if ($chip['active']) is-active @endif"
                        x-bind:class="{ 'is-active': on }"
                        aria-pressed="{{ $chip['active'] ? 'true' : 'false' }}"
                        x-bind:aria-pressed="on ? 'true' : 'false'"
                        x-on:click="open = null; on = ! on; $wire.$set(@js($path.'.isActive'), on)"
                    >
                        <span x-show="on" @unless ($chip['active']) style="display: none" @endunless><x-filament::icon icon="heroicon-m-check" class="og-filter-chip-icon" /></span>
                        {{ $chip['label'] }}
                    </button>
                @else
                    <button
                        type="button"
                        class="og-filter-chip @if ($chip['active']) is-active @endif"
                        aria-haspopup="dialog"
                        x-bind:aria-expanded="open === @js($chip['name'])"
                        x-on:click="more = false; open = open === @js($chip['name']) ? null : @js($chip['name'])"
                    >
                        <span>{{ $chip['label'] }}@if ($chip['active']):@endif</span>
                        @if ($chip['active'])
                            <span class="og-filter-chip-value">{{ $chip['summary'] }}</span>
                        @else
                            <x-filament::icon icon="heroicon-m-chevron-down" class="og-filter-chip-icon" />
                        @endif
                    </button>
                @endif

                @if ($chip['active'] && $chip['kind'] !== 'toggle')
                    <button
                        type="button"
                        class="og-filter-chip-remove"
                        aria-label="{{ __('Remove filter :name', ['name' => $chip['label']]) }}"
                        x-on:click="open = null"
                        wire:click="removeTableFilter(@js($chip['name']))"
                    >
                        <x-filament::icon icon="heroicon-m-x-mark" class="og-filter-chip-icon" />
                    </button>
                @endif

                @if ($chip['kind'] !== 'toggle')
                    <div class="og-filter-backdrop" x-show="open === @js($chip['name'])" x-cloak x-on:click="open = null"></div>

                    <div
                        class="og-filter-popover"
                        role="dialog"
                        aria-label="{{ $chip['label'] }}"
                        x-bind:aria-modal="open === @js($chip['name']) && isSheet() ? 'true' : null"
                        x-trap.noscroll="open === @js($chip['name']) && isSheet()"
                        x-show="open === @js($chip['name'])"
                        x-cloak
                        x-on:click.outside="if (open === @js($chip['name']) && ! $event.target.closest('.og-filter-more-menu')) open = null"
                        x-on:focusout="if (open === @js($chip['name']) && leftChip($event, $el)) open = null"
                        x-data="{ q: '' }"
                    >
                        <div class="og-filter-popover-header">
                            <span class="og-filter-popover-title">{{ $chip['label'] }}</span>
                            @if ($chip['active'])
                                <button type="button" class="og-filter-link" wire:click="removeTableFilter(@js($chip['name']))">{{ __('Clear') }}</button>
                            @endif
                            <x-filament::icon-button icon="heroicon-m-x-mark" color="gray" class="og-filter-close" :label="__('Close')" x-on:click="open = null" />
                        </div>

                        <div class="og-filter-popover-body">
                            @switch($chip['kind'])
                                @case('select')
                                    @if ($chip['searchable'])
                                        {{-- The same search field as the table toolbar's. --}}
                                        <x-filament::input.wrapper
                                            class="og-filter-search"
                                            inline-prefix
                                            prefix-icon="heroicon-m-magnifying-glass"
                                        >
                                            <x-filament::input
                                                type="text"
                                                autocomplete="off"
                                                inline-prefix
                                                placeholder="{{ __('Search :name', ['name' => $chip['label']]) }}"
                                                aria-label="{{ __('Search :name', ['name' => $chip['label']]) }}"
                                                x-model="q"
                                                x-effect="if (open === {{ \Illuminate\Support\Js::from($chip['name']) }}) $nextTick(() => $el.focus())"
                                            />
                                        </x-filament::input.wrapper>
                                    @endif

                                    @if ($chip['lazy'])
                                        {{--
                                            Loaded anew each time the chip is opened. Not with x-html: the fields
                                            inside would make it replace the list on every change they cause.
                                        --}}
                                        <div class="og-filter-empty" role="status" x-show="status[@js($chip['name'])] !== 'ready'">
                                            <p x-show="status[@js($chip['name'])] !== 'failed'">{{ __('Loading choices…') }}</p>
                                            <p x-show="status[@js($chip['name'])] === 'failed'" x-cloak>{{ __('The choices could not be loaded. Close this and open it again.') }}</p>
                                        </div>
                                        <div class="og-filter-lazy" wire:ignore data-filter-options="{{ $chip['name'] }}"></div>
                                    @else
                                        @include('filament.tables.filter-options')
                                    @endif
                                    @break

                                @case('date')
                                    @php
                                        $activePreset = collect($chip['presets'])->keys()->first(fn ($key) => ($chip['state']['from'] ?? null) === $chip['presets'][$key]['from'] && ($chip['state']['until'] ?? null) === $chip['presets'][$key]['until']);
                                    @endphp
                                    <div class="og-filter-presets" x-data="{ preset: @js($activePreset) }">
                                        {{-- The pressed pill changes at once; the marker hands over what the server rendered. --}}
                                        <span hidden wire:key="og-filter-preset-{{ $chip['name'] }}-{{ $activePreset }}" x-init="preset = @js($activePreset)"></span>
                                        @foreach ($chip['presets'] as $key => $preset)
                                            <button
                                                type="button"
                                                class="og-filter-pill @if ($key === $activePreset) is-active @endif"
                                                x-bind:class="{ 'is-active': preset === @js($key) }"
                                                aria-pressed="{{ $key === $activePreset ? 'true' : 'false' }}"
                                                x-bind:aria-pressed="preset === @js($key) ? 'true' : 'false'"
                                                x-on:click="preset = @js($key); $wire.$set(@js($path.'.from'), @js($preset['from']), false); $wire.$set(@js($path.'.until'), @js($preset['until']))"
                                            >{{ $preset['label'] }}</button>
                                        @endforeach
                                    </div>

                                    <div class="og-filter-dates">
                                        <label class="og-filter-field">
                                            <span>{{ __('From') }}</span>
                                            <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="{{ $path }}.from" /></x-filament::input.wrapper>
                                        </label>
                                        <label class="og-filter-field">
                                            <span>{{ __('To') }}</span>
                                            <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="{{ $path }}.until" /></x-filament::input.wrapper>
                                        </label>
                                    </div>
                                    @break

                                @case('text')
                                    <label class="og-filter-field">
                                        <span>{{ __(':label contains', ['label' => $chip['label']]) }}</span>
                                        <x-filament::input.wrapper>
                                            <x-filament::input
                                                type="text"
                                                wire:model.live.debounce.400ms="{{ $path }}.value"
                                                x-effect="if (open === {{ \Illuminate\Support\Js::from($chip['name']) }}) $nextTick(() => $el.focus())"
                                            />
                                        </x-filament::input.wrapper>
                                    </label>
                                    @break
                            @endswitch
                        </div>

                        <div class="og-filter-popover-footer">
                            <button type="button" class="og-filter-done" x-on:click="open = null">
                                @if ($resultCount !== null)
                                    {{ trans_choice('Show :count result|Show :count results', $resultCount, ['count' => \Illuminate\Support\Number::format($resultCount)]) }}
                                @else
                                    {{ __('Done') }}
                                @endif
                            </button>
                        </div>
                    </div>
                @endif
            </div>
        @endforeach

        @if ($hasMore)
            <div class="og-filter-chip-wrap">
                <button
                    type="button"
                    class="og-filter-chip is-ghost"
                    aria-haspopup="dialog"
                    x-bind:aria-expanded="more"
                    x-on:click="open = null; more = ! more"
                >
                    <x-filament::icon icon="heroicon-m-plus" class="og-filter-chip-icon" />
                    {{ __('More filters') }}
                </button>

                <div class="og-filter-backdrop" x-show="more" x-cloak x-on:click="more = false"></div>

                <div
                    class="og-filter-popover og-filter-more-menu"
                    role="dialog"
                    aria-label="{{ __('More filters') }}"
                    x-bind:aria-modal="more && isSheet() ? 'true' : null"
                    x-trap.noscroll="more && isSheet()"
                    x-show="more"
                    x-cloak
                    x-on:click.outside="more = false"
                    x-on:focusout="if (more && leftChip($event, $el)) more = false"
                >
                    <div class="og-filter-popover-header">
                        <span class="og-filter-popover-title">{{ __('More filters') }}</span>
                        <x-filament::icon-button icon="heroicon-m-x-mark" color="gray" class="og-filter-close" :label="__('Close')" x-on:click="more = false" />
                    </div>
                    <div class="og-filter-options">
                        @foreach ($chips as $chip)
                            @continue($chip['primary'])
                            <button
                                type="button"
                                class="og-filter-option"
                                @if ($chip['kind'] === 'toggle')
                                    x-on:click.stop="more = false; $wire.$set(@js('tableFilters.'.$chip['name'].'.isActive'), {{ $chip['active'] ? 'false' : 'true' }})"
                                @else
                                    x-on:click.stop="more = false; open = @js($chip['name'])"
                                @endif
                            >
                                <span class="og-filter-option-label">{{ $chip['label'] }}</span>
                                @if ($chip['active'])
                                    <x-filament::icon icon="heroicon-m-check" class="og-filter-chip-icon" />
                                @endif
                            </button>
                        @endforeach
                    </div>
                    <div class="og-filter-popover-footer">
                        <button type="button" class="og-filter-done" x-on:click="more = false">{{ __('Done') }}</button>
                    </div>
                </div>
            </div>
        @endif

        @if ($activeCount > 0)
            <div class="og-filter-summary">
                @if ($resultCount !== null)
                    <span>{{ trans_choice(':count result|:count results', $resultCount, ['count' => \Illuminate\Support\Number::format($resultCount)]) }}</span>
                @endif
                <button type="button" class="og-filter-link" wire:click="removeTableFilters">
                    {{ __('Reset all') }}
                </button>
            </div>
        @endif
    </div>
</div>
