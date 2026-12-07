<?php

/*
 * The Scrapbook 2 theme's settings form (theme.json), used as
 * __('theme-scrapbook-2::settings.…').
 */
return [
    'sections' => [
        'colours' => ['label' => 'Colours and paper'],
        'look' => [
            'label' => 'Look',
            'description' => 'How crooked, taped and worn the prints are. Straight and untaped is the calmest.',
        ],
        'header' => ['label' => 'Header'],
        'footer' => ['label' => 'Footer'],
        'albums' => ['label' => 'Albums'],
        'landing' => [
            'label' => 'Landing page',
            'description' => 'Shown to visitors who are not logged in while public albums are turned off (Settings → Access).',
        ],
        'auth' => ['label' => 'Login and registration'],
        'custom_css' => [
            'label' => 'Custom CSS',
            'description' => 'Added after the theme\'s styles on every page of the site (not the admin).',
        ],
    ],
    'fields' => [
        'palette' => [
            'label' => 'Tape colours',
            'help' => 'Sets the colours of the tape and the highlighter, in light and dark mode.',
        ],
        'custom_colors' => [
            'label' => 'Use my own colours',
            'help' => 'Overrides the palette for the colours you set below. Tape colours always come from the palette.',
        ],
        'paper' => [
            'label' => 'Paper',
            'options' => [
                'dots' => 'Dotted',
                'grid' => 'Grid paper',
                'plain' => 'Plain',
            ],
        ],
        'tilt' => [
            'label' => 'Tilt',
            'help' => 'How crooked prints sit. They straighten up when pointed at.',
            'options' => [
                'natural' => 'Natural',
                'straight' => 'Straight',
                'gentle' => 'Gentle',
                'playful' => 'Playful',
            ],
        ],
        'tape' => [
            'label' => 'Washi tape',
            'help' => 'The strips that hold the prints in place.',
            'options' => [
                'taped' => 'Taped',
                'untaped' => 'No tape',
            ],
        ],
        'aged' => [
            'label' => 'Age of the photos',
            'help' => 'Warms the photos with a touch of sepia.',
            'options' => [
                'fresh' => 'Fresh',
                'faded' => 'Faded',
                'old' => 'Old',
            ],
        ],
        'header_pages' => ['label' => 'Pages in the header'],
        'header_mode_toggle' => ['label' => 'Show the light/dark switch'],
        'header_sticky' => ['label' => 'Keep the header visible while scrolling'],
        'footer_text' => [
            'label' => 'Text',
            'help' => 'Leave empty for the theme\'s own line.',
        ],
        'footer_pages' => ['label' => 'Pages in the footer'],
        'handwriting' => [
            'label' => 'Captions',
            'help' => 'Album titles on the prints, handwritten in pen or in the regular font.',
            'options' => [
                'handwritten' => 'Handwritten',
                'printed' => 'Regular font',
            ],
        ],
        'latest_album' => [
            'label' => 'Show the newest album first',
            'help' => 'Opens the first page of albums at "/" with the newest album as a scrapbook spread, with its description and a few of its photos.',
        ],
        'photo_grid_layout' => [
            'label' => 'Photo layout',
            'help' => 'Pile keeps each photo\'s shape in crowded columns. Polaroid wall shows prints with their titles.',
            'options' => [
                'pile' => 'Pile',
                'polaroids' => 'Polaroid wall',
            ],
        ],
        'landing_heading' => [
            'label' => 'Heading',
            'help' => 'Leave empty to use the site name.',
        ],
        'landing_text' => ['label' => 'Text'],
        'landing_image' => [
            'label' => 'Image',
            'help' => 'Taped into the collage next to the text.',
        ],
        'landing_show_register' => ['label' => 'Show "Create account" (when registration is open)'],
        'auth_caption' => [
            'label' => 'Note under the form',
            'help' => 'Leave empty for the theme\'s own note.',
        ],
        'custom_css' => [
            'label' => 'CSS',
            'help' => 'Use the colour tokens, e.g. color: rgb(var(--og-pop-1));',
        ],
    ],
    'palettes' => [
        'sunny' => 'Sunny',
        'sea' => 'Sea',
        'kraft' => 'Kraft paper',
    ],
];
