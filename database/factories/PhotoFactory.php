<?php

namespace Database\Factories;

use App\Models\Album;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Photo>
 */
class PhotoFactory extends Factory
{
    /** Stores the photo in $album, which owns it. */
    public function inAlbum(Album $album): static
    {
        return $this->state(['album_id' => $album->id])->afterCreating(function (Photo $photo) use ($album) {
            if ($album->cover_photo_id === null) {
                $album->updateQuietly(['cover_photo_id' => $photo->id]);
            }
        });
    }

    /** Also lists the photo in $collection, which only refers to it. */
    public function inCollection(Album $collection): static
    {
        return $this->afterCreating(fn (Photo $photo) => $collection->addPhotos($photo));
    }

    public function definition(): array
    {
        return [
            'album_id' => Album::factory(),
            'title' => fake()->words(2, true),
        ];
    }
}
