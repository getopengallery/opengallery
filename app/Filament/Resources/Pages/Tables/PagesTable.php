<?php

namespace App\Filament\Resources\Pages\Tables;

use App\Filament\Actions\OpenOnSiteAction;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Tables\EmptyState;
use App\Filament\Tables\FilterBar;
use App\Filament\Tables\MediaGrid;
use App\Models\Page;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class PagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('author'))
            ->columns([
                TextColumn::make('title')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Page $record) => '/pages/'.$record->slug),
                IconColumn::make('is_published')
                    ->label(__('Published'))
                    ->boolean(),
                IconColumn::make('members_only')
                    ->label(__('Members only'))
                    ->boolean(),
                TextColumn::make('author.name')
                    ->label(__('Author'))
                    ->placeholder(__('Unknown'))
                    ->url(fn (Page $record): ?string => UserResource::editUrlFor($record->author))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('sort_order')
            // Drag to change the order of the list and of the theme's page picker.
            ->reorderable('sort_order')
            ->reorderRecordsTriggerAction(fn (Action $action, bool $isReordering) => $action
                ->button()
                // admin.css moves it to the right end of the toolbar, after the search.
                ->extraAttributes(['class' => 'og-reorder-trigger'])
                ->label($isReordering ? __('Done') : __('Change order'))
                ->icon($isReordering ? Heroicon::OutlinedCheck : Heroicon::OutlinedArrowsUpDown))
            ->tap(fn (Table $table) => FilterBar::configure($table, primary: ['is_published', 'members_only']))
            ->filters([
                TernaryFilter::make('is_published')
                    ->label(__('Published'))
                    ->placeholder(__('All'))
                    ->trueLabel(__('Published'))
                    ->falseLabel(__('Drafts')),
                TernaryFilter::make('members_only')
                    ->label(__('Who can see it'))
                    ->placeholder(__('All'))
                    ->trueLabel(__('Members only'))
                    ->falseLabel(__('Everyone')),
            ])
            ->recordActions([
                OpenOnSiteAction::make()
                    ->url(fn (Page $record) => route('pages.show', $record))
                    ->visible(fn (Page $record) => $record->is_published)
                    ->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::bulkSet('publish', __('Publish'), Heroicon::OutlinedEye, ['is_published' => true]),
                    self::bulkSet('unpublish', __('Unpublish'), Heroicon::OutlinedEyeSlash, ['is_published' => false]),
                    self::bulkSet('membersOnly', __('Make members only'), Heroicon::OutlinedLockClosed, ['members_only' => true]),
                    self::bulkSet('forEveryone', __('Make visible to everyone'), Heroicon::OutlinedGlobeAlt, ['members_only' => false]),
                    DeleteBulkAction::make(),
                ]),
                ...MediaGrid::selectionActions(acrossPages: true),
            ])
            ->tap(fn (Table $table) => EmptyState::apply(
                $table,
                __('No pages yet'),
                __('Pages hold texts such as an imprint, a privacy policy or an about page.'),
                Heroicon::OutlinedDocumentText,
                [CreateAction::make()->url(PageResource::getUrl('create'))->visible(fn (): bool => PageResource::canCreate())],
            ));
    }

    /**
     * A bulk action that sets $values on every selected page, one by one so
     * each change is logged.
     *
     * @param  array<string, bool>  $values
     */
    private static function bulkSet(string $name, string $label, Heroicon $icon, array $values): BulkAction
    {
        return BulkAction::make($name)
            ->label($label)
            ->icon($icon)
            ->action(fn (Collection $records) => $records->each(fn (Page $record) => $record->update($values)))
            ->deselectRecordsAfterCompletion();
    }
}
