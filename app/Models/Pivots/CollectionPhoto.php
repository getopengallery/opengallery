<?php

namespace App\Models\Pivots;

use App\Models\Album;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A photo's place in a collection. Keeps the collection's cover valid when
 * photos are added or removed, and reports changes made from the photo's side
 * ("Collections: +Best of 2026") to the activity log.
 */
class CollectionPhoto extends Pivot
{
    use RecordsPivotActivity;

    protected $table = 'collection_photo';

    /** "Added at" (created_at) is filled in by the database. */
    public $timestamps = false;

    protected static function booted(): void
    {
        // Linked without a position (e.g. from the photo's Collections field): last, not first, in a hand-sorted collection.
        static::creating(function (CollectionPhoto $link) {
            if (! $link->sort_order) {
                $link->sort_order = (int) static::query()->where('album_id', $link->album_id)->max('sort_order') + 1;
            }
        });

        static::created(function (CollectionPhoto $link) {
            // One query: only a collection without a cover takes the first photo added.
            Album::withTrashed()->whereKey($link->album_id)->whereNull('cover_photo_id')->update(['cover_photo_id' => $link->photo_id]);
        });

        static::deleted(function (CollectionPhoto $link) {
            Album::withTrashed()->whereKey($link->album_id)->where('cover_photo_id', $link->photo_id)->first()?->releaseCover((int) $link->photo_id);
        });
    }
}
