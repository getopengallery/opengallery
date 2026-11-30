<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the my albums page', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['member' => $gallery->member, 'uploader' => $gallery->uploader, 'admin' => $gallery->admin] as $who => $user) {
        $measured = recordPerformance('frontend', 'my-albums', $size, $who, PerformanceProbe::request(route('dashboard'), $user));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);
