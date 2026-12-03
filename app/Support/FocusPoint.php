<?php

namespace App\Support;

/**
 * The spot of a photo that should stay in view wherever the photo is cut to
 * another shape, in percent of its width and height (as shown, upright). Set
 * in the admin's focus dialog (<x-focus-dialog>, Alpine component
 * "ogFocusDialog") and used for album covers (Album::coverFocus()): every
 * theme and every tile shape keeps the same spot in view.
 */
final readonly class FocusPoint
{
    private function __construct(
        public float $x,
        public float $y,
    ) {}

    /** A focus point from {x, y} (an array or its JSON), or null when missing or outside the photo. */
    public static function from(mixed $value): ?self
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (! is_array($value) || ! isset($value['x'], $value['y']) || ! is_numeric($value['x']) || ! is_numeric($value['y'])) {
            return null;
        }

        $x = (float) $value['x'];
        $y = (float) $value['y'];

        if ($x < 0 || $x > 100 || $y < 0 || $y > 100) {
            return null;
        }

        return new self(round($x, 2), round($y, 2));
    }

    /**
     * A focus point as stored for an album cover: {photo, x, y}, or null when
     * $value is none or was set for another photo than $photoId.
     *
     * @return array{photo: int, x: float, y: float}|null
     */
    public static function forPhoto(mixed $value, mixed $photoId): ?array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        $focus = self::from($decoded);

        if (! $focus || ! filled($photoId) || (int) ($decoded['photo'] ?? 0) !== (int) $photoId) {
            return null;
        }

        return ['photo' => (int) $photoId, ...$focus->toArray()];
    }

    /** @return array{x: float, y: float} */
    public function toArray(): array
    {
        return ['x' => $this->x, 'y' => $this->y];
    }

    /** Whether this is the middle, which object-fit: cover shows anyway. */
    public function isCentre(): bool
    {
        return abs($this->x - 50) < 0.01 && abs($this->y - 50) < 0.01;
    }

    /**
     * The window of a photo ($imageRatio = width / height) cut to a box of
     * $boxRatio, as fractions of the photo, centred on this point as far as
     * the photo's edges allow.
     *
     * @return array{x: float, y: float, w: float, h: float}
     */
    public function window(float $imageRatio, float $boxRatio): array
    {
        [$width, $height] = $imageRatio > $boxRatio ? [$boxRatio / $imageRatio, 1.0] : [1.0, $imageRatio / $boxRatio];

        return [
            'x' => min(max($this->x / 100 - $width / 2, 0), 1 - $width),
            'y' => min(max($this->y / 100 - $height / 2, 0), 1 - $height),
            'w' => $width,
            'h' => $height,
        ];
    }

    /**
     * The CSS object-position that keeps this point in view in a box of
     * $boxRatio, for an <img> with object-fit: cover. Exact for that shape,
     * and close for any other.
     */
    public function objectPosition(float $imageRatio, float $boxRatio): string
    {
        ['x' => $x, 'y' => $y, 'w' => $width, 'h' => $height] = $this->window($imageRatio, $boxRatio);

        // The share of the overflow left of (above) the window; the point itself where nothing overflows.
        $left = $width < 0.9999 ? $x / (1 - $width) * 100 : $this->x;
        $top = $height < 0.9999 ? $y / (1 - $height) * 100 : $this->y;

        // "+ 0.0" turns -0.0 into 0.0, so no "-0%".
        $percent = fn (float $value): string => rtrim(rtrim(number_format(round($value, 2) + 0.0, 2, '.', ''), '0'), '.').'%';

        return $percent($left).' '.$percent($top);
    }
}
