{{--
    List / Grid switch at the end of the media table's toolbar
    (App\Filament\Tables\MediaLayoutSwitch). Phones show only the icons.
    The pressed button changes on click; the server's answer (the hidden marker) has the last word.
--}}
<div class="og-segmented og-layout-switch" role="group" aria-label="{{ __('Layout') }}" x-data="{ current: @js($current) }">
    <span hidden wire:key="layout-switch-{{ $current }}" x-init="current = @js($current)"></span>
    @foreach ($layouts as $layout => [$label, $icon])
        <button
            type="button"
            class="og-segmented-btn"
            x-bind:aria-pressed="current === @js($layout) ? 'true' : 'false'"
            aria-pressed="{{ $current === $layout ? 'true' : 'false' }}"
            title="{{ $label }}"
            wire:click="setLayout('{{ $layout }}')"
            x-on:click="current = @js($layout)"
            wire:loading.attr="aria-disabled"
            wire:loading.class="is-busy"
            wire:target="setLayout"
        >
            <x-filament::icon :icon="$icon" class="og-segmented-icon" />
            <span class="og-segmented-text">{{ $label }}</span>
        </button>
    @endforeach
</div>
