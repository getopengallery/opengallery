<?php

namespace App\Filament\Resources\Groups\Pages;

use App\Filament\Resources\Concerns\ShortBreadcrumbs;
use App\Filament\Resources\Groups\GroupResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditGroup extends EditRecord
{
    use ShortBreadcrumbs;

    protected static string $resource = GroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
