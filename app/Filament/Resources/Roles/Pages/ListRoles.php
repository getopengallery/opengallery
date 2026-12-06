<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Concerns\ShortBreadcrumbs;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Tables\Concerns\LoadsFilterOptions;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRoles extends ListRecords
{
    use LoadsFilterOptions;
    use ShortBreadcrumbs;

    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
