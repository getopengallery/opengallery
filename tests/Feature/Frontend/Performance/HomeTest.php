<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the home page', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['guest' => null, 'member' => $gallery->member, 'admin' => $gallery->admin] as $who => $user) {
        $measured = recordPerformance('frontend', 'home', $size, $who, PerformanceProbe::request(route('home'), $user));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);
