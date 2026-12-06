<?php

namespace App\Filament\Resources\Pages\Tables;

use App\Filament\Actions\OpenOnSiteAction;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Tables\EmptyState;
use App\Filament\Tables\FilterBar;
use App\Filament\Tables\MediaGrid;
use App\Models\Page;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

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
            ->defaultSort('title')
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
}
