<?php

namespace App\Filament\Resources\Collections\Pages;

use App\Filament\Resources\Albums\Pages\ListTrashedAlbums;
use App\Filament\Resources\Collections\CollectionResource;

class ListTrashedCollections extends ListTrashedAlbums
{
    protected static string $resource = CollectionResource::class;

    protected function trashExplanation(): string
    {
        return __('Collections in the trash are hidden on the site. The photos in them stay in their albums.');
    }

    protected function emptyTrashText(): string
    {
        return __('Collections you move to the trash appear here until you restore or delete them.');
    }
}
