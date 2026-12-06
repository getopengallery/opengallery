<?php

namespace App\Filament\Resources\Collections\Pages;

use App\Filament\Resources\Albums\Pages\ListTrashedAlbums;
use App\Filament\Resources\Collections\CollectionResource;

class ListTrashedCollections extends ListTrashedAlbums
{
    protected static string $resource = CollectionResource::class;
}
