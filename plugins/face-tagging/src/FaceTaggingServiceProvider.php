<?php

namespace Plugins\FaceTagging;

use App\Models\User;
use Illuminate\Support\ServiceProvider;
use Plugins\FaceTagging\Models\Persona;

class FaceTaggingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Installs and updates run these; enabling the plugin does not, hence the button on its settings page.
        $this->loadMigrationsFrom(FaceTagging::migrationsPath());
        $this->loadViewsFrom(__DIR__.'/../resources/views', FaceTagging::SLUG);
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        // A library of one's own goes with the account; shared people stay.
        User::deleting(function (User $user): void {
            if (FaceTagging::isSetUp() && ! FaceTagging::isGlobal()) {
                Persona::query()->where('owner_id', $user->id)->get()->each(FaceLibrary::purge(...));
            }
        });
    }
}
