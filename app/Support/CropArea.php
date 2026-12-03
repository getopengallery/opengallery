<?php

namespace App\Support;

/**
 * The part of an image someone chose to keep, in percent of the image's
 * width and height (as the image is shown, upright). Chosen in the browser
 * with the crop dialog (<x-crop-dialog>, Alpine component "ogCropDialog")
 * and applied to profile pictures (Avatars::store()).
 */
final readonly class CropArea
{
    /** Smallest side, in percent, so a crop never becomes a few pixels wide. */
    public const MIN_SIZE = 1;

    /** Rounding the browser may add at the edges, in percent. */
    private const TOLERANCE = 0.05;

    private function __construct(
        public float $x,
        public float $y,
        public float $width,
        public float $height,
    ) {}

    /**
     * A crop from {x, y, w, h} (an array or its JSON), or null when missing
     * or outside the image.
     */
    public static function from(mixed $value): ?self
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (! is_array($value)) {
            return null;
        }

        $numbers = [];

        foreach (['x', 'y', 'w', 'h'] as $key) {
            if (! isset($value[$key]) || ! is_numeric($value[$key])) {
                return null;
            }

            $numbers[$key] = (float) $value[$key];
        }

        ['x' => $x, 'y' => $y, 'w' => $width, 'h' => $height] = $numbers;

        if ($x < 0 || $y < 0 || $width < self::MIN_SIZE || $height < self::MIN_SIZE
            || $x + $width > 100 + self::TOLERANCE || $y + $height > 100 + self::TOLERANCE) {
            return null;
        }

        return new self(
            round($x, 2),
            round($y, 2),
            round(min($width, 100 - $x), 2),
            round(min($height, 100 - $y), 2),
        );
    }

    /**
     * Validation rules for a crop sent as $field[x], $field[y], $field[w],
     * $field[h] (all optional together).
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $field): array
    {
        return [
            $field => ['nullable', 'array:x,y,w,h', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_array($value) && self::from($value) === null) {
                    $fail(__('The chosen area is outside the image.'));
                }
            }],
            "{$field}.x" => ['required_with:'.$field, 'numeric'],
            "{$field}.y" => ['required_with:'.$field, 'numeric'],
            "{$field}.w" => ['required_with:'.$field, 'numeric'],
            "{$field}.h" => ['required_with:'.$field, 'numeric'],
        ];
    }

    /** @return array{x: float, y: float, w: float, h: float} */
    public function toArray(): array
    {
        return ['x' => $this->x, 'y' => $this->y, 'w' => $this->width, 'h' => $this->height];
    }

    /**
     * The crop in pixels of an image of $imageWidth × $imageHeight.
     *
     * @return array{x: int, y: int, width: int, height: int}
     */
    public function inPixels(int $imageWidth, int $imageHeight): array
    {
        // At least one pixel stays inside the image, even for a tiny one.
        $x = min($imageWidth - 1, (int) round($this->x / 100 * $imageWidth));
        $y = min($imageHeight - 1, (int) round($this->y / 100 * $imageHeight));

        return [
            'x' => $x,
            'y' => $y,
            'width' => max(1, min($imageWidth - $x, (int) round($this->width / 100 * $imageWidth))),
            'height' => max(1, min($imageHeight - $y, (int) round($this->height / 100 * $imageHeight))),
        ];
    }
}
