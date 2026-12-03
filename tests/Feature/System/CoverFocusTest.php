<?php

use App\Models\Album;
use App\Support\FocusPoint;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('gallery'));

describe('reading a focus point', function () {
    it('accepts an array or its JSON, within the photo, and rounds to two decimals', function (mixed $value) {
        expect(FocusPoint::from($value)?->toArray())->toBe(['x' => 10.12, 'y' => 100.0]);
    })->with([
        'array' => [['x' => 10.123, 'y' => '100']],
        'JSON' => ['{"x":10.123,"y":100}'],
    ]);

    it('rejects what is missing, not numeric or outside the photo', function (mixed $value) {
        expect(FocusPoint::from($value))->toBeNull();
    })->with([
        'nothing' => [null],
        'no JSON' => ['not json'],
        'a part missing' => [['x' => 10]],
        'not a number' => [['x' => 'a', 'y' => 10]],
        'negative' => [['x' => -0.1, 'y' => 10]],
        'past the edge' => [['x' => 10, 'y' => 100.1]],
    ]);

    it('keeps a stored point only for the photo it was set for', function () {
        $point = ['photo' => 7, 'x' => 10, 'y' => 20.5];

        expect(FocusPoint::forPhoto($point, 7))->toBe(['photo' => 7, 'x' => 10.0, 'y' => 20.5])
            ->and(FocusPoint::forPhoto(json_encode($point), '7'))->not->toBeNull()
            ->and(FocusPoint::forPhoto($point, 8))->toBeNull()
            ->and(FocusPoint::forPhoto($point, null))->toBeNull()
            ->and(FocusPoint::forPhoto([...$point, 'x' => 101], 7))->toBeNull();
    });
});

describe('keeping a point in view', function () {
    it('moves a landscape photo sideways in a square box', function () {
        // A 3:2 photo in a square box shows two thirds of its width.
        expect(FocusPoint::from(['x' => 50, 'y' => 30])->objectPosition(1.5, 1))->toBe('50% 30%')
            ->and(FocusPoint::from(['x' => 40, 'y' => 30])->objectPosition(1.5, 1))->toBe('20% 30%');
    });

    it('moves a portrait photo up and down in a 3:2 box', function () {
        // A 2:3 photo in a 3:2 box shows 4/9 of its height.
        expect(FocusPoint::from(['x' => 70, 'y' => 30])->objectPosition(2 / 3, 1.5))->toBe('70% 14%');
    });

    it('stops at the edges of the photo', function () {
        expect(FocusPoint::from(['x' => 0, 'y' => 0])->objectPosition(1.5, 1))->toBe('0% 0%')
            ->and(FocusPoint::from(['x' => 100, 'y' => 100])->objectPosition(1.5, 1))->toBe('100% 100%')
            ->and(FocusPoint::from(['x' => 10, 'y' => 5])->objectPosition(2 / 3, 1.5))->toBe('10% 0%')
            ->and(FocusPoint::from(['x' => 10, 'y' => 95])->objectPosition(2 / 3, 1.5))->toBe('10% 100%');
    });

    it('knows the middle', function () {
        expect(FocusPoint::from(['x' => 50, 'y' => 50])->isCentre())->toBeTrue()
            ->and(FocusPoint::from(['x' => 50, 'y' => 51])->isCentre())->toBeFalse();
    });
});

describe('an album cover', function () {
    it('gets the style of its focus point for the box it is shown in', function () {
        $album = Album::factory()->create();
        $photo = galleryPhoto($album, width: 240, height: 160);
        $album->update(['cover_photo_id' => $photo->id, 'cover_focus' => ['photo' => $photo->id, 'x' => 40, 'y' => 30]]);

        expect($album->fresh()->coverFocusStyle(1))->toBe('object-position: 20% 30%;')
            ->and($album->fresh()->coverFocusStyle(1.5))->toBe('object-position: 40% 30%;');
    });

    it('has no style without a point, for the middle or without a cover', function () {
        $album = Album::factory()->create();
        $photo = galleryPhoto($album);
        $album->update(['cover_photo_id' => $photo->id]);

        expect($album->fresh()->coverFocus())->toBeNull()
            ->and($album->fresh()->coverFocusStyle(1))->toBeNull();

        $album->update(['cover_focus' => ['photo' => $photo->id, 'x' => 50, 'y' => 50]]);

        expect($album->fresh()->coverFocus()?->isCentre())->toBeTrue()
            ->and($album->fresh()->coverFocusStyle(1))->toBeNull();

        $album->update(['cover_photo_id' => null, 'cover_focus' => ['photo' => $photo->id, 'x' => 10, 'y' => 10]]);

        expect($album->fresh()->coverFocus())->toBeNull()
            ->and($album->fresh()->coverFocusStyle(1))->toBeNull();
    });

    it('ignores a point set for another photo, even if that photo comes back', function () {
        $album = Album::factory()->create();
        [$first, $second] = [galleryPhoto($album), galleryPhoto($album)];
        $album->update(['cover_photo_id' => $first->id, 'cover_focus' => ['photo' => $first->id, 'x' => 10, 'y' => 10]]);
        expect($album->fresh()->coverFocus())->not->toBeNull();

        $album->updateQuietly(['cover_photo_id' => $second->id]);
        expect($album->fresh()->coverFocus())->toBeNull();

        $album->updateQuietly(['cover_photo_id' => $first->id]);
        expect($album->fresh()->coverFocus())->not->toBeNull();
    });

    it('ignores a stored point outside the photo', function () {
        $album = Album::factory()->create();
        $photo = galleryPhoto($album);
        $album->update(['cover_photo_id' => $photo->id, 'cover_focus' => ['photo' => $photo->id, 'x' => 150, 'y' => 10]]);

        expect($album->fresh()->coverFocus())->toBeNull();
    });
});
