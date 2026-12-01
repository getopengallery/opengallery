{{--
    The options of a select chip ($chip, App\Filament\Tables\FilterBar), inside
    the popover's Alpine scope (q: the search). Rendered with the bar, or for
    relationship filters when the chip is opened (LoadsFilterOptions).
--}}
@php
    $path = 'tableFilters.'.$chip['name'];
@endphp

<div class="og-filter-options">
    @unless ($chip['multiple'])
        <label class="og-filter-option" x-show="q === ''">
            <input type="radio" name="og-filter-{{ $chip['name'] }}" value="" x-bind:checked="String($wire.get(@js($path.'.value')) ?? '') === ''" x-on:change="$wire.$set(@js($path.'.value'), null)">
            <span class="og-filter-option-label">{{ __('All') }}</span>
        </label>
    @endunless

    @forelse ($chip['options'] as $value => $option)
        <label
            class="og-filter-option"
            wire:key="og-filter-{{ $chip['name'] }}-{{ $value }}"
            x-show="q === '' || @js(mb_strtolower($option['label'])).includes(q.toLowerCase())"
        >
            @if ($chip['multiple'])
                <input type="checkbox" value="{{ $value }}" wire:model.live="{{ $path }}.values">
            @else
                <input type="radio" name="og-filter-{{ $chip['name'] }}" value="{{ $value }}" x-bind:checked="String($wire.get(@js($path.'.value')) ?? '') === @js((string) $value)" x-on:change="$wire.$set(@js($path.'.value'), @js((string) $value))">
            @endif
            <span class="og-filter-option-label">{{ $option['label'] }}</span>
            @if ($option['count'] !== null)
                <span class="og-filter-option-count">{{ \Illuminate\Support\Number::format($option['count']) }}</span>
            @endif
        </label>
    @empty
        <p class="og-filter-empty">{{ __('Nothing to choose yet.') }}</p>
    @endforelse

    @if ($chip['searchable'] && $chip['options'] !== [])
        <p
            class="og-filter-empty"
            x-show="q !== '' && ! @js(collect($chip['options'])->map(fn (array $option): string => mb_strtolower($option['label']))->values()).some((label) => label.includes(q.toLowerCase()))"
            x-cloak
        >{{ __('No matches.') }}</p>
    @endif
</div>

@if ($chip['limited'])
    <p class="og-filter-empty">{{ __('Only the :count most used are listed.', ['count' => \App\Filament\Tables\FilterBar::OPTION_LIMIT]) }}</p>
@endif
