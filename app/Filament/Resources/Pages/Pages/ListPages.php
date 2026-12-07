<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Concerns\ShortBreadcrumbs;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use App\Support\ActivityLog;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPages extends ListRecords
{
    use ShortBreadcrumbs;

    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * Filament saves the new order in one query, without model events, so the
     * drag is logged here once, and only when the order really changed.
     *
     * @param  array<int, int|string>  $order  page ids in their new order
     */
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        $before = Page::query()->orderBy('sort_order')->orderBy('id')->pluck('id')->all();

        parent::reorderTable($order, $draggedRecordKey);

        if (Page::query()->orderBy('sort_order')->orderBy('id')->pluck('id')->all() !== $before) {
            ActivityLog::pagesReordered();
        }
    }
}
