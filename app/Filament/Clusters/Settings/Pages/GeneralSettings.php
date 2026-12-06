<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Enums\ImagePreview;
use App\Filament\Clusters\Settings\SettingsPage;
use App\Filament\Navigation\NavigationGroup;
use App\Support\Locales;
use App\Support\SearchEngines;
use App\Support\SiteSettings;
use App\Support\WebApp;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Settings → General: site name, logos, favicon, default language, installing the site as an app, and how search engines see the site. */
class GeneralSettings extends SettingsPage
{
    protected const FIELDS = [
        'name' => [SiteSettings::NAME, 'Site name'],
        'show_name' => [SiteSettings::SHOW_NAME, 'Show site name'],
        'locale' => [SiteSettings::LOCALE, 'Default language'],
        'logo' => [SiteSettings::LOGO, 'Logo'],
        'logo_dark' => [SiteSettings::LOGO_DARK, 'Dark mode logo'],
        'favicon' => [SiteSettings::FAVICON, 'Favicon'],
        'web_app' => [SiteSettings::WEB_APP, 'Installable app'],
        'app_icon' => [SiteSettings::APP_ICON, 'App icon'],
        'description' => [SiteSettings::DESCRIPTION, 'Site description'],
        'search_indexing' => [SiteSettings::SEARCH_INDEXING, 'Search engines'],
        'block_ai_crawlers' => [SiteSettings::BLOCK_AI_CRAWLERS, 'Block AI crawlers'],
        'robots_extra' => [SiteSettings::ROBOTS_EXTRA, 'Extra robots.txt rules'],
        'google_verification' => [SiteSettings::GOOGLE_VERIFICATION, 'Google Search Console'],
        'bing_verification' => [SiteSettings::BING_VERIFICATION, 'Bing Webmaster Tools'],
    ];

    protected const FILE_FIELDS = ['logo', 'logo_dark', 'favicon', 'app_icon'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'general';

    public static function getNavigationLabel(): string
    {
        return __('General');
    }

    protected function formValues(): array
    {
        return [
            'name' => SiteSettings::name(),
            'show_name' => SiteSettings::showName(),
            'locale' => Locales::default(),
            'logo' => SiteSettings::assetPath('logo'),
            'logo_dark' => SiteSettings::assetPath('logo-dark'),
            'favicon' => SiteSettings::assetPath('favicon'),
            'web_app' => WebApp::enabled(),
            'app_icon' => SiteSettings::assetPath('app-icon'),
            'description' => SiteSettings::description(),
            'search_indexing' => SiteSettings::searchIndexing(),
            'block_ai_crawlers' => SiteSettings::blocksAiCrawlers(),
            'robots_extra' => SiteSettings::robotsExtra(),
            'google_verification' => SiteSettings::googleVerification(),
            'bing_verification' => SiteSettings::bingVerification(),
        ];
    }

    protected function formSections(): array
    {
        return [
            Section::make(__('Identity'))
                ->description(__('How the site presents itself in the header, browser tab and e-mails.'))
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label(__('Site name'))
                        ->required()
                        ->maxLength(80),
                    Toggle::make('show_name')
                        ->label(__('Show site name next to the logo'))
                        ->helperText(__('Turn off if your logo already contains the name.'))
                        ->inline(false),
                    self::brandingImage('logo', __('Logo'))
                        ->helperText(__('Shown about 28 px high. Leave empty to use the built-in mark.')),
                    self::brandingImage('logo_dark', __('Logo for dark mode'))
                        ->previewAs(ImagePreview::DarkLogo)
                        ->helperText(__('Optional. Used when the site is shown in dark mode.')),
                    self::brandingImage('favicon', __('Favicon'))
                        ->previewAs(ImagePreview::Icon)
                        ->previewChip(':name', 'name', fn (): string => SiteSettings::name())
                        ->acceptedFileTypes(['image/png', 'image/svg+xml', 'image/x-icon', 'image/vnd.microsoft.icon'])
                        ->maxSize(256)
                        ->helperText(__('Square PNG or SVG, at least 64 × 64 px.')),
                ]),

            Section::make(__('Language'))
                ->schema([
                    Select::make('locale')
                        ->label(__('Default language'))
                        ->options(Locales::available())
                        ->selectablePlaceholder(false)
                        ->required()
                        ->in(array_keys(Locales::available()))
                        ->maxWidth('sm')
                        ->helperText(__('Used for visitors and for everyone who has not chosen a language in their profile. E-mails go out in the recipient\'s language.')),
                ]),

            Section::make(__('App'))
                ->description(__('Visitors can add the site to their home screen or install it from the browser, and get a notice instead of an error while they are offline.'))
                ->columns(2)
                ->schema([
                    Toggle::make('web_app')
                        ->label(__('Allow installing the site as an app'))
                        ->helperText(__('Photos and pages are never stored on the device; only the offline notice and the site\'s styles are.'))
                        ->live()
                        ->inline(false),
                    self::brandingImage('app_icon', __('App icon'))
                        ->previewAs(ImagePreview::Icon)
                        ->acceptedFileTypes(['image/png', 'image/webp', 'image/jpeg'])
                        ->maxSize(2048)
                        ->visible(fn (Get $get): bool => (bool) $get('web_app'))
                        ->helperText(__('Square PNG, WebP or JPEG, at least 512 × 512 px, without transparency. Leave empty to use the favicon if it is a PNG, otherwise the built-in mark.')),
                ]),

            Section::make(__('Search results'))
                ->description(__('How the site appears in search results and in the previews that messengers and social networks show for shared links.'))
                ->schema([
                    Textarea::make('description')
                        ->label(__('Site description'))
                        ->rows(3)
                        ->maxLength(300)
                        ->columnSpanFull()
                        ->helperText(__('One or two sentences about the site. Shown below its name in search results and link previews.')),
                    Toggle::make('search_indexing')
                        ->label(__('Let search engines list the site'))
                        ->helperText(__('Search engines then find the start page, public albums and published pages through a sitemap. Unlisted, protected and members-only content is never listed. When off, the site asks search engines to stay away; link previews keep working.'))
                        ->live()
                        ->columnSpanFull(),
                    Text::make(fn (): string => __('Sitemap: :url', ['url' => route('search.sitemap')]))
                        ->visible(fn (Get $get): bool => (bool) $get('search_indexing'))
                        ->columnSpanFull(),
                ]),

            Section::make(__('Crawlers'))
                ->schema([
                    Toggle::make('block_ai_crawlers')
                        ->label(__('Ask AI crawlers to stay away'))
                        ->helperText(__('Search engines may still list the site, but crawlers that collect photos and text for AI models (from OpenAI, Anthropic, Google, Apple, Meta, Perplexity and others) are asked not to. Well-behaved crawlers respect this; it cannot stop the others.'))
                        ->live()
                        ->visible(fn (Get $get): bool => (bool) $get('search_indexing'))
                        ->columnSpanFull(),
                    Textarea::make('robots_extra')
                        ->label(__('Extra robots.txt rules'))
                        ->rows(4)
                        ->maxLength(5000)
                        ->live(onBlur: true)
                        ->extraInputAttributes(['class' => 'font-mono', 'spellcheck' => 'false'])
                        ->placeholder("User-agent: Example-Bot\nDisallow: /")
                        ->helperText(__('Optional. Added to the robots.txt as written, for example to keep out one more crawler. Most sites need nothing here.'))
                        ->columnSpanFull(),
                    // Worked out from the form on every update, so it follows the choices above (and fits its text).
                    TextEntry::make('robots_preview')
                        ->label(__('robots.txt'))
                        ->state(fn (Get $get): string => SearchEngines::robotsTxt(
                            (bool) $get('search_indexing'),
                            (bool) $get('block_ai_crawlers'),
                            (string) $get('robots_extra'),
                        ))
                        ->formatStateUsing(fn (string $state): HtmlString => new HtmlString('<pre class="og-code-preview">'.e($state).'</pre>'))
                        ->belowContent(fn (): string => __('What search engines and other crawlers read at :url. It is written from the choices above.', ['url' => route('search.robots')]))
                        ->columnSpanFull(),
                ]),

            Section::make(__('Site verification'))
                ->columns(2)
                ->visible(fn (Get $get): bool => (bool) $get('search_indexing'))
                ->schema([
                    TextInput::make('google_verification')
                        ->label(__('Google Search Console verification code'))
                        ->maxLength(200)
                        ->dehydrateStateUsing(fn (?string $state): ?string => self::verificationCode($state))
                        ->helperText(__('Choose "HTML tag" as the verification method and paste the tag or its code.')),
                    TextInput::make('bing_verification')
                        ->label(__('Bing Webmaster Tools verification code'))
                        ->maxLength(200)
                        ->dehydrateStateUsing(fn (?string $state): ?string => self::verificationCode($state))
                        ->helperText(__('Choose "HTML Meta Tag" as the verification method and paste the tag or its code.')),
                ]),
        ];
    }

    /** The app icon may be made from the favicon (WebApp::iconSource()). */
    protected function fileReplaced(string $field): void
    {
        if (in_array($field, ['favicon', 'app_icon'], true)) {
            WebApp::forgetIcons();
        }
    }

    /** The code from a pasted verification meta tag (or the code itself). */
    public static function verificationCode(?string $state): ?string
    {
        $state = trim((string) $state);

        if (preg_match('/content\s*=\s*["\']([^"\']*)["\']/i', $state, $match)) {
            $state = trim($match[1]);
        }

        return $state !== '' ? $state : null;
    }
}
