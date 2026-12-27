<?php

namespace Plugins\UiInventory;

use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\View\ComponentSlot;

/** Renders the real block views by name, including every variant the shown theme has. */
final class Specimens
{
    /**
     * The block's views: the plain one, then every blocks/{name}/{variant} file of
     * the shown theme (and its parents) and of core, whichever comes first.
     *
     * @return array<string, string> variant => view name
     */
    public function variants(string $block): array
    {
        $views = ['standard' => "blocks.{$block}"];

        foreach (config('view.paths') as $path) {
            foreach (glob("{$path}/blocks/{$block}/*.blade.php") ?: [] as $file) {
                $variant = basename($file, '.blade.php');
                $views[$variant] ??= "blocks.{$block}.{$variant}";
            }
        }

        return $views;
    }

    /** The file a view comes from, relative to the project, so each specimen says which theme drew it. */
    public function source(string $view): string
    {
        return Str::after(View::getFinder()->find($view), base_path().'/');
    }

    /** @param array<string, mixed> $props */
    public function render(string $view, array $props = [], string $slot = ''): HtmlString
    {
        return new HtmlString(view($view, [...$props, 'slot' => new ComponentSlot($slot)])->render());
    }

    /**
     * Renders as a visitor who is not logged in, without touching the session: through a
     * second session guard nobody is logged in to (forgetUser() would only reload the user).
     */
    public function asGuest(Closure $render): mixed
    {
        $guard = Auth::getDefaultDriver();
        config(['auth.guards.ui-inventory-guest' => ['driver' => 'session', 'provider' => config("auth.guards.{$guard}.provider")]]);
        Auth::shouldUse('ui-inventory-guest');

        try {
            return $render();
        } finally {
            Auth::shouldUse($guard);
        }
    }
}
