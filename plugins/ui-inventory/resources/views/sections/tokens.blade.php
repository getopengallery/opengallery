{{-- The tokens as the shown theme resolves them (palette, custom colours and dark mode included). Values and contrast are read from the page. --}}
@php
    $colours = ['canvas', 'surface', 'ink', 'muted', 'line', 'primary', 'on-primary', 'danger', 'on-danger'];
    $pairs = [['ink', 'canvas'], ['muted', 'canvas'], ['ink', 'surface'], ['muted', 'surface'], ['on-primary', 'primary'], ['on-danger', 'danger'], ['danger', 'canvas'], ['primary', 'canvas'], ['line', 'canvas']];
@endphp

<div class="inv-grid inv-grid-narrow">
    @foreach ($colours as $colour)
        <x-ui-inventory::spec :label="'--og-'.$colour">
            <div class="inv-swatch rounded-og" style="background: rgb(var(--og-{{ $colour }}))"></div>
            <code class="inv-value" data-inv-token="--og-{{ $colour }}"></code>
        </x-ui-inventory::spec>
    @endforeach
</div>

<h3 class="inv-sub">Contrast (WCAG: 4.5 text, 3 large text and UI)</h3>
<div class="inv-grid">
    @foreach ($pairs as [$fg, $bg])
        <div class="inv-pair rounded-og" style="color: rgb(var(--og-{{ $fg }})); background: rgb(var(--og-{{ $bg }}))" data-inv-contrast>
            <span>{{ $fg }} on {{ $bg }}</span><code></code>
        </div>
    @endforeach
</div>

<h3 class="inv-sub">Header scope (.og-header swaps the page tokens for --og-header-*)</h3>
<div class="og-header inv-pair rounded-og bg-canvas text-ink" data-inv-contrast>
    <span>ink on canvas inside .og-header <span class="text-muted">· muted</span></span><code></code>
</div>

<h3 class="inv-sub">Type scale</h3>
<div class="inv-stack">
    <x-ui-inventory::spec label="text-display og-display (landing)"><p class="text-display og-display text-balance">{{ config('app.name') }}</p></x-ui-inventory::spec>
    <x-ui-inventory::spec label="text-heading og-display"><p class="text-heading og-display">{{ \Plugins\UiInventory\Fixtures::LONG_TITLE }}</p></x-ui-inventory::spec>
    <x-ui-inventory::spec label="text-title og-display"><p class="text-title og-display">{{ __('Albums') }} · {{ \Plugins\UiInventory\Fixtures::LONG_WORD }}</p></x-ui-inventory::spec>
    <x-ui-inventory::spec label="text-body"><p class="text-body max-w-2xl">Die Bilder vom Sommerfest zeigen das Kinderprogramm, die Tombola und das Abschlussfeuerwerk über dem Marktplatz. Sie wurden von vielen Helferinnen und Helfern aufgenommen und hier gesammelt.</p></x-ui-inventory::spec>
    <x-ui-inventory::spec label="text-caption text-muted"><p class="text-caption text-muted">{{ trans_choice('{0} Empty|{1} :count photo|[2,*] :count photos', 128) }} · 12.08.2026</p></x-ui-inventory::spec>
    <x-ui-inventory::spec label="text-micro"><p class="text-micro tabular-nums">99+</p></x-ui-inventory::spec>
</div>

<h3 class="inv-sub">Radius and depth</h3>
<div class="inv-grid inv-grid-narrow">
    <x-ui-inventory::spec label="rounded-og (--og-radius)"><div class="inv-box rounded-og"></div></x-ui-inventory::spec>
    <x-ui-inventory::spec label="rounded-og-sm"><div class="inv-box rounded-og-sm"></div></x-ui-inventory::spec>
    <x-ui-inventory::spec label="rounded-full"><div class="inv-box rounded-full"></div></x-ui-inventory::spec>
    <x-ui-inventory::spec label="shadow-og-pop"><div class="inv-box rounded-og bg-canvas shadow-og-pop"></div></x-ui-inventory::spec>
    <x-ui-inventory::spec label="shadow-og-dialog"><div class="inv-box rounded-og bg-canvas shadow-og-dialog"></div></x-ui-inventory::spec>
</div>

<script>
    window.addEventListener('load', () => {
        const parse = (css) => (css.match(/[\d.]+/g) || []).slice(0, 3).map(Number);
        const lum = ([r, g, b]) => {
            const c = [r, g, b].map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; });
            return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
        };
        const ratio = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
        const root = getComputedStyle(document.documentElement);
        document.querySelectorAll('[data-inv-token]').forEach((el) => {
            const value = root.getPropertyValue(el.dataset.invToken).trim();
            const hex = '#' + parse(value).map((v) => v.toString(16).padStart(2, '0')).join('');
            el.textContent = value + ' · ' + hex;
        });
        document.querySelectorAll('[data-inv-contrast]').forEach((el) => {
            const style = getComputedStyle(el);
            const r = ratio(parse(style.color), parse(style.backgroundColor));
            el.querySelector(':scope > code').textContent = r.toFixed(2) + (r >= 4.5 ? ' AA' : r >= 3 ? ' AA large' : ' fails');
        });
    });
</script>
