<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the profile page', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['member' => $gallery->member, 'admin' => $gallery->admin] as $who => $user) {
        $measured = recordPerformance('frontend', 'profile', $size, $who, PerformanceProbe::request(route('profile.edit'), $user));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);
