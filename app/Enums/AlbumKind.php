<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What an `albums` row is. An album owns its photos (`photos.album_id`) and
 * their files; a collection only refers to photos owned by albums
 * (`collection_photo`). Everything else about them, sharing and access
 * included, is the same.
 */
enum AlbumKind: string implements HasLabel
{
    case Album = 'album';
    case Collection = 'collection';

    public function getLabel(): string
    {
        return match ($this) {
            self::Album => __('Album'),
            self::Collection => __('Collection'),
        };
    }
}
