<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the layout around a plain page', function (string $size) {
    $gallery = performanceGallery($size);

    $measured = recordPerformance('frontend', 'layout-login', $size, 'guest', PerformanceProbe::request(route('login')));
    expect($measured['status'])->toBe(200);

    foreach (['guest' => null, 'member' => $gallery->member, 'admin' => $gallery->admin] as $who => $user) {
        $measured = recordPerformance('frontend', 'layout-offline', $size, $who, PerformanceProbe::request(route('web-app.offline'), $user));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);
