<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('robots.txt and the sitemap', function (string $size) {
    performanceGallery($size);

    $measured = recordPerformance('frontend', 'robots', $size, 'guest', PerformanceProbe::request(route('search.robots')));
    expect($measured['status'])->toBe(200);

    $measured = recordPerformance('frontend', 'sitemap', $size, 'guest', PerformanceProbe::request(route('search.sitemap')));
    expect($measured['status'])->toBe(200);
})->with(['small', 'large']);
