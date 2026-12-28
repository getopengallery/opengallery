{{-- Themes list: the first colours of a theme's palette (Themes::table()). The cell is a link, so it carries the theme's name for screen readers. --}}
<span class="fi-sr-only">{{ $getRecord()['name'] }}</span>
<div class="og-swatches px-3 py-2" aria-hidden="true">
    @foreach ($getRecord()['swatches'] as $hex)
        <span style="--swatch: {{ $hex }}"></span>
    @endforeach
</div>
