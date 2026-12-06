<?php

namespace App\Support;

use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/**
 * Each logged-in person's favourite photos: the heart in the lightbox and
 * their private "Favorites" (route favorites.index), while Settings → Photos
 * allows it.
 *
 * Favourites live in their own table (photo_favorites), not in an album:
 * liking someone else's photo must never give rights to it, and a photo only
 * shows in Favorites while the person may still see it through one of its
 * albums (AlbumAccess::canViewPhoto). Photos in the trash are left out;
 * deleting a photo for good removes it from everyone's Favorites.
 */
class Favorites
{
    /** How many photos visibleIds() loads at a time to ask for them on their own. */
    private const CHUNK = 200;

    public static function enabledFor(?User $user): bool
    {
        return $user !== null && SiteSettings::favoritesEnabled();
    }

    /** @return array<int, true> ids of the photos $user liked, as keys (once per request) */
    public static function ids(User $user): array
    {
        return RequestMemo::instance()->remember(
            'favorites.'.$user->id,
            fn () => array_fill_keys($user->favoritePhotos()->toBase()->pluck('photos.id')->all(), true),
        );
    }

    public static function has(User $user, Photo $photo): bool
    {
        return isset(self::ids($user)[$photo->id]);
    }

    /** Likes or unlikes $photo for $user; returns whether it is a favourite now. */
    public static function toggle(User $user, Photo $photo): bool
    {
        $favorite = ! self::has($user, $photo);

        if ($favorite) {
            $user->favoritePhotos()->syncWithoutDetaching([$photo->id]);
        } else {
            $user->favoritePhotos()->detach($photo->id);
        }

        RequestMemo::instance()->forget('favorites.'.$user->id);

        return $favorite;
    }

    /**
     * One page of the favourites $user may still see, the most recently liked
     * first. Only the photos of that page are loaded.
     *
     * @return LengthAwarePaginator<int, Photo>
     */
    public static function page(User $user, int $perPage): LengthAwarePaginator
    {
        $ids = self::visibleIds($user);
        $page = Paginator::resolveCurrentPage();
        $pageIds = collect($ids)->forPage($page, $perPage)->all();

        return new LengthAwarePaginator(
            $pageIds === [] ? new Collection : self::newestFirst($user)->with(['media', 'album', 'collections'])->whereIntegerInRaw('photos.id', $pageIds)->get(),
            count($ids),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()],
        );
    }

    /**
     * Ids of the favourites $user may still see, in order: exactly those
     * AlbumAccess::canViewPhoto() allows, worked out anew for every request.
     *
     * Each album is asked for once. An album they may open shows all its
     * photos, so those need no model of their own. The answer "no" is not
     * taken from the albums: someone may see a photo because they may edit it,
     * which policies (and Gate callbacks of plugins) decide per photo. Photos
     * that no open album shows are therefore asked for one by one (the second
     * half of canViewPhoto()), loaded in bulk and sharing the album models.
     *
     * @return list<int>
     */
    private static function visibleIds(User $user): array
    {
        $ids = array_map(intval(...), self::newestFirst($user)->toBase()->pluck('photos.id')->all());

        if ($ids === []) {
            return [];
        }

        $albumIds = [];
        $distinctAlbumIds = [];
        $owners = $user->favoritePhotos()->toBase()->select(['photos.id as photo_id', 'photos.album_id']);
        $collected = $user->favoritePhotos()
            ->join('collection_photo', 'collection_photo.photo_id', '=', 'photos.id')
            ->toBase()
            ->select(['collection_photo.photo_id', 'collection_photo.album_id']);

        foreach ([$owners, $collected] as $rows) {
            foreach ($rows->cursor() as $row) {
                $albumIds[(int) $row->photo_id][] = (int) $row->album_id;
                $distinctAlbumIds[(int) $row->album_id] = true;
            }
        }

        // Like Photo::album(), which the right to edit a photo looks at: with albums in the trash. Those show no photos.
        $albums = Album::withTrashed()->whereIntegerInRaw('albums.id', array_keys($distinctAlbumIds))->get()->keyBy('id');
        $open = $albums->filter(fn (Album $album) => ! $album->trashed() && AlbumAccess::canView($user, $album))->all();

        $undecided = array_filter($ids, fn (int $id) => array_intersect_key(array_flip($albumIds[$id] ?? []), $open) === []);
        $hidden = array_fill_keys($undecided, true);

        foreach (array_chunk($undecided, self::CHUNK) as $chunk) {
            foreach ($user->favoritePhotos()->whereIntegerInRaw('photos.id', $chunk)->get() as $photo) {
                $photo->setRelation('album', $albums->get($photo->album_id));
                $photo->setRelation('collections', new Collection(array_values(array_filter(
                    array_map(fn (int $id) => $id === $photo->album_id ? null : $albums->get($id), $albumIds[$photo->id] ?? []),
                ))));

                if ($user->can('update', $photo)) {
                    unset($hidden[$photo->id]);
                }
            }
        }

        return array_values(array_filter($ids, fn (int $id) => ! isset($hidden[$id])));
    }

    /** @return BelongsToMany<Photo, User> $user's favourites, the most recently liked first */
    private static function newestFirst(User $user): BelongsToMany
    {
        return $user->favoritePhotos()
            ->orderByPivot('created_at', 'desc')
            ->orderByPivot('id', 'desc');
    }
}
