<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the notifications page', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['member' => $gallery->member, 'admin' => $gallery->admin] as $who => $user) {
        $measured = recordPerformance('frontend', 'notifications', $size, $who, PerformanceProbe::request(route('notifications.index'), $user));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);
