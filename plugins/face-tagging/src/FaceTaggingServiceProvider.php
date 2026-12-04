<?php

namespace Plugins\FaceTagging;

use Illuminate\Support\ServiceProvider;

class FaceTaggingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Installs and updates run these; enabling the plugin does not, hence the button on its settings page.
        $this->loadMigrationsFrom(FaceTagging::migrationsPath());
        $this->loadViewsFrom(__DIR__.'/../resources/views', FaceTagging::SLUG);
    }
}
