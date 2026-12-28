<?php

namespace Plugins\UiInventory;

use App\Extensions\Manifest;
use App\Extensions\ThemeManager;

/**
 * The theme manager for one inventory request: shows the chosen theme (or none,
 * "core") and the chosen options without touching the stored settings.
 * Bound before ThemeManager::boot(), so view paths, translations, pagination,
 * the stylesheets and the admin palette all follow the choice.
 */
class InventoryThemeManager extends ThemeManager
{
    /**
     * @param  string  $choice  a theme slug, "core", or "" for the stored theme
     * @param  array<string, string>  $overrides  options of the shown theme, never saved
     */
    public function __construct(string $path, string $fallback, private string $choice, private array $overrides = [])
    {
        parent::__construct($path, $fallback);
    }

    public function active(): ?Manifest
    {
        return match ($this->choice) {
            'core' => null,
            '' => parent::active(),
            default => $this->all()->get($this->choice) ?? parent::active(),
        };
    }

    public function options(?string $slug = null): array
    {
        $options = parent::options($slug);

        if ($slug !== null && $slug !== $this->active()?->slug) {
            return $options;
        }

        // Only the theme's own fields, so nothing else can be set from the address.
        return array_merge($options, array_intersect_key($this->overrides, $options));
    }
}
