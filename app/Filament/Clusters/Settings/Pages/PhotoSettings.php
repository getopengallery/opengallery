<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Enums\LightboxFooter;
use App\Enums\PhotoOrder;
use App\Filament\Actions\ActionIcons;
use App\Filament\Clusters\Settings\SettingsPage;
use App\Filament\Navigation\NavigationGroup;
use App\Filament\Resources\Licenses\LicenseResource;
use App\Models\License;
use App\Models\Setting;
use App\Support\Licensing;
use App\Support\PhotoCompression;
use App\Support\PhotoUploads;
use App\Support\SiteSettings;
use App\Support\Tagging;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Settings → Photos: the default photo order, uploads, compression, downloads,
 * what the lightbox offers and shows below the photo, tags and licenses. The
 * licenses themselves are edited in LicenseResource.
 */
class PhotoSettings extends SettingsPage
{
    protected const FIELDS = [
        'collections_enabled' => [SiteSettings::COLLECTIONS, 'Collections'],
        'default_photo_order' => [SiteSettings::DEFAULT_PHOTO_ORDER, 'Default photo order'],
        'upload_max_mb' => [SiteSettings::UPLOAD_MAX_MB, 'Largest photo'],
        'upload_types' => [SiteSettings::UPLOAD_TYPES, 'Accepted file types'],
        'compression_enabled' => [SiteSettings::COMPRESSION_ENABLED, 'Compress uploaded photos'],
        'compression_resize' => [SiteSettings::COMPRESSION_RESIZE, 'Limit the resolution'],
        'compression_max_px' => [SiteSettings::COMPRESSION_MAX_PX, 'Longest side'],
        'compression_reencode' => [SiteSettings::COMPRESSION_REENCODE, 'Lower the quality'],
        'compression_quality' => [SiteSettings::COMPRESSION_QUALITY, 'Quality'],
        'downloads_enabled' => [SiteSettings::DOWNLOADS_ENABLED, 'Albums can allow downloads'],
        'remove_location' => [SiteSettings::REMOVE_PHOTO_LOCATION, 'Remove location from downloads'],
        'favorites_enabled' => [SiteSettings::FAVORITES_ENABLED, 'Users can favorite photos'],
        'photo_info_enabled' => [SiteSettings::PHOTO_INFO_ENABLED, 'Show photo information'],
        'lightbox_footer' => [SiteSettings::LIGHTBOX_FOOTER, 'Below the photo'],
        'slideshow_enabled' => [SiteSettings::SLIDESHOW_ENABLED, 'Slideshow'],
        'slideshow_seconds' => [SiteSettings::SLIDESHOW_SECONDS, 'Seconds per photo'],
        'tagging_enabled' => [SiteSettings::TAGGING, 'Tagging'],
        'allow_custom_tags' => [SiteSettings::TAGS_ALLOW_CUSTOM, 'Allow new tags'],
        'global_suggestions' => [SiteSettings::TAGS_GLOBAL_SUGGESTIONS, 'Global tag suggestions'],
        'predefined_tags' => [SiteSettings::TAGS_PREDEFINED, 'Predefined tags'],
        'licensing_enabled' => [SiteSettings::LICENSING, 'Licenses'],
        'default_license' => [SiteSettings::LICENSE_DEFAULT, 'Default license'],
        'allow_license_choice' => [SiteSettings::LICENSES_ALLOW_CHOICE, 'Uploaders choose the license'],
        'choosable_licenses' => [SiteSettings::LICENSES_CHOOSABLE, 'Licenses to choose from'],
    ];

    protected const INTEGER_FIELDS = ['upload_max_mb', 'compression_max_px', 'compression_quality', 'slideshow_seconds'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'photos';

    public static function getNavigationLabel(): string
    {
        return __('Photos');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('editLicenses')
                ->label(__('Edit licenses'))
                ->icon(ActionIcons::EDIT)
                ->color('gray')
                ->url(LicenseResource::getUrl('index')),
        ];
    }

    protected function formValues(): array
    {
        return [
            'collections_enabled' => SiteSettings::collectionsEnabled(),
            'default_photo_order' => SiteSettings::defaultPhotoOrder()->value,
            'upload_max_mb' => SiteSettings::maxUploadMb(),
            'upload_types' => $this->processableOnly(SiteSettings::uploadTypes()),
            'compression_enabled' => SiteSettings::compressionEnabled(),
            'compression_resize' => (bool) Setting::get(SiteSettings::COMPRESSION_RESIZE, true),
            'compression_max_px' => (int) Setting::get(SiteSettings::COMPRESSION_MAX_PX, SiteSettings::COMPRESSION_MAX_PX_DEFAULT),
            'compression_reencode' => (bool) Setting::get(SiteSettings::COMPRESSION_REENCODE, true),
            'compression_quality' => (int) Setting::get(SiteSettings::COMPRESSION_QUALITY, SiteSettings::COMPRESSION_QUALITY_DEFAULT),
            'downloads_enabled' => SiteSettings::downloadsEnabled(),
            'remove_location' => SiteSettings::removesPhotoLocation(),
            'favorites_enabled' => SiteSettings::favoritesEnabled(),
            'photo_info_enabled' => SiteSettings::photoInfoEnabled(),
            'lightbox_footer' => SiteSettings::lightboxFooter()->value,
            'slideshow_enabled' => SiteSettings::slideshowEnabled(),
            'slideshow_seconds' => SiteSettings::slideshowSeconds(),
            'tagging_enabled' => SiteSettings::taggingEnabled(),
            'allow_custom_tags' => SiteSettings::allowsCustomTags(),
            'global_suggestions' => SiteSettings::globalTagSuggestions(),
            'predefined_tags' => SiteSettings::predefinedTags(),
            'licensing_enabled' => SiteSettings::licensingEnabled(),
            'default_license' => SiteSettings::defaultLicenseId(),
            'allow_license_choice' => SiteSettings::allowsLicenseChoice(),
            'choosable_licenses' => SiteSettings::choosableLicenseIds()
                ?? License::query()->active()->ordered()->pluck('id')->all(),
        ];
    }

    protected function formSections(): array
    {
        $taggingOn = fn (Get $get): bool => (bool) $get('tagging_enabled');
        $licensingOn = fn (Get $get): bool => (bool) $get('licensing_enabled');

        return [
            Section::make(__('Albums'))
                ->schema([
                    Toggle::make('collections_enabled')
                        ->label(__('Allow collections'))
                        ->helperText(__('Collections group photos from your albums without moving them. When off, collections are hidden in the admin and on the site and their links stop working. Nothing is deleted: turn it on again to get them back.')),
                    Select::make('default_photo_order')
                        ->label(__('Sort photos in new albums by'))
                        ->options(PhotoOrder::class)
                        ->selectablePlaceholder(false)
                        ->required()
                        ->helperText(__('Preselected when an album is created; each album can still choose its own order. Existing albums keep theirs.')),
                ]),

            Section::make(__('Uploads'))
                ->schema([
                    self::numberField('upload_max_mb', __('Largest photo'), SiteSettings::UPLOAD_MIN_MB, SiteSettings::UPLOAD_MAX_MB_LIMIT, 'MB')
                        ->helperText(__('Photos are uploaded in small pieces, so your host\'s upload limit does not apply. Very large images still need enough server memory to make thumbnails.')),
                    CheckboxList::make('upload_types')
                        ->label(__('Accepted file types'))
                        ->options(PhotoUploads::TYPES)
                        ->descriptions(fn () => array_map(
                            fn () => __('Not supported by this server\'s image library'),
                            array_diff_key(PhotoUploads::TYPES, array_flip(PhotoUploads::processableTypes())),
                        ))
                        ->disableOptionWhen(fn (string $value) => ! in_array($value, PhotoUploads::processableTypes(), true))
                        ->columns(3)
                        ->required(),
                ]),

            Section::make(__('Compression'))
                ->description(__('Makes photo files smaller to save storage. The smaller file replaces the original for good; camera, date and location details stay in it. GIF, HEIC and AVIF files are not changed.'))
                ->schema([
                    Toggle::make('compression_enabled')
                        ->label(__('Compress uploaded photos'))
                        ->live(),
                    Toggle::make('compression_resize')
                        ->label(__('Limit the resolution'))
                        ->helperText(__('Larger photos are scaled down; smaller ones stay as they are.'))
                        ->live()
                        ->visible(fn ($get) => (bool) $get('compression_enabled')),
                    self::numberField('compression_max_px', __('Longest side'), SiteSettings::COMPRESSION_MAX_PX_MIN, SiteSettings::COMPRESSION_MAX_PX_MAX, __('px'))
                        ->visible(fn ($get) => $get('compression_enabled') && $get('compression_resize')),
                    Toggle::make('compression_reencode')
                        ->label(__('Lower the quality'))
                        ->helperText(__('JPEG and WebP photos are saved again at this quality. PNG files have no quality setting and are only scaled down.'))
                        ->live()
                        ->visible(fn ($get) => (bool) $get('compression_enabled')),
                    self::numberField('compression_quality', __('Quality'), SiteSettings::COMPRESSION_QUALITY_MIN, SiteSettings::COMPRESSION_QUALITY_MAX, '%')
                        ->visible(fn ($get) => $get('compression_enabled') && $get('compression_reencode')),
                    Text::make(fn () => $this->existingCompressionText())
                        ->color('gray')
                        ->visible(fn () => PhotoCompression::isActive()),
                    Actions::make([
                        Action::make('compressExisting')
                            ->label(__('Compress existing photos'))
                            ->icon(Heroicon::OutlinedArrowsPointingIn)
                            ->color('gray')
                            ->requiresConfirmation()
                            ->modalDescription(__('All photos already stored are compressed with the saved settings, a few at a time in the background jobs. The originals are replaced and cannot be restored.'))
                            ->action(fn () => $this->compressExisting()),
                    ])->key('compressionActions')->visible(fn () => PhotoCompression::isActive()),
                ]),

            Section::make(__('Downloads'))
                ->schema([
                    Toggle::make('downloads_enabled')
                        ->label(__('Albums can allow downloads'))
                        ->live()
                        ->helperText(__('When on, each album\'s settings decide whether visitors may download its photos. When off, nobody can download photos or albums on the site.')),
                    Toggle::make('remove_location')
                        ->label(__('Remove location from downloads'))
                        ->visible(fn ($get) => (bool) $get('downloads_enabled'))
                        ->helperText(__('Visitors get original photos without GPS data. The stored files do not change, and people who may edit a photo still get its position.')),
                ]),

            Section::make(__('Favorites'))
                ->schema([
                    Toggle::make('favorites_enabled')
                        ->label(__('Users can favorite photos'))
                        ->helperText(__('Logged-in people get a heart in the lightbox. Photos they like are collected in their own private Favorites album.')),
                ]),

            Section::make(__('Photo information'))
                ->schema([
                    Toggle::make('photo_info_enabled')
                        ->label(__('Show photo information'))
                        ->helperText(__('An "i" button in the lightbox shows the photo\'s description and camera details. Location data is never shown there.')),
                    Select::make('lightbox_footer')
                        ->label(__('Below the photo'))
                        ->options(LightboxFooter::class)
                        ->selectablePlaceholder(false)
                        ->required()
                        ->helperText(__('What the lightbox shows under each photo. Camera details need photo information to be on, and the license needs licenses to be on. Nothing is shown when a photo has no such detail.')),
                ]),

            Section::make(__('Slideshow'))
                ->schema([
                    Toggle::make('slideshow_enabled')
                        ->label(__('Users can play a slideshow'))
                        ->live()
                        ->helperText(__('A play button in the lightbox shows the photos one after another.')),
                    self::numberField('slideshow_seconds', __('Seconds per photo'), SiteSettings::SLIDESHOW_SECONDS_MIN, SiteSettings::SLIDESHOW_SECONDS_MAX, __('s'))
                        ->visible(fn ($get) => (bool) $get('slideshow_enabled')),
                ]),

            Section::make(__('Tagging'))
                ->schema([
                    Toggle::make('tagging_enabled')
                        ->label(__('Use tags'))
                        ->helperText(__('People can tag albums and photos, and the search on the site also finds them by tag. When off, tags are hidden and not searched, but they are kept.'))
                        ->live(),
                ]),

            Section::make(__('Creating and suggesting tags'))
                ->visible($taggingOn)
                ->schema([
                    Toggle::make('allow_custom_tags')
                        ->label(__('Allow new tags'))
                        ->helperText(__('People can create their own tags besides the predefined ones. When off, only predefined tags can be added; tags already on an album or photo stay.'))
                        ->live(),
                    Toggle::make('global_suggestions')
                        ->label(__('Suggest tags from everyone'))
                        ->helperText(__('Suggests every tag in use, so fewer variants of the same tag appear. Tag names from private albums are then visible to everyone who can tag. When off, people are only offered predefined tags, their own tags and tags on albums and photos they can open.'))
                        ->visible(fn (Get $get): bool => (bool) $get('allow_custom_tags')),
                ]),

            Section::make(__('Predefined tags'))
                ->description(__('Offered to everyone who tags albums or photos.'))
                ->visible($taggingOn)
                ->schema([
                    TagsInput::make('predefined_tags')
                        ->label(__('Predefined tags'))
                        ->hiddenLabel()
                        ->color('gray')
                        ->placeholder(__('Add a tag'))
                        ->splitKeys(['Enter', ','])
                        ->rule('max:'.Tagging::MAX_PREDEFINED)
                        ->nestedRecursiveRules([
                            fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if (($problem = Tagging::nameProblem($value)) !== null) {
                                    $fail($problem);
                                }
                            },
                        ])
                        ->helperText(__('Press Enter or type a comma after each tag. Removing one here does not take it off albums and photos.')),
                ]),

            Section::make(__('Licenses'))
                ->schema([
                    Toggle::make('licensing_enabled')
                        ->label(__('Use licenses'))
                        ->helperText(__('Photos carry a license, shown in the photo info on the site. When off, licenses are hidden, but photos keep theirs.'))
                        ->live(),
                    Select::make('default_license')
                        ->label(__('Default license'))
                        ->helperText(fn (mixed $state): HtmlString => new HtmlString(collect([
                            e(__('New photos get this license. Photos uploaded before keep theirs.')),
                            Licensing::describe($state)?->toHtml(),
                        ])->filter()->implode('<br>')))
                        ->options(fn (): array => self::licenseOptions())
                        ->live()
                        ->required($licensingOn)
                        ->in(fn (): array => array_keys(self::licenseOptions()))
                        ->visible($licensingOn),
                ]),

            Section::make(__('Choosing a license'))
                ->visible($licensingOn)
                ->schema([
                    Toggle::make('allow_license_choice')
                        ->label(__('Uploaders choose the license'))
                        ->helperText(__('People who can edit a photo can give it another license. When off, new photos always get the default license; people who manage settings can still change it.'))
                        ->live(),
                    CheckboxList::make('choosable_licenses')
                        ->label(__('Licenses to choose from'))
                        ->helperText(__('The default license can always be chosen.'))
                        ->options(fn (): array => self::licenseOptions())
                        ->descriptions(fn (): array => License::query()->active()->ordered()->get()
                            ->mapWithKeys(fn (License $license): array => [$license->getKey() => $license->displayDescription() ?? $license->displayTitle() ?? ''])
                            ->all())
                        ->columns(2)
                        ->visible(fn (Get $get): bool => (bool) $get('allow_license_choice')),
                ]),
        ];
    }

    public function compressExisting(): void
    {
        abort_unless(static::canAccess() && PhotoCompression::isActive(), 403);

        PhotoCompression::startExisting();

        Notification::make()
            ->title(__('Existing photos are being compressed'))
            ->body(__('This runs in the background jobs and may take a while for a large library.'))
            ->success()
            ->send();
    }

    /** What happens to the photos stored before; only the saved settings count. */
    private function existingCompressionText(): string
    {
        $remaining = PhotoCompression::remaining();

        if ($remaining !== null) {
            return trans_choice('{0} Existing photos are almost done.|{1} Existing photos: 1 photo still to check.|[2,*] Existing photos: :count photos still to check.', $remaining);
        }

        return __('New uploads are compressed with the saved settings. Photos stored before stay as they are until you compress them too.');
    }

    protected function prepareValue(string $field, mixed $value): mixed
    {
        return match ($field) {
            'upload_types' => $this->processableOnly((array) $value),
            'predefined_tags' => Tagging::uniqueNames((array) $value),
            'default_license' => filled($value) ? (int) $value : null,
            'choosable_licenses' => array_values(array_map('intval', (array) $value)),
            default => $value,
        };
    }

    /**
     * @param  array<int, string>  $types
     * @return list<string> the given types this server can process, in the usual order
     */
    private function processableOnly(array $types): array
    {
        return array_values(array_intersect(array_keys(PhotoUploads::TYPES), PhotoUploads::processableTypes(), $types));
    }

    protected function afterFieldsStored(array $data): void
    {
        if (array_key_exists('predefined_tags', $data)) {
            Tagging::applyPredefinedSpelling();
        }
    }

    protected function afterSettingsApplied(): void
    {
        if (array_key_exists('predefined_tags', $this->data ?? [])) {
            $this->data['predefined_tags'] = SiteSettings::predefinedTags();
        }
    }

    /** @return array<int, string> active licenses by id */
    private static function licenseOptions(): array
    {
        return License::query()->active()->ordered()->get()
            ->mapWithKeys(fn (License $license): array => [$license->getKey() => $license->displayName()])
            ->all();
    }
}
