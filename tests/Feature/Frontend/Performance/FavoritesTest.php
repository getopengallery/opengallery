<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the favorites page', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['member' => $gallery->member, 'admin' => $gallery->admin] as $who => $user) {
        $measured = recordPerformance('frontend', 'favorites', $size, $who, PerformanceProbe::request(route('favorites.index'), $user));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);
