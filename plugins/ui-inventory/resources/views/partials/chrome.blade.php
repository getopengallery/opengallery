{{--
    The inventory's own frame: labels, grid and the bar. Plain CSS on the theme tokens, because
    Tailwind does not read plugins/ (nothing here may add classes to the gallery's stylesheet).
    html.inv-capture (set by the screenshot script) hides the bar.
--}}
<style>
    .inv-bar { position: sticky; top: 0; z-index: 70; display: flex; flex-wrap: wrap; align-items: center; gap: .375rem 1.25rem; padding: .5rem 1rem;
        font: 12px/1.5 ui-monospace, SFMono-Regular, Menlo, monospace; background: rgb(var(--og-ink)); color: rgb(var(--og-canvas)); }
    .inv-bar a { color: inherit; opacity: .65; text-decoration: none; padding: .125rem .25rem; border-radius: 3px; }
    .inv-bar a:hover, .inv-bar a[aria-current] { opacity: 1; text-decoration: underline; }
    .inv-bar strong { font-weight: 600; margin-inline-end: .25rem; }
    .inv-capture .inv-bar { display: none; }
    .inv-main { padding-block: 2rem 6rem; }
    .inv-section { padding-block: 2.5rem; border-top: 1px dashed rgb(var(--og-line)); }
    .inv-section:first-child { border-top: 0; }
    .inv-heading, .inv-sub, .inv-label { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: rgb(var(--og-muted)); }
    .inv-heading { font-size: 13px; letter-spacing: .06em; text-transform: uppercase; margin-bottom: 1.5rem; }
    .inv-sub { font-size: 12px; margin: 2.5rem 0 1rem; text-transform: uppercase; letter-spacing: .05em; }
    .inv-label { font-size: 11px; line-height: 1.4; margin-bottom: .5rem; overflow-wrap: anywhere; }
    .inv-source { display: block; opacity: .7; text-transform: none; letter-spacing: 0; }
    .inv-grid { display: grid; gap: 1.75rem 2rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); align-items: start; }
    .inv-grid-narrow { grid-template-columns: repeat(auto-fill, minmax(min(100%, 9rem), 1fr)); }
    .inv-stack > * + * { margin-top: 2.5rem; }
    .inv-wide { grid-column: 1 / -1; }
    .inv-row { display: flex; flex-wrap: wrap; gap: 1rem 1.25rem; align-items: flex-end; }
    .inv-row > div { display: flex; flex-direction: column; align-items: flex-start; }
    .inv-swatch { height: 3.5rem; border: 1px solid rgb(var(--og-line)); }
    .inv-value { font: 11px/1.4 ui-monospace, Menlo, monospace; color: rgb(var(--og-muted)); }
    .inv-pair { padding: .75rem 1rem; border: 1px solid rgb(var(--og-line)); display: flex; justify-content: space-between; gap: 1rem; }
    .inv-pair code { font: 11px/1.6 ui-monospace, Menlo, monospace; }
    .inv-box { height: 4rem; border: 1px solid rgb(var(--og-line)); background: rgb(var(--og-surface)); }
    .inv-frame-host { border: 1px dashed rgb(var(--og-line)); }
    .inv-links { display: flex; flex-wrap: wrap; gap: .5rem 1.25rem; font-size: 14px; }
    .inv-narrow { max-width: 22rem; }
</style>
