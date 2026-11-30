<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('booting the application', function (string $size) {
    performanceGallery($size);

    $measured = recordPerformance('system', 'boot-up', $size, 'guest', PerformanceProbe::once('/up'));
    expect($measured['status'])->toBe(200)
        ->and($measured['boot_ms'])->toBeGreaterThan(0);

    $measured = recordPerformance('system', 'boot-up-warm', $size, 'guest', PerformanceProbe::request('/up'));
    expect($measured['status'])->toBe(200);
})->with(['small', 'large']);
