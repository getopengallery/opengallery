<?php

namespace App\Filament\Resources\Collections\Pages;

use App\Enums\AlbumKind;
use App\Filament\Resources\Albums\Pages\CreateAlbum;
use App\Filament\Resources\Collections\CollectionResource;

class CreateCollection extends CreateAlbum
{
    protected static string $resource = CollectionResource::class;

    protected function kind(): AlbumKind
    {
        return AlbumKind::Collection;
    }
}
