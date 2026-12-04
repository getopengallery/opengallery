<?php

namespace Plugins\FaceTagging;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Plugins\FaceTagging\Models\Persona;

/** Finds the person a face looks like. */
class Matcher
{
    /**
     * shortcut: a person is compared through its 10 newest confirmed faces, one
     * by one in PHP; use clustering or a vector index when libraries reach many
     * thousands of faces.
     */
    private const EXEMPLARS = 10;

    /** People read together, which bounds the memory one comparison needs. */
    private const CHUNK = 50;

    /**
     * The person each face matches best among $personas, if one reaches the threshold.
     *
     * @param  array<int, array<int, float>>  $vectors  decoded descriptors keyed by face id
     * @param  Builder<Persona>  $personas
     * @return array<int, int> face id => persona id
     */
    public static function match(array $vectors, Builder $personas): array
    {
        if ($vectors === []) {
            return [];
        }

        $threshold = FaceTagging::matchThreshold();
        $best = [];

        $personas
            ->with(['faces' => fn ($faces) => $faces->where('confirmed', true)->whereNotNull('embedding')->latest('id')->limit(self::EXEMPLARS)])
            ->chunkById(self::CHUNK, function (Collection $chunk) use ($vectors, $threshold, &$best): void {
                foreach ($chunk as $persona) {
                    foreach ($persona->faces as $exemplar) {
                        $other = Embedding::decode($exemplar->embedding);

                        foreach ($vectors as $faceId => $vector) {
                            $similarity = Embedding::similarity($vector, $other);

                            if ($similarity >= $threshold && $similarity > ($best[$faceId][1] ?? -1)) {
                                $best[$faceId] = [$persona->id, $similarity];
                            }
                        }
                    }
                }
            });

        return array_map(fn (array $match): int => $match[0], $best);
    }
}
