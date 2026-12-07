<?php

/*
 * Das Einstellungsformular des Themes Sammelalbum 2 (theme.json), verwendet als
 * __('theme-scrapbook-2::settings.…').
 */
return [
    'sections' => [
        'colours' => ['label' => 'Farben und Papier'],
        'look' => [
            'label' => 'Aussehen',
            'description' => 'Wie schief, beklebt und abgegriffen die Abzüge wirken. Gerade und ohne Klebeband ist am ruhigsten.',
        ],
        'header' => ['label' => 'Kopfzeile'],
        'footer' => ['label' => 'Fußzeile'],
        'albums' => ['label' => 'Alben'],
        'landing' => [
            'label' => 'Startseite',
            'description' => 'Wird nicht angemeldeten Besuchern gezeigt, solange öffentliche Alben ausgeschaltet sind (Einstellungen → Zugang).',
        ],
        'auth' => ['label' => 'Anmeldung und Registrierung'],
        'custom_css' => [
            'label' => 'Eigenes CSS',
            'description' => 'Wird auf jeder Seite der Website (nicht im Adminbereich) nach den Styles des Themes eingefügt.',
        ],
    ],
    'fields' => [
        'palette' => [
            'label' => 'Klebebandfarben',
            'help' => 'Legt die Farben von Klebeband und Textmarker fest, im hellen und im dunklen Modus.',
        ],
        'custom_colors' => [
            'label' => 'Eigene Farben verwenden',
            'help' => 'Überschreibt die Palette für die unten gesetzten Farben. Die Klebebandfarben kommen immer aus der Palette.',
        ],
        'paper' => [
            'label' => 'Papier',
            'options' => [
                'dots' => 'Gepunktet',
                'grid' => 'Kariert',
                'plain' => 'Glatt',
            ],
        ],
        'tilt' => [
            'label' => 'Schräglage',
            'help' => 'Wie schief die Abzüge liegen. Sie richten sich auf, wenn man darauf zeigt.',
            'options' => [
                'natural' => 'Natürlich',
                'straight' => 'Gerade',
                'gentle' => 'Leicht',
                'playful' => 'Verspielt',
            ],
        ],
        'tape' => [
            'label' => 'Washi-Tape',
            'help' => 'Die Streifen, die die Abzüge festhalten.',
            'options' => [
                'taped' => 'Aufgeklebt',
                'untaped' => 'Ohne Klebeband',
            ],
        ],
        'aged' => [
            'label' => 'Alter der Fotos',
            'help' => 'Gibt den Fotos einen Hauch Sepia.',
            'options' => [
                'fresh' => 'Frisch',
                'faded' => 'Verblasst',
                'old' => 'Alt',
            ],
        ],
        'header_pages' => ['label' => 'Seiten in der Kopfzeile'],
        'header_mode_toggle' => ['label' => 'Hell/Dunkel-Schalter anzeigen'],
        'header_sticky' => ['label' => 'Kopfzeile beim Scrollen sichtbar lassen'],
        'footer_text' => [
            'label' => 'Text',
            'help' => 'Leer lassen für den Standardtext des Themes.',
        ],
        'footer_pages' => ['label' => 'Seiten in der Fußzeile'],
        'handwriting' => [
            'label' => 'Beschriftung',
            'help' => 'Albumtitel auf den Abzügen, mit Stift geschrieben oder in der normalen Schrift.',
            'options' => [
                'handwritten' => 'Handschrift',
                'printed' => 'Normale Schrift',
            ],
        ],
        'latest_album' => [
            'label' => 'Neuestes Album zuerst zeigen',
            'help' => 'Beginnt die erste Albumseite unter "/" mit dem neuesten Album als Doppelseite, mit Beschreibung und einigen seiner Fotos.',
        ],
        'photo_grid_layout' => [
            'label' => 'Fotolayout',
            'help' => 'Stapel behält die Form jedes Fotos in dichten Spalten. Polaroid-Wand zeigt Abzüge mit ihren Titeln.',
            'options' => [
                'pile' => 'Stapel',
                'polaroids' => 'Polaroid-Wand',
            ],
        ],
        'landing_heading' => [
            'label' => 'Überschrift',
            'help' => 'Leer lassen, um den Namen der Website zu verwenden.',
        ],
        'landing_text' => ['label' => 'Text'],
        'landing_image' => [
            'label' => 'Bild',
            'help' => 'Wird neben dem Text in die Collage geklebt.',
        ],
        'landing_show_register' => ['label' => '„Konto erstellen“ anzeigen (wenn die Registrierung offen ist)'],
        'auth_caption' => [
            'label' => 'Notiz unter dem Formular',
            'help' => 'Leer lassen für die Notiz des Themes.',
        ],
        'custom_css' => [
            'label' => 'CSS',
            'help' => 'Verwende die Farb-Tokens, z. B. color: rgb(var(--og-pop-1));',
        ],
    ],
    'palettes' => [
        'sunny' => 'Sonnig',
        'sea' => 'Meer',
        'kraft' => 'Packpapier',
    ],
];
