<?php

namespace App\Filament\Tables\Concerns;

use App\Filament\Tables\FilterBar;
use Livewire\Attributes\Renderless;

/**
 * For the page (Livewire component) of a table with the filter bar: the
 * options of relationship filters, with their counts, are only queried when
 * a chip is opened. Without this trait FilterBar renders them with the page.
 */
trait LoadsFilterOptions
{
    /**
     * HTML of one chip's options. Called from the browser, so it only answers
     * for a relationship filter this table shows to this person, with the
     * same access scopes as the table and the filter.
     */
    #[Renderless]
    public function filterOptions(string $name): string
    {
        return FilterBar::renderOptions($this->getTable(), $name) ?? abort(404);
    }
}
