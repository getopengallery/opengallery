<?php

namespace Plugins\FaceTagging;

use App\Extensions\PinnedTiles;
use App\Models\Photo;
use App\Models\User;
use Filament\Panel;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\View\TablesRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Plugins\FaceTagging\Filament\Faces;
use Plugins\FaceTagging\Models\Face;
use Plugins\FaceTagging\Models\Persona;

class FaceTaggingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The admin is the only panel; its id is not set yet when this runs.
        Panel::configureUsing(fn (Panel $panel) => $panel->pages([Faces::class]));
    }

    public function boot(): void
    {
        // Installs and updates run these; enabling the plugin does not, hence the button on its settings page.
        $this->loadMigrationsFrom(FaceTagging::migrationsPath());
        $this->loadViewsFrom(__DIR__.'/../resources/views', FaceTagging::SLUG);
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        FilamentView::registerRenderHook(TablesRenderHook::TOOLBAR_END, function (): ?View {
            $page = Livewire::current();

            return $page instanceof Faces ? $page->tabSwitch() : null;
        }, scopes: Faces::class);

        app(PinnedTiles::class)->add(function (User $user): ?array {
            $ids = ImagesOfYou::ids($user);

            return $ids === [] ? null : [
                'label' => __('face-tagging::faces.images_of_you'),
                'view' => 'face-tagging::tile',
                'data' => ['count' => count($ids), 'cover' => Photo::query()->with('media')->findOrFail($ids[0])],
            ];
        });

        // A library of one's own goes with the account; shared people stay.
        User::deleting(function (User $user): void {
            if (FaceTagging::isSetUp() && ! FaceTagging::isGlobal()) {
                Persona::query()->where('owner_id', $user->id)->get()->each(FaceLibrary::purge(...));

                // Their photos lose the uploader, so nobody could reach the unnamed faces on them any more.
                $photos = Photo::withTrashed()->where('uploader_id', $user->id)->select('id');
                Face::query()->whereNull('persona_id')->whereIn('photo_id', $photos)->delete();
                DB::table('face_tagging_scans')->whereIn('photo_id', $photos)->delete();
            }
        });
    }
}
