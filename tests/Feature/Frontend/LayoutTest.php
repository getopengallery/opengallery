<?php

use App\Enums\CollaboratorRole;
use App\Enums\Role;
use App\Enums\Visibility;
use App\Extensions\ThemeManager;
use App\Models\Album;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

describe('the account menu in the header', function () {
    it('offers the admin under Profile in the account menu, not among the header links', function () {
        $admin = tap(User::factory()->create(['name' => 'Ada Lovelace']))->assignRole(Role::Admin->value);

        $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();

        // The phone menu shows who is signed in: avatar (initials here) and name above Profile.
        $menu = Str::betweenFirst($html, 'id="site-menu"', '</nav>');
        expect($menu)->toContain('og-avatar', '>AL<')
            ->and(strpos($menu, 'Ada Lovelace'))->toBeInt()->toBeLessThan(strpos($menu, '>Profile</a>'));

        // Desktop account menu and mobile menu: Profile, then Admin, then Log out.
        expect(substr_count($html, '>Admin</a>'))->toBe(2)
            ->and(strpos($html, '>Profile</a>'))->toBeLessThan(strpos($html, '>Admin</a>'))
            ->and(strpos($html, '>Admin</a>'))->toBeLessThan(strpos($html, 'Log out'))
            // The button of the account menu tells whether it is open.
            ->and($html)->toContain('<button type="button" aria-expanded="false" :aria-expanded="open"');
    });

    it('offers the admin only to members who may open it, also through a role on an album', function () {
        $member = tap(User::factory()->create())->assignRole(Role::User->value);
        $album = Album::factory()->visibility(Visibility::Public)->create();
        $collaborator = addCollaborator($album, CollaboratorRole::Contributor);

        $this->actingAs($member)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Profile')
            ->assertDontSee(url('/admin'), false);
        $this->actingAs($collaborator)->get(route('home'))->assertSee(url('/admin'), false);
    });

    it('shows the unread count on the bell in the site header', function () {
        $grace = User::factory()->create();
        sharedCamp($grace);
        sharedCamp($grace);

        $this->actingAs($grace)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Notifications, 2 unread');
    });
});

describe('the site name and look', function () {
    it('uses the configured site name across the site and adds custom CSS without letting it break out of its style tag', function () {
        applySiteSettings([SiteSettings::NAME => 'Scout Troop 7']);
        themeOptions(['custom_css' => 'h1 { letter-spacing: 0 } </style><script>alert(1)</script>']);

        $this->get(route('login'))
            ->assertSee('Scout Troop 7')
            ->assertSee('h1 { letter-spacing: 0 }', false)
            ->assertDontSee('</style><script>', false);
    });

    it('applies the chosen palette, and custom colours only while they are turned on', function () {
        themeOptions(['palette' => 'moss', 'custom_colors' => false, 'colors' => ['light' => ['primary' => '#FF0000']], 'radius' => '14px']);
        $css = app(ThemeManager::class)->cssVariables();

        expect($css)->toContain('--og-primary: 63 90 60;', '--og-radius: 14px;', ':root.dark { ')
            ->not->toContain('255 0 0');

        themeOptions(['palette' => 'moss', 'custom_colors' => true, 'colors' => ['light' => ['primary' => '#FF0000'], 'dark' => ['primary' => '']]]);

        expect(app(ThemeManager::class)->cssVariables())->toContain('--og-primary: 255 0 0;');
    });

    it('picks the tick on a custom mark from the ink or the canvas, whichever reads better, in both modes', function (string $lightMark, ?string $darkMark, string $light, string $dark) {
        themeOptions(['custom_colors' => true, 'colors' => ['light' => ['mark' => $lightMark], 'dark' => ['mark' => $darkMark ?? '']]]);

        [$lightVariables, $darkVariables] = app(ThemeManager::class)->resolvedVariables();

        expect($lightVariables['--og-on-mark'])->toBe($light)
            ->and($darkVariables['--og-on-mark'])->toBe($dark);
    })->with([
        'a light mark gets the ink' => ['#F5D90A', '#7A1F5C', '#1B1D1F', '#E8EAEC'],
        'a dark mark gets the canvas' => ['#7A1F5C', '#F5D90A', '#EEF0F0', '#1E2124'],
        'dark without a mark of its own keeps the theme\'s coral' => ['#7A1F5C', null, '#EEF0F0', '#1E2124'],
    ]);

    it('keeps the theme\'s own tick colour without a custom mark, or while custom colours are off', function (array $options) {
        themeOptions($options);

        [$light, $dark] = app(ThemeManager::class)->resolvedVariables();

        expect($light['--og-on-mark'])->toBe('#FFFFFF')
            ->and($dark['--og-on-mark'])->toBe('#1E2124');
    })->with([
        'no mark chosen' => [['custom_colors' => true, 'colors' => ['light' => ['primary' => '#FF0000']]]],
        'custom colours off' => [['custom_colors' => false, 'colors' => ['light' => ['mark' => '#F5D90A'], 'dark' => ['mark' => '#7A1F5C']]]],
    ]);

    it('derives the header colours from the picked colours, per mode', function (array $colors, array $light, array $dark) {
        themeOptions(['custom_colors' => true, 'colors' => $colors]);

        [$lightVariables, $darkVariables] = app(ThemeManager::class)->resolvedVariables();

        expect(array_intersect_key($lightVariables, $light))->toBe($light)
            ->and(array_intersect_key($darkVariables, $dark))->toBe($dark);
    })->with([
        'a dark background alone gets the page canvas as text, and surface and secondary text follow' => [
            ['light' => ['header-canvas' => '#0B1F3A']],
            ['--og-header-surface' => '#0B1F3A', '--og-header-ink' => '#EEF0F0', '--og-header-muted' => '#EEF0F0'],
            [],
        ],
        'a light background alone gets the page ink' => [
            ['light' => ['header-canvas' => '#F5D90A']],
            ['--og-header-surface' => '#F5D90A', '--og-header-ink' => '#1B1D1F', '--og-header-muted' => '#1B1D1F'],
            [],
        ],
        'a picked text, surface and secondary text win' => [
            ['light' => ['header-canvas' => '#0B1F3A', 'header-surface' => '#123456', 'header-ink' => '#FFD700', 'header-muted' => '#AABBCC']],
            ['--og-header-surface' => '#123456', '--og-header-ink' => '#FFD700', '--og-header-muted' => '#AABBCC'],
            [],
        ],
        'a picked text alone becomes the secondary text' => [
            ['light' => ['header-ink' => '#FFD700']],
            ['--og-header-ink' => '#FFD700', '--og-header-muted' => '#FFD700'],
            [],
        ],
        'a dark-mode pick leaves light mode alone and contrasts against the dark page colours' => [
            ['dark' => ['header-canvas' => '#F5D90A']],
            [],
            ['--og-header-surface' => '#F5D90A', '--og-header-ink' => '#1E2124', '--og-header-muted' => '#1E2124'],
        ],
    ]);

    it('leaves the header colours alone without a header pick or while custom colours are off', function (array $options) {
        themeOptions(['palette' => 'exp', ...$options]);

        [$light] = app(ThemeManager::class)->resolvedVariables();

        expect($light['--og-header-canvas'])->toBe('#FF5C35')
            ->and($light['--og-header-surface'])->toBe('#FF7A57')
            ->and($light['--og-header-ink'])->toBe('#221512')
            ->and($light['--og-header-muted'])->toBe('#3D1A10');
    })->with([
        'no header colour picked' => [['custom_colors' => true, 'colors' => ['light' => ['primary' => '#FF0000']]]],
        'custom colours off' => [['custom_colors' => false, 'colors' => ['light' => ['header-canvas' => '#0B1F3A', 'header-ink' => '#FFD700']]]],
    ]);

    it('lets a palette set corners and typeface until the owner picks their own, and keeps the header in view unless turned off', function () {
        $this->get(route('home'))->assertSee('sticky top-0', false);

        themeOptions(['palette' => 'neutral']);
        expect(app(ThemeManager::class)->cssVariables())->toContain('--og-radius: 6px;', "--og-font-sans: 'Hanken Grotesk Variable';")
            ->not->toContain('--og-header-canvas'); // header follows the page colours

        themeOptions(['palette' => 'exp']);
        expect(app(ThemeManager::class)->cssVariables())->toContain('--og-primary: 255 92 53;', '--og-radius: 14px;', '--og-font-sans: ui-serif, Georgia, serif;')
            ->toContain('--og-header-canvas: 255 92 53;', '--og-header-ink: 34 21 18;'); // dark text on the orange header from the logo
        $this->get(route('home'))->assertSee('class="og-header', false)->assertSee('sticky top-0', false);

        themeOptions(['palette' => 'exp', 'header_sticky' => false]);
        $this->get(route('home'))->assertSee('class="og-header', false)->assertDontSee('sticky top-0', false);

        themeOptions(['palette' => 'exp', 'radius' => '0px', 'font' => "'Hanken Grotesk Variable'"]);
        expect(app(ThemeManager::class)->cssVariables())->toContain('--og-radius: 0px;', "--og-font-sans: 'Hanken Grotesk Variable';")
            ->not->toContain('14px', 'ui-serif');
    });

    it('sets the heading typeface, and the viewer colours only while the photo view is always dark', function () {
        themeOptions(['heading_font' => 'ui-serif, Georgia, serif', 'photo_view' => 'dark']);

        $this->get(route('home'))
            ->assertSee('--og-font-display: ui-serif, Georgia, serif;', false)
            ->assertSee('--og-viewer-canvas: 0 0 0;', false)
            ->assertSee('--og-viewer-mark: var(--og-viewer-ink);', false);

        themeOptions(['heading_font' => '', 'photo_view' => '']);

        $this->get(route('home'))
            ->assertDontSee('--og-font-display', false)
            ->assertDontSee('--og-viewer-canvas: 0 0 0;', false)
            ->assertSee('--og-viewer-canvas: var(--og-canvas);', false); // the viewer follows the page colours
    });

    it('switches header, footer, landing and login layouts from the settings', function () {
        $themes = app(ThemeManager::class);
        expect($themes->blockView('photo-grid'))->toBe('blocks.photo-grid');

        themeOptions(['header_layout' => 'centered', 'footer_layout' => 'columns', 'landing_layout' => 'cover', 'auth_layout' => 'split', 'photo_grid_layout' => 'square', 'album_grid_layout' => 'large']);

        expect([$themes->blockView('site-header'), $themes->blockView('site-footer'), $themes->blockView('landing'), $themes->blockView('auth-shell'), $themes->blockView('photo-grid'), $themes->blockView('album-grid')])
            ->toBe(['blocks.site-header.centered', 'blocks.site-footer.columns', 'blocks.landing.cover', 'blocks.auth-shell.split', 'blocks.photo-grid.square', 'blocks.album-grid.large']);

        // These layouts belong to the default theme, not to core.
        expect(view()->getFinder()->find('blocks.site-header.centered'))->toStartWith(base_path('themes/default/views/'))
            ->and(view()->getFinder()->find('blocks.album-grid.large'))->toStartWith(base_path('themes/default/views/'))
            ->and(view()->getFinder()->find('blocks.site-header'))->toStartWith(resource_path('views/'));

        themeOptions(['header_layout' => 'does-not-exist']);
        expect($themes->blockView('site-header'))->toBe('blocks.site-header');
    });
});

describe('the light and dark switch', function () {
    it('is in the header unless the theme option turns it off', function () {
        $this->get(route('home'))->assertSee('Switch between light and dark mode');

        themeOptions(['header_mode_toggle' => false]);

        $this->get(route('home'))->assertOk()->assertDontSee('Switch between light and dark mode');
    });
});

describe('the header and footer pages', function () {
    it('links the pages chosen for the header and footer, skipping drafts, reading them once per page view', function () {
        [$imprint, $about] = Page::factory()->count(2)->sequence(['title' => 'Imprint'], ['title' => 'About us'])->create();
        $draft = Page::factory()->draft()->create(['title' => 'Secret draft']);
        themeOptions(['header_pages' => [$about->id], 'footer_pages' => [$imprint->id, $about->id, $draft->id], 'footer_text' => 'Scout troop 7, since 1987']);
        DB::enableQueryLog();

        $this->get(route('home'))
            ->assertSeeInOrder(['About us', 'Scout troop 7, since 1987', 'Imprint'])
            ->assertDontSee('Secret draft');

        $pageQueries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "pages"'));
        expect($pageQueries)->toHaveCount(1);
    });
});

describe('the landing page', function () {
    it('shows the landing page content and image from the theme', function () {
        Storage::fake('local');
        Storage::disk('local')->put('themes/default/lake.jpg', 'jpeg-bytes');
        Setting::put(SiteSettings::PUBLIC_ALBUMS, false);
        SiteSettings::apply();
        themeOptions(['landing_layout' => 'split', 'landing_heading' => 'Hello, Smith family', 'landing_image' => 'themes/default/lake.jpg', 'landing_show_register' => false]);

        $this->get(route('home'))
            ->assertSee('Hello, Smith family')
            ->assertSee(route('theme.upload', ['path' => 'themes/default/lake.jpg']), false)
            ->assertDontSee('og-btn-secondary px-5 py-2.5', false)
            ->assertDontSee('backdrop-blur', false);

        $this->get(route('theme.upload', ['path' => 'themes/default/lake.jpg']))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('theme.upload', ['path' => 'branding/logo.png']))->assertNotFound();
    });

    it('shows a photo chosen in the theme settings to guests, even from a private album, and no other photo', function () {
        Storage::fake('gallery');
        applySiteSettings([SiteSettings::PUBLIC_ALBUMS => false]);
        $private = Album::factory()->visibility(Visibility::Private)->create();
        $chosen = galleryPhoto($private, name: 'Chosen.jpg', width: 300, height: 200);
        $other = galleryPhoto($private, name: 'Other.jpg', width: 300, height: 200);
        themeOptions(['landing_layout' => 'cover', 'landing_image' => $chosen->id]);
        $url = route('theme.photo', [$chosen, 'preview']);

        expect(app(ThemeManager::class)->imageUrl('landing_image'))->toBe($url);
        $this->get(route('home'))->assertSee($url, false);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(route('theme.photo', [$other, 'preview']))->assertNotFound();
        $this->get(route('media.show', [$chosen->original(), 'preview']))->assertNotFound();
    });

    it('serves no photo that was chosen only for a theme that is not active', function () {
        Storage::fake('gallery');
        $photo = galleryPhoto(Album::factory()->visibility(Visibility::Private)->create(), name: 'Chosen.jpg', width: 300, height: 200);
        app(ThemeManager::class)->saveOptions('scrapbook', ['landing_image' => $photo->id]);

        $this->get(route('theme.photo', [$photo, 'preview']))->assertNotFound();
    });

    it('keeps the menu button, panel and log-in link in the header for a guest on the landing page', function () {
        applySiteSettings([SiteSettings::PUBLIC_ALBUMS => false]);
        config(['gallery.registration_enabled' => true]);

        $html = $this->get(route('home'))
            ->assertOk()
            ->assertSee('aria-controls="site-menu"', false)
            ->assertSee('id="site-menu"', false)
            ->assertSee('>Log in</a>', false)
            ->getContent();

        expect(Str::betweenFirst($html, 'id="site-menu"', '</nav>'))
            ->toMatch('/href="'.preg_quote(route('register'), '/').'" class="og-btn-primary[^"]*">Create account</');

        config(['gallery.registration_enabled' => false]);

        expect(Str::betweenFirst($this->get(route('home'))->getContent(), 'id="site-menu"', '</nav>'))
            ->toContain('>Log in</a>')
            ->not->toContain('Create account');
    });
});
