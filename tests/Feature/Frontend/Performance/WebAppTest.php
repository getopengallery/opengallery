<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the web app manifest', function (string $size) {
    performanceGallery($size);

    $measured = recordPerformance('frontend', 'manifest', $size, 'guest', PerformanceProbe::request(route('web-app.manifest')));
    expect($measured['status'])->toBe(200);
})->with(['small', 'large']);
