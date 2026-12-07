<?php

namespace App\Filament\Tables;

use App\Extensions\Manifest;
use App\Support\AppVersion;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The Plugins and Themes lists: tables built from the extensions' manifests
 * (plugin.json / theme.json) rather than from the database, so search and
 * sorting happen here. Rows are keyed by slug; each page adds its own columns
 * (status, colours) and actions.
 */
class ExtensionsTable
{
    /**
     * @param  Collection<string, Manifest>  $extensions
     * @param  callable(Manifest): array<string, mixed>  $extra  the page's own fields per row
     * @param  (callable(array<string, mixed>): bool)|null  $keep  the page's own filters
     * @param  array<string, mixed>  $filters  the table's filter state (for the shared compatibility filter)
     * @return array<string, array<string, mixed>> rows keyed by slug, sorted by name
     */
    public static function records(Collection $extensions, ?string $search, callable $extra, ?callable $keep = null, array $filters = []): array
    {
        return $extensions
            ->map(fn (Manifest $extension): array => [
                'slug' => $extension->slug,
                'name' => $extension->label(),
                'description' => $extension->summary(),
                'version' => $extension->version,
                'author' => $extension->author,
                'requires' => $extension->requiredVersion(),
                'compatible' => $extension->isCompatible(),
                ...$extra($extension),
            ])
            ->filter(fn (array $row): bool => blank($search)
                || Str::contains(implode(' ', [$row['name'], $row['description'], $row['author']]), $search, ignoreCase: true))
            ->filter(fn (array $row): bool => $keep === null || $keep($row))
            ->filter(fn (array $row): bool => match ($filters['compatibility']['value'] ?? null) {
                'compatible' => $row['compatible'],
                'incompatible' => ! $row['compatible'],
                default => true,
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->all();
    }

    /**
     * Name with the description below it, version and author. On phones only
     * the name and description are shown, so the text gets the whole width.
     *
     * @return list<TextColumn>
     */
    public static function columns(): array
    {
        return [
            TextColumn::make('name')
                ->label(__('Name'))
                ->weight(FontWeight::Medium)
                ->description(fn (array $record): ?string => $record['description'])
                ->wrap(),
            TextColumn::make('version')
                ->label(__('Version'))
                ->visibleFrom('md'),
            TextColumn::make('author')
                ->label(__('Author'))
                ->placeholder('–')
                ->visibleFrom('md'),
            // The OpenGallery version the extension needs; a red badge when this site is older.
            TextColumn::make('requires')
                ->label(__('Requires'))
                ->formatStateUsing(fn (array $record): string => $record['compatible']
                    ? __('OpenGallery :version or later', ['version' => $record['requires']])
                    : __('Needs OpenGallery :version', ['version' => $record['requires']]))
                ->badge(fn (array $record): bool => ! $record['compatible'])
                ->color(fn (array $record): ?string => $record['compatible'] ? null : 'danger')
                ->icon(fn (array $record): ?Heroicon => $record['compatible'] ? null : Heroicon::OutlinedExclamationTriangle)
                ->tooltip(fn (array $record): ?string => $record['compatible'] ? null : self::incompatibleReason($record))
                ->placeholder('–')
                ->visibleFrom('md'),
        ];
    }

    /** Filter for the extensions that work with this site's OpenGallery version, or don't. */
    public static function compatibilityFilter(): SelectFilter
    {
        return SelectFilter::make('compatibility')
            ->label(__('Compatibility'))
            ->placeholder(__('All'))
            ->options(['compatible' => __('Compatible'), 'incompatible' => __('Not compatible')]);
    }

    /** @param array<string, mixed> $record */
    public static function incompatibleReason(array $record): string
    {
        return __('This extension needs OpenGallery :version or later. This site runs :current.', ['version' => $record['requires'], 'current' => AppVersion::current()]);
    }
}
