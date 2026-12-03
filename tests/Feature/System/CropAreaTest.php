<?php

use App\Support\CropArea;

describe('reading a crop', function () {
    it('accepts an array or its JSON and rounds to two decimals', function (mixed $value) {
        expect(CropArea::from($value)?->toArray())->toBe(['x' => 10.12, 'y' => 20.0, 'w' => 50.5, 'h' => 30.0]);
    })->with([
        'array' => [['x' => 10.123, 'y' => 20, 'w' => '50.5', 'h' => 30]],
        'JSON' => ['{"x":10.123,"y":20,"w":50.5,"h":30}'],
    ]);

    it('rejects what is missing, not numeric, too small or outside the image', function (mixed $value) {
        expect(CropArea::from($value))->toBeNull();
    })->with([
        'nothing' => [null],
        'no JSON' => ['not json'],
        'a part missing' => [['x' => 0, 'y' => 0, 'w' => 50]],
        'not a number' => [['x' => 'a', 'y' => 0, 'w' => 50, 'h' => 50]],
        'negative start' => [['x' => -1, 'y' => 0, 'w' => 50, 'h' => 50]],
        'under 1% wide' => [['x' => 0, 'y' => 0, 'w' => 0.9, 'h' => 50]],
        'past the right edge' => [['x' => 60, 'y' => 0, 'w' => 60, 'h' => 50]],
        'past the bottom edge' => [['x' => 0, 'y' => 60, 'w' => 50, 'h' => 60]],
    ]);

    it('forgives browser rounding at the edge, within the image', function () {
        expect(CropArea::from(['x' => 50, 'y' => 0, 'w' => 50.04, 'h' => 100])->toArray())->toBe(['x' => 50.0, 'y' => 0.0, 'w' => 50.0, 'h' => 100.0])
            ->and(CropArea::from(['x' => 50, 'y' => 0, 'w' => 50.2, 'h' => 100]))->toBeNull();
    });

    it('turns percent into pixels without leaving the image', function () {
        expect(CropArea::from(['x' => 25, 'y' => 0, 'w' => 50, 'h' => 100])->inPixels(800, 400))->toBe(['x' => 200, 'y' => 0, 'width' => 400, 'height' => 400])
            ->and(CropArea::from(['x' => 99, 'y' => 99, 'w' => 1.04, 'h' => 1])->inPixels(800, 400))->toBe(['x' => 792, 'y' => 396, 'width' => 8, 'height' => 4]);
    });
});
