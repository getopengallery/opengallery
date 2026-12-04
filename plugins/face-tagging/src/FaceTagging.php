<?php

namespace Plugins\FaceTagging;

use App\Enums\Permission;
use App\Extensions\PluginSettings;
use App\Models\Photo;
use App\Models\User;
use App\Support\RequestMemo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Plugins\FaceTagging\Models\Face;
use Plugins\FaceTagging\Models\Persona;

/** The plugin's settings, who may use it, what each person's library holds, and its database. */
class FaceTagging
{
    public const SLUG = 'face-tagging';

    /** Every account has a library of its own: the faces on the photos it uploaded. */
    public const PER_USER = 'per_user';

    /** One library shared by everyone who may use face tagging. */
    public const GLOBAL = 'global';

    /** Cosine similarity in percent from which two faces count as the same person. */
    public const DEFAULT_MATCH = 60;

    /** Detector confidence in percent below which something is not taken for a face. */
    public const DEFAULT_CONFIDENCE = 50;

    /** What the scanning browser loads, as address => file below resources/. */
    public const ASSETS = [
        'worker.js' => 'js/worker.js',
        'human.esm.js' => 'human/human.esm.js',
        'models/blazeface.json' => 'human/models/blazeface.json',
        'models/blazeface.bin' => 'human/models/blazeface.bin',
        'models/facemesh.json' => 'human/models/facemesh.json',
        'models/facemesh.bin' => 'human/models/facemesh.bin',
        'models/faceres.json' => 'human/models/faceres.json',
        'models/faceres.bin' => 'human/models/faceres.bin',
    ];

    /** The bundled @vladmandic/human release (resources/human/). */
    public const LIBRARY_VERSION = '3.3.6';

    public static function assetPath(string $file): string
    {
        return dirname(__DIR__).'/resources/'.self::ASSETS[$file];
    }

    public static function assetUrl(string $file): string
    {
        // Changes with the library and with the worker, so browsers never keep an old one.
        $version = self::LIBRARY_VERSION.'-'.filemtime(self::assetPath('worker.js'));

        return route('face-tagging.asset', [$version, $file]);
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return PluginSettings::get(self::SLUG, $key, $default);
    }

    public static function scope(): string
    {
        return self::setting('scope') === self::GLOBAL ? self::GLOBAL : self::PER_USER;
    }

    public static function isGlobal(): bool
    {
        return self::scope() === self::GLOBAL;
    }

    /** From 0 to 1. */
    public static function matchThreshold(): float
    {
        return min(95, max(30, (int) self::setting('match', self::DEFAULT_MATCH))) / 100;
    }

    /** From 0 to 1. */
    public static function minConfidence(): float
    {
        return min(95, max(20, (int) self::setting('confidence', self::DEFAULT_CONFIDENCE))) / 100;
    }

    /**
     * Whether $user may use face tagging: they can open the admin, and they
     * manage plugins or hold one of the chosen roles or groups.
     */
    public static function allows(?User $user): bool
    {
        if ($user === null || ! $user->opensAdmin()) {
            return false;
        }

        if ($user->can(Permission::ManagePlugins->value)) {
            return true;
        }

        $roles = (array) self::setting('roles', []);
        $groups = array_map(intval(...), (array) self::setting('groups', []));

        return ($roles !== [] && $user->roles->pluck('name')->intersect($roles)->isNotEmpty())
            || ($groups !== [] && $user->groups()->whereIntegerInRaw('groups.id', $groups)->exists());
    }

    /**
     * The photos whose faces belong to $user's library: their own uploads, or
     * with the shared library every photo they may see.
     *
     * @return Builder<Photo>
     */
    public static function photosFor(User $user): Builder
    {
        $photos = Photo::query();

        return self::isGlobal()
            ? $photos->visibleTo($user)
            : $photos->where('photos.uploader_id', $user->id);
    }

    /** @return Builder<Face> the faces $user may see and sort; dismissed ones and trashed photos are left out */
    public static function facesFor(User $user): Builder
    {
        return Face::query()
            ->where('dismissed', false)
            ->whereIn('photo_id', self::photosFor($user)->select('photos.id'))
            ->when(! self::isGlobal(), fn (Builder $faces) => $faces->where(fn (Builder $own) => $own
                ->whereNull('persona_id')
                ->orWhereIn('persona_id', self::personasFor($user)->select('id'))));
    }

    /** @return Builder<Persona> */
    public static function personasFor(User $user): Builder
    {
        return Persona::query()->when(! self::isGlobal(), fn (Builder $personas) => $personas->where('owner_id', $user->id));
    }

    /** Whether the plugin's tables exist; until then only the settings page does anything. */
    public static function isSetUp(): bool
    {
        return RequestMemo::instance()->remember('face-tagging.set-up', fn () => Schema::hasTable('face_tagging_audit'));
    }

    public static function migrationsPath(): string
    {
        return dirname(__DIR__).'/database/migrations';
    }

    /** Creates the plugin's tables; safe to run again. */
    public static function setUp(): void
    {
        Artisan::call('migrate', ['--path' => self::migrationsPath(), '--realpath' => true, '--force' => true]);
        RequestMemo::instance()->forget('face-tagging.set-up');
    }

    /** Drops the plugin's tables with everything in them, including every embedding. */
    public static function removeData(): void
    {
        $migrator = app('migrator');
        $migrator->reset([self::migrationsPath()]);
        RequestMemo::instance()->forget('face-tagging.set-up');
    }
}
