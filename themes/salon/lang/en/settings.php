<?php

/*
 * The Salon theme's settings form (theme.json), used as
 * __('theme-salon::settings.…').
 */
return [
    'sections' => [
        'colours' => ['label' => 'Colours'],
        'home' => [
            'label' => 'Home page',
            'description' => 'The featured photograph, the introduction and the album index at "/".',
        ],
        'landing' => [
            'label' => 'Landing page',
            'description' => 'Shown to visitors who are not logged in while public albums are turned off (Settings → Access).',
        ],
        'auth' => ['label' => 'Login and registration'],
        'header' => ['label' => 'Header'],
        'footer' => ['label' => 'Footer'],
        'albums' => ['label' => 'Albums'],
        'custom_css' => [
            'label' => 'Custom CSS',
            'description' => 'Added after the theme\'s styles on every page of the site (not the admin).',
        ],
    ],
    'fields' => [
        'palette' => [
            'label' => 'Palette',
            'help' => 'Sets the page colours, in light and dark mode.',
        ],
        'custom_colors' => [
            'label' => 'Use my own colours',
            'help' => 'Overrides the palette for the colours you set below.',
        ],
        'heading_font' => [
            'label' => 'Heading typeface',
            'help' => 'For page and section titles. Serif uses a font already on the visitor\'s device.',
            'options' => [
                'archivo' => 'Archivo',
                'serif' => 'Serif',
            ],
        ],
        'featured_photo' => [
            'label' => 'Featured photograph',
            'help' => 'Shown full width under the header on the first page of the album index. Leave empty to use the cover of the first album.',
        ],
        'featured_caption' => [
            'label' => 'Caption',
            'help' => 'A short line in the corner of the featured photograph, e.g. a place and a date.',
        ],
        'intro' => [
            'label' => 'Introduction',
            'help' => 'A few sentences between the photograph and the album index.',
        ],
        'index_columns' => [
            'label' => 'Columns in the album index',
            'help' => 'On wide screens. Narrower screens use fewer.',
            'options' => [
                'four' => 'Four',
                'two' => 'Two',
                'three' => 'Three',
                'five' => 'Five',
                'six' => 'Six',
            ],
        ],
        'titles' => [
            'label' => 'Album titles',
            'help' => 'Shown under every album, or only when it is pointed at.',
            'options' => [
                'always' => 'Always',
                'on_hover' => 'On hover',
            ],
        ],
        'column_picker' => [
            'label' => 'Let visitors choose the columns',
            'help' => 'Shows 2 to 6 above the album index on wide screens. The browser remembers the choice.',
        ],
        'meta_line' => [
            'label' => 'Line under the title',
            'help' => 'What follows the album title in the index.',
            'options' => [
                'year' => 'Year',
                'place' => 'Place and year',
                'count' => 'Number of photos',
                'none' => 'Nothing',
            ],
        ],
        'landing_layout' => [
            'label' => 'Layout',
            'options' => [
                'text_only' => 'Text only',
                'text_and_image' => 'Text and image',
                'full_screen_image' => 'Full-screen image',
            ],
        ],
        'landing_heading' => [
            'label' => 'Heading',
            'help' => 'Leave empty to use the site name.',
        ],
        'landing_text' => ['label' => 'Text'],
        'landing_image' => [
            'label' => 'Photograph',
            'help' => '"Text and image" shows it whole beside the text. "Full-screen image" fills the window with it, like the featured photograph.',
        ],
        'landing_show_register' => [
            'label' => 'Show "Create account" (when registration is open)',
            'help' => 'The header already links to it.',
        ],
        'auth_layout' => [
            'label' => 'Layout',
            'options' => [
                'centered' => 'Centered',
                'beside_a_photo' => 'Beside a photograph',
                'on_a_photo' => 'On a photograph',
            ],
        ],
        'auth_image' => [
            'label' => 'Photograph',
            'help' => 'Used by the layouts with a photograph.',
        ],
        'auth_caption' => [
            'label' => 'Caption',
            'help' => 'Optional, e.g. a place and a date.',
        ],
        'header_pages' => ['label' => 'Pages in the header'],
        'header_mode_toggle' => ['label' => 'Show the light/dark switch'],
        'footer_text' => [
            'label' => 'Text',
            'help' => 'A line next to the name, e.g. what you photograph.',
        ],
        'footer_pages' => ['label' => 'Pages in the footer'],
        'photo_grid_layout' => [
            'label' => 'Photo layout',
            'help' => 'One column shows each photograph on its own. Pairs puts two side by side. Exhibition alternates large, paired and small photographs.',
            'options' => [
                'single' => 'One column',
                'pairs' => 'Pairs',
                'exhibition' => 'Exhibition',
            ],
        ],
        'photo_filter' => [
            'label' => 'Photographs in',
            'help' => 'Black and white applies to covers and photographs on the site, not to the full-size view.',
            'options' => [
                'colour' => 'Colour',
                'black_and_white' => 'Black and white',
            ],
        ],
        'photo_view' => [
            'label' => 'Photo view',
            'help' => 'The wall shows each photograph on the page colour, as in the album. Always dark shows it on black.',
            'options' => [
                'the_wall' => 'The wall',
                'always_dark' => 'Always dark',
            ],
        ],
        'custom_css' => [
            'label' => 'CSS',
            'help' => 'Use the colour tokens, e.g. color: rgb(var(--og-muted));',
        ],
    ],
    'palettes' => [
        'white' => 'Grey wall',
        'linen' => 'Linen',
    ],
];
