<?php

namespace App\Filament\Resources\Collections\Pages;

use App\Filament\Resources\Albums\Pages\ListAlbums;
use App\Filament\Resources\Collections\CollectionResource;

class ListCollections extends ListAlbums
{
    protected static string $resource = CollectionResource::class;
}
