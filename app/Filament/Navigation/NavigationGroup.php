<?php

namespace App\Filament\Navigation;

use Filament\Navigation\NavigationGroup as PanelNavigationGroup;
use Filament\Support\Contracts\HasLabel;

/**
 * The admin's navigation groups, in sidebar order. Resources and pages (also
 * a plugin's) set `$navigationGroup = NavigationGroup::Gallery` etc.; the
 * labels are translated per request.
 */
enum NavigationGroup implements HasLabel
{
    case Gallery;
    case UsersAndAccess;
    case AppearanceAndExtensions;
    case Settings;
    case System;
    /** Kept for plugins; core lists nothing here (Documentation sits at the end of the sidebar on its own). */
    case Help;

    /**
     * The groups for the panel, keyed like Filament keys enum groups;
     * Settings and System start folded (each browser remembers its own
     * choice after that). The
     * labels are closures: the panel is configured before the request's
     * language is known (Filament's own enum support would fix them then).
     *
     * @return array<string, PanelNavigationGroup>
     */
    public static function panelGroups(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $group) => [$group->name => PanelNavigationGroup::make()
                ->label(fn (): string => $group->getLabel())
                ->collapsed(in_array($group, [self::Settings, self::System], true))])
            ->all();
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Gallery => __('Gallery'),
            self::UsersAndAccess => __('Users & access'),
            self::AppearanceAndExtensions => __('Appearance & extensions'),
            self::Settings => __('Settings'),
            self::System => __('System'),
            self::Help => __('Help'),
        };
    }
}
