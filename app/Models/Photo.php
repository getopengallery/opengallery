<?php

namespace App\Models;

use App\Enums\Permission;
use App\Models\Pivots\CollectionPhoto;
use App\Models\Pivots\PhotoTag;
use App\Support\PhotoMoves;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Metadata row for one image. The binary itself (plus thumbnails) is managed
 * by spatie/laravel-medialibrary in the "original" collection.
 */
#[Fillable(['album_id', 'uploader_id', 'license_id', 'title', 'description', 'taken_at', 'width', 'height', 'exif'])]
class Photo extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, SoftDeletes;

    public const COLLECTION = 'original';

    protected function casts(): array
    {
        return [
            'taken_at' => 'datetime',
            'exif' => 'array',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION)
            ->singleFile()
            ->useDisk(config('gallery.media_disk'))
            ->acceptsMimeTypes(config('gallery.accepted_mime_types'));
    }

    /** EXIF orientations of photos stored a quarter turn off: shown upright, so width and height swap. */
    public const TURNED_ORIENTATIONS = [6, 8];

    /** WebP quality of the conversions (GD's own default; set so Imagick gives the same). */
    public const CONVERSION_QUALITY = 80;

    /** Type of every conversion (registerMediaConversions()). */
    public const CONVERSION_MIME_TYPE = 'image/webp';

    /** Longest side of each conversion, in pixels: lightbox, grids on large screens, grids on phones. */
    public const CONVERSION_SIZES = ['preview' => 1920, 'thumb' => 720, 'small' => 360];

    /**
     * Conversions are not run through the media library's image optimizers:
     * cwebp & co. re-encode the finished WebP at a higher quality, which made
     * files larger (up to twice the size) and uploads seconds slower.
     *
     * `preview` comes first: thumb and small are made from it
     * (App\Support\ConversionsFromPreview), so the original is decoded once.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        foreach (self::CONVERSION_SIZES as $name => $size) {
            // The image library turns photos upright by their EXIF orientation when it loads them.
            $conversion = $this->addMediaConversion($name)
                ->fit(Fit::Max, $size, $size)
                ->format('webp')
                ->quality(self::CONVERSION_QUALITY)
                ->nonOptimized();

            if (! config('gallery.queue_conversions')) {
                $conversion->nonQueued();
            }
        }
    }

    /**
     * The album that owns this photo: its file is stored in that album's
     * folder. Includes an album in the trash, so the admin can still show it.
     *
     * @return BelongsTo<Album, $this>
     */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class)->withTrashed()->sharingPaths();
    }

    /**
     * Collections that refer to this photo. Includes collections in the trash.
     *
     * @return BelongsToMany<Album, $this, CollectionPhoto>
     */
    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Album::class, 'collection_photo', 'photo_id', 'album_id')
            ->using(CollectionPhoto::class)
            ->withPivot('sort_order')
            ->withTrashed()
            ->sharingPaths();
    }

    /**
     * The album that owns this photo and the collections that refer to it,
     * trashed ones included: everywhere it can be seen from.
     *
     * @return Collection<int, Album>
     */
    public function containingAlbums(): Collection
    {
        // One query for both when neither is loaded yet (every thumbnail MediaController serves asks this).
        if (! $this->relationLoaded('album') && ! $this->relationLoaded('collections') && $this->exists) {
            $albums = Album::withTrashed()->sharingPaths()
                ->where(fn (Builder $query) => $query
                    ->whereKey($this->album_id)
                    ->orWhereIn('id', DB::table('collection_photo')->select('album_id')->where('photo_id', $this->id)))
                ->get();

            $this->setRelation('album', $albums->firstWhere('id', $this->album_id));
            $this->setRelation('collections', $albums->reject(fn (Album $album) => $album->id === $this->album_id)->values());
        }

        return (new Collection(array_filter([$this->album])))->concat($this->collections)->unique('id')->values();
    }

    /**
     * Moves this photo into another album, files included.
     *
     * @see PhotoMoves::move()
     */
    public function moveToAlbum(Album $album): void
    {
        PhotoMoves::move($album, [$this->id]);
        $this->refresh();
    }

    /**
     * Tags set on the photo itself; those from its albums are worked out when
     * needed (App\Support\Tagging).
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->using(PhotoTag::class);
    }

    /** @return Collection<int, Album> the album and collections it is in that are not in the trash (nor switched off) */
    public function activeAlbums(): Collection
    {
        return $this->containingAlbums()->reject(fn (Album $album) => $album->trashed() || $album->isSwitchedOff())->values();
    }

    /** @return HasMany<Album, $this> albums that use this photo as their cover */
    public function coverOf(): HasMany
    {
        return $this->hasMany(Album::class, 'cover_photo_id');
    }

    /**
     * Photos $user may see in the media library: everything for staff who may
     * view any album, otherwise photos in albums or collections they can see
     * plus their own uploads.
     *
     * @param  Builder<Photo>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->can(Permission::ViewAnyAlbum->value)) {
            return;
        }

        // The albums they may list are worked out once (trashed ones count). Collaborator roles do not
        // count: they give access on the site, not photos to reuse in the admin.
        $listable = Album::withTrashed()->listableFor($user, false)->select('albums.id');

        $query->where(fn (Builder $q) => $q
            ->where($q->qualifyColumn('uploader_id'), $user->id)
            ->orWhereIn($q->qualifyColumn('album_id'), $listable)
            ->orWhereIn($q->qualifyColumn('id'), DB::table('collection_photo')->select('photo_id')->whereIn('album_id', $listable)));
    }

    /**
     * Photos $user may add to an album or collection or make a cover: the ones
     * they may already edit (PhotoPolicy::update() in SQL). Being able to see a
     * photo is not enough, or anyone with a view of a restricted album could
     * copy its photos into their own public collection and gain the original
     * file and edit rights through it. Pages are different: a photo placed on
     * one is only shown there (Page::unusablePhotoIds()).
     *
     * @param  Builder<Photo>  $query
     */
    public function scopeReusableBy(Builder $query, User $user): void
    {
        if ($user->can(Permission::EditAnyAlbum->value)) {
            return;
        }

        $ownAlbums = Album::withTrashed()->where('owner_id', $user->id)->select('albums.id');

        $query->where(fn (Builder $q) => $q
            ->where($q->qualifyColumn('uploader_id'), $user->id)
            ->orWhereIn($q->qualifyColumn('album_id'), $ownAlbums));
    }

    /**
     * Photos $user may move to the trash, restore or delete permanently
     * (PhotoPolicy::delete() in SQL): their own uploads, and photos in an album
     * they may edit (trashed ones included). Trashed photos are only listed for
     * these people.
     *
     * @param  Builder<Photo>  $query
     */
    public function scopeTrashableBy(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q
            ->where($q->qualifyColumn('uploader_id'), $user->id)
            ->orWhere(fn (Builder $managed) => $user->can(Permission::EditAnyAlbum->value)
                ? $managed->whereNotNull($managed->qualifyColumn('album_id'))
                : $managed->whereIn($managed->qualifyColumn('album_id'), Album::withTrashed()->where('owner_id', $user->id)->select('albums.id'))));
    }

    /**
     * Photos an album owns or a collection refers to, among the given albums
     * (ids or a query selecting ids).
     *
     * @param  Builder<Photo>  $query
     * @param  mixed  $albumIds  list of ids, or a query selecting album ids
     */
    public function scopeInAlbums(Builder $query, mixed $albumIds): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereIn($q->qualifyColumn('album_id'), $albumIds)
            ->orWhereIn($q->qualifyColumn('id'), DB::table('collection_photo')->select('photo_id')->whereIn('album_id', $albumIds)));
    }

    /**
     * Width divided by height, as the photo is shown (upright). 1.5 while
     * the size is unknown. Grids use it to keep each photo's shape.
     */
    public function aspectRatio(): float
    {
        return $this->width && $this->height ? round($this->width / $this->height, 4) : 1.5;
    }

    /** The original file (media library item), if present. */
    public function original(): ?Media
    {
        return $this->getFirstMedia(self::COLLECTION);
    }

    /**
     * Address of a conversion of the original ("thumb" or "preview"), served
     * by MediaController, which decides who gets the file. Null while the
     * conversion is not generated yet.
     */
    public function mediaUrl(string $conversion): ?string
    {
        $media = $this->original();

        return $media?->hasGeneratedConversion($conversion) ? route('media.show', [$media, $conversion]) : null;
    }

    /**
     * What the media picker hands to MediaPickerField about a chosen photo.
     * `small` is for lists of chosen photos, `thumb` for a single large preview.
     *
     * @return array{id: int, title: ?string, thumb: ?string, small: ?string, ratio: float}
     */
    public function pickerItem(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'thumb' => $this->mediaUrl('thumb'),
            'small' => $this->mediaUrl('small'),
            'ratio' => $this->aspectRatio(),
        ];
    }

    /** @return list<string> the album first, then its collections, e.g. ["Summer camp 2026 › Day 3", "Best of 2026"] */
    public function albumPaths(): array
    {
        return $this->containingAlbums()->map(fn (Album $album) => $album->path())->values()->all();
    }

    protected static function booted(): void
    {
        // Keep album covers pointing at a photo that is actually visible.
        static::deleted(fn (Photo $photo) => $photo->containingAlbums()->each(fn (Album $album) => $album->releaseCover($photo->id)));
        static::restored(fn (Photo $photo) => $photo->containingAlbums()
            ->filter(fn (Album $album) => $album->cover_photo_id === null)
            ->each(fn (Album $album) => $album->updateQuietly(['cover_photo_id' => $photo->id])));
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }

    /**
     * Null when no license was given. Shown only while licensing is on (App\Support\Licensing).
     *
     * @return BelongsTo<License, $this>
     */
    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }
}
