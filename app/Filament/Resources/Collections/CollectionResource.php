<?php

namespace App\Filament\Resources\Collections;

use App\Enums\AlbumKind;
use App\Filament\Resources\Albums\AlbumResource;
use App\Filament\Resources\Collections\Pages\CreateCollection;
use App\Filament\Resources\Collections\Pages\EditCollection;
use App\Filament\Resources\Collections\Pages\ListCollections;
use App\Filament\Resources\Collections\Pages\ListTrashedCollections;
use App\Support\SiteSettings;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/**
 * Collections are albums of kind "collection" (they show photos owned by albums
 * without moving them), so everything but the URLs, labels and the kind filter
 * is the album resource.
 */
class CollectionResource extends AlbumResource
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'collections';

    public static function canAccess(): bool
    {
        return SiteSettings::collectionsEnabled() && parent::canAccess();
    }

    protected static function kind(): AlbumKind
    {
        return AlbumKind::Collection;
    }

    public static function getModelLabel(): string
    {
        return __('collection');
    }

    public static function getPluralModelLabel(): string
    {
        return __('collections');
    }

    public static function getNavigationLabel(): string
    {
        return __('Collections');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCollections::route('/'),
            'create' => CreateCollection::route('/create'),
            'trash' => ListTrashedCollections::route('/trash'),
            'edit' => EditCollection::route('/{record}/edit'),
        ];
    }
}
