<?php

namespace Plugins\FaceTagging;

/** A face descriptor: 1024 numbers, stored with length 1 as base64 of little-endian float32. */
class Embedding
{
    public const DIMENSIONS = 1024;

    /** The length of DIMENSIONS float32 values in base64. */
    public const ENCODED_LENGTH = 5464;

    /** The stored form of what the browser sent, or null when it is not a usable descriptor. */
    public static function normalize(string $encoded): ?string
    {
        $bytes = base64_decode($encoded, true);

        if ($bytes === false || strlen($bytes) !== self::DIMENSIONS * 4) {
            return null;
        }

        $values = unpack('g*', $bytes);
        $length = sqrt(array_sum(array_map(fn (float $value): float => $value * $value, $values)));

        if (! is_finite($length) || $length <= 0) {
            return null;
        }

        return base64_encode(pack('g*', ...array_map(fn (float $value): float => $value / $length, array_values($values))));
    }

    /** @return array<int, float> */
    public static function decode(string $stored): array
    {
        return unpack('g*', base64_decode($stored));
    }

    /**
     * Cosine similarity of two decoded descriptors, from -1 to 1.
     *
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     */
    public static function similarity(array $a, array $b): float
    {
        $sum = 0.0;

        foreach ($a as $index => $value) {
            $sum += $value * $b[$index];
        }

        return $sum;
    }
}
