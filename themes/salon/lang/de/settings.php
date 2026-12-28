<?php

/*
 * Das Einstellungsformular des Themes Salon (theme.json), verwendet als
 * __('theme-salon::settings.…').
 */
return [
    'sections' => [
        'colours' => ['label' => 'Farben'],
        'home' => [
            'label' => 'Albenübersicht',
            'description' => 'Das Titelfoto, die Einleitung und der Albumindex unter „/“.',
        ],
        'landing' => [
            'label' => 'Startseite',
            'description' => 'Wird nicht angemeldeten Besuchern gezeigt, solange öffentliche Alben ausgeschaltet sind (Einstellungen → Zugang).',
        ],
        'auth' => ['label' => 'Anmeldung und Registrierung'],
        'header' => ['label' => 'Kopfzeile'],
        'footer' => ['label' => 'Fußzeile'],
        'albums' => ['label' => 'Alben'],
        'custom_css' => [
            'label' => 'Eigenes CSS',
            'description' => 'Wird auf jeder Seite der Website (nicht im Adminbereich) nach den Styles des Themes eingefügt.',
        ],
    ],
    'fields' => [
        'palette' => [
            'label' => 'Palette',
            'help' => 'Legt die Seitenfarben fest, im hellen und im dunklen Modus.',
        ],
        'custom_colors' => [
            'label' => 'Eigene Farben verwenden',
            'help' => 'Überschreibt die Palette für die unten gesetzten Farben.',
        ],
        'heading_font' => [
            'label' => 'Schrift der Überschriften',
            'help' => 'Für Seiten- und Abschnittstitel. Serif nutzt eine Schrift, die schon auf dem Gerät der Besucher ist.',
            'options' => [
                'archivo' => 'Archivo',
                'serif' => 'Serif',
            ],
        ],
        'featured_photo' => [
            'label' => 'Titelfoto',
            'help' => 'Wird auf der ersten Seite des Albumindex in voller Breite unter der Kopfzeile gezeigt. Leer lassen, um das Titelbild des ersten Albums zu verwenden.',
        ],
        'featured_caption' => [
            'label' => 'Bildunterschrift',
            'help' => 'Eine kurze Zeile in der Ecke des Titelfotos, z. B. Ort und Datum.',
        ],
        'intro' => [
            'label' => 'Einleitung',
            'help' => 'Ein paar Sätze zwischen Foto und Albumindex.',
        ],
        'index_columns' => [
            'label' => 'Spalten im Albumindex',
            'help' => 'Auf breiten Bildschirmen. Schmalere Bildschirme nutzen weniger.',
            'options' => [
                'four' => 'Vier',
                'two' => 'Zwei',
                'three' => 'Drei',
                'five' => 'Fünf',
                'six' => 'Sechs',
            ],
        ],
        'titles' => [
            'label' => 'Albumtitel',
            'help' => 'Unter jedem Album gezeigt oder nur, wenn man darauf zeigt.',
            'options' => [
                'always' => 'Immer',
                'on_hover' => 'Bei Berührung',
            ],
        ],
        'column_picker' => [
            'label' => 'Besucher wählen die Spalten',
            'help' => 'Zeigt auf breiten Bildschirmen 2 bis 6 über dem Albumindex. Der Browser merkt sich die Wahl.',
        ],
        'meta_line' => [
            'label' => 'Zeile unter dem Titel',
            'help' => 'Was im Index auf den Albumtitel folgt.',
            'options' => [
                'year' => 'Jahr',
                'place' => 'Ort und Jahr',
                'count' => 'Anzahl der Fotos',
                'none' => 'Nichts',
            ],
        ],
        'landing_layout' => [
            'label' => 'Layout',
            'options' => [
                'text_only' => 'Nur Text',
                'text_and_image' => 'Text und Bild',
                'full_screen_image' => 'Bild im Vollbild',
            ],
        ],
        'landing_heading' => [
            'label' => 'Überschrift',
            'help' => 'Leer lassen, um den Namen der Website zu verwenden.',
        ],
        'landing_text' => ['label' => 'Text'],
        'landing_image' => [
            'label' => 'Foto',
            'help' => '„Text und Bild“ zeigt es ganz neben dem Text. „Bild im Vollbild“ füllt das Fenster damit, wie das Titelfoto.',
        ],
        'landing_show_register' => [
            'label' => '„Konto erstellen“ zeigen (wenn die Registrierung offen ist)',
            'help' => 'Die Kopfzeile verlinkt es bereits.',
        ],
        'auth_layout' => [
            'label' => 'Layout',
            'options' => [
                'centered' => 'Zentriert',
                'beside_a_photo' => 'Neben einem Foto',
                'on_a_photo' => 'Auf einem Foto',
            ],
        ],
        'auth_image' => [
            'label' => 'Foto',
            'help' => 'Für die Layouts mit Foto.',
        ],
        'auth_caption' => [
            'label' => 'Bildunterschrift',
            'help' => 'Optional, z. B. ein Ort und ein Datum.',
        ],
        'header_pages' => ['label' => 'Seiten in der Kopfzeile'],
        'header_mode_toggle' => ['label' => 'Hell/Dunkel-Schalter anzeigen'],
        'footer_text' => [
            'label' => 'Text',
            'help' => 'Eine Zeile neben dem Namen, z. B. was du fotografierst.',
        ],
        'footer_pages' => ['label' => 'Seiten in der Fußzeile'],
        'photo_grid_layout' => [
            'label' => 'Fotolayout',
            'help' => 'Eine Spalte zeigt jedes Foto einzeln. Paare stellt zwei nebeneinander. Ausstellung wechselt große, gepaarte und kleine Fotos ab.',
            'options' => [
                'single' => 'Eine Spalte',
                'pairs' => 'Paare',
                'exhibition' => 'Ausstellung',
            ],
        ],
        'photo_filter' => [
            'label' => 'Fotos in',
            'help' => 'Schwarzweiß gilt für Titelbilder und Fotos auf der Website, nicht für die Großansicht.',
            'options' => [
                'colour' => 'Farbe',
                'black_and_white' => 'Schwarzweiß',
            ],
        ],
        'photo_view' => [
            'label' => 'Fotoansicht',
            'help' => 'Die Wand zeigt jedes Foto auf der Seitenfarbe, wie im Album. Immer dunkel zeigt es auf Schwarz.',
            'options' => [
                'the_wall' => 'Die Wand',
                'always_dark' => 'Immer dunkel',
            ],
        ],
        'custom_css' => [
            'label' => 'CSS',
            'help' => 'Verwende die Farb-Tokens, z. B. color: rgb(var(--og-muted));',
        ],
    ],
    'palettes' => [
        'white' => 'Graue Wand',
        'linen' => 'Leinen',
    ],
];
