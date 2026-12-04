{{--
    Unnamed / People at the end of the table toolbar, built like the media
    library's List / Grid switch (filament.tables.layout-switch) so it takes the
    same styles. Phones show only the icons and counts.
--}}
<div class="og-segmented og-layout-switch" role="group" aria-label="{{ __('face-tagging::faces.faces') }}">
    @foreach ($tabs as $tab => [$label, $icon, $count])
        <button
            type="button"
            class="og-segmented-btn"
            aria-pressed="{{ $current === $tab ? 'true' : 'false' }}"
            title="{{ $label }}"
            wire:click="setTab(@js($tab))"
            wire:loading.attr="disabled"
            wire:target="setTab"
        >
            <x-filament::icon :icon="$icon" class="og-segmented-icon" />
            <span class="og-segmented-text">{{ $label }}</span>
            <span class="og-muted">{{ $count }}</span>
        </button>
    @endforeach
</div>
