{{-- Headings, text and links as pages use them. --}}
<div class="inv-grid">
    <x-ui-inventory::spec label="h1 text-heading (page title)" wide>
        <h1 class="text-heading font-semibold">{{ \Plugins\UiInventory\Fixtures::LONG_TITLE }}</h1>
        <p class="mt-1 text-caption tabular-nums text-muted">Oberkirchbach · 12.–14. Aug. 2026 · {{ trans_choice('{0} No photos|{1} :count photo|[2,*] :count photos', 1248) }}</p>
    </x-ui-inventory::spec>

    <x-ui-inventory::spec label="x-section-heading" source="components/section-heading">
        <x-section-heading :title="__('Albums')" :text="__('It may have moved, or the link is wrong.')" />
    </x-ui-inventory::spec>

    <x-ui-inventory::spec label="x-section-heading, long word, no text">
        <x-section-heading :title="\Plugins\UiInventory\Fixtures::LONG_WORD" />
    </x-ui-inventory::spec>

    <x-ui-inventory::spec label=".og-prose (rich page text)" source="resources/css/app.css" wide>
        <div class="og-prose max-w-2xl">
            <p>Willkommen im Fotoarchiv des Vereins. Hier findest du die Bilder unserer Veranstaltungen seit 1998, sortiert nach Jahr und Anlass. <a href="#">Mehr über das Archiv</a>.</p>
            <h2>Wie du Bilder bestellst</h2>
            <p>Schreib uns eine Nachricht mit dem Namen des Albums und der Nummer des Bildes. Abzüge im Format 13 × 18 cm kosten 1,50 €.</p>
            <h3>Rechte an den Bildern</h3>
            <ul><li>Die Bilder dürfen privat verwendet werden.</li><li>Für Veröffentlichungen frag bitte vorher die Fotografin oder den Fotografen.</li></ul>
            <ol><li>Album öffnen</li><li>Bild auswählen</li><li>Nachricht schreiben</li></ol>
            <blockquote>„Ein Bild sagt mehr als tausend Worte.“</blockquote>
        </div>
    </x-ui-inventory::spec>
</div>
