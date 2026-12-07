<?php

namespace App\Filament\Resources\Concerns;

/**
 * Breadcrumbs without Filament's "List", "Edit" and "View" steps: a list page
 * has none (its title says where you are), a record page shows the list and
 * the record's name, which is not a link because it is the page itself.
 */
trait ShortBreadcrumbs
{
    public function getBreadcrumbs(): array
    {
        if (! method_exists($this, 'getRecordTitle')) {
            return [];
        }

        return [...$this->getResourceBreadcrumbs(), $this->getRecordTitle()];
    }
}
