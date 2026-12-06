<?php

namespace App\Filament\Resources\Groups\Pages;

use App\Filament\Resources\Concerns\ShortBreadcrumbs;
use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Tables\Concerns\LoadsFilterOptions;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListGroups extends ListRecords
{
    use LoadsFilterOptions;
    use ShortBreadcrumbs;

    protected static string $resource = GroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
