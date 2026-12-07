<?php

/*
 * Das Einstellungsformular des Themes Salon (theme.json), verwendet als
 * __('theme-salon::settings.…').
 */
return [
    'sections' => [
        'colours' => ['label' => 'Farben'],
        'home' => [
            'label' => 'Startseite',
            'description' => 'Das Titelfoto, die Einleitung und der Albumindex unter „/“.',
        ],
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
        'header_pages' => ['label' => 'Seiten in der Kopfzeile'],
        'header_mode_toggle' => ['label' => 'Hell/Dunkel-Schalter anzeigen'],
        'footer_text' => [
            'label' => 'Text',
            'help' => 'Eine Zeile neben dem Namen, z. B. was du fotografierst.',
        ],
        'footer_pages' => ['label' => 'Seiten in der Fußzeile'],
        'photo_grid_layout' => [
            'label' => 'Fotolayout',
            'help' => 'Eine Spalte zeigt jedes Foto einzeln. Paare stellt zwei nebeneinander.',
            'options' => [
                'single' => 'Eine Spalte',
                'pairs' => 'Paare',
            ],
        ],
        'custom_css' => [
            'label' => 'CSS',
            'help' => 'Verwende die Farb-Tokens, z. B. color: rgb(var(--og-muted));',
        ],
    ],
    'palettes' => [
        'white' => 'Weiß',
        'linen' => 'Leinen',
    ],
];
