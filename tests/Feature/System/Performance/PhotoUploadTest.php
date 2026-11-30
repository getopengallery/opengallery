<?php

use App\Actions\AddPhotoToAlbum;
use App\Models\Photo;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('storing an uploaded photo', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['12mp' => [4000, 3000], '24mp' => [6000, 4000]] as $name => [$width, $height]) {
        $path = noisyImageFile($width, $height);

        $measured = recordPerformance('system', "photo-upload-{$name}", $size, 'uploader', PerformanceProbe::work(
            fn () => app(AddPhotoToAlbum::class)->handle($gallery->topAlbum, $path, "audit-{$name}.jpg", $gallery->uploader)->id,
            runs: 0,
        ));
        $photo = Photo::query()->find($measured['result']);
        expect($photo)->not->toBeNull()
            ->and($photo->getFirstMedia(Photo::COLLECTION))->not->toBeNull();
    }
})->with(['small', 'large']);
