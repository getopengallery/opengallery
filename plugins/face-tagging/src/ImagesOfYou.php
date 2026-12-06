<?php

namespace Plugins\FaceTagging;

use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Support\AlbumAccess;
use Plugins\FaceTagging\Models\Face;
use Plugins\FaceTagging\Models\Persona;

/**
 * The photos showing a person who is linked to an account, as that account may
 * see them: a link gives no access to anything.
 */
class ImagesOfYou
{
    public static function isLinked(User $user): bool
    {
        return FaceTagging::isSetUp() && Persona::query()->where('user_id', $user->id)->exists();
    }

    /**
     * Ids of those photos, newest first. The same answer as
     * AlbumAccess::canViewPhoto() for every photo, with each album asked once.
     *
     * @return list<int>
     */
    public static function ids(User $user): array
    {
        if (! self::isLinked($user)) {
            return [];
        }

        $photos = Photo::query()
            ->whereIn('id', Face::query()
                ->where('dismissed', false)
                ->whereIn('persona_id', Persona::query()->where('user_id', $user->id)->select('id'))
                ->select('photo_id'))
            ->with(['album', 'collections'])
            ->orderByRaw('coalesce(taken_at, created_at) desc')
            ->orderByDesc('id');
        $open = [];
        $ids = [];

        // shortcut: loads every photo of the person on each request; cache the ids once someone appears in many thousands.
        foreach ($photos->lazy(200) as $photo) {
            $visible = $photo->activeAlbums()->contains(fn (Album $album): bool => $open[$album->id] ??= AlbumAccess::canView($user, $album))
                || $user->can('update', $photo);

            if ($visible) {
                $ids[] = $photo->id;
            }
        }

        return $ids;
    }
}
