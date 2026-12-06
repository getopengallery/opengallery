<?php

namespace App\Filament\Resources\Collections\Pages;

use App\Filament\Resources\Albums\Pages\EditAlbum;
use App\Filament\Resources\Collections\CollectionResource;

class EditCollection extends EditAlbum
{
    protected static string $resource = CollectionResource::class;
}
