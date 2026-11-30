<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the statistics page', function (string $size) {
    $gallery = performanceGallery($size);
    $cold = fn () => PerformanceProbe::forgetStatistics();

    $measured = recordPerformance('backend', 'statistics-cold', $size, 'superadmin', PerformanceProbe::request('/admin/statistics', $gallery->superAdmin, beforeEach: $cold));
    expect($measured['status'])->toBe(200);

    $measured = recordPerformance('backend', 'statistics-warm', $size, 'superadmin', PerformanceProbe::request('/admin/statistics', $gallery->superAdmin));
    expect($measured['status'])->toBe(200);

    foreach (['admin' => $gallery->admin, 'moderator' => $gallery->moderator] as $who => $user) {
        $measured = recordPerformance('backend', 'statistics-warm', $size, $who, PerformanceProbe::request('/admin/statistics', $user));
        expect($measured['status'])->toBeIn([200, 403]);
    }
})->with(['small', 'large']);

test('changing the statistics period and calendar', function (string $size) {
    $gallery = performanceGallery($size);
    $cold = fn () => PerformanceProbe::forgetStatistics();

    $measured = recordPerformance('backend', 'statistics-range-cold', $size, 'superadmin', PerformanceProbe::livewire('/admin/statistics', $gallery->superAdmin, 'Statistics', calls: [['method' => 'setRange', 'params' => [90]]], beforeEach: $cold));
    expectLivewireUpdated($measured);

    $measured = recordPerformance('backend', 'statistics-range-warm', $size, 'superadmin', PerformanceProbe::livewire('/admin/statistics', $gallery->superAdmin, 'Statistics', calls: [['method' => 'setRange', 'params' => [90]]]));
    expectLivewireUpdated($measured);

    $measured = recordPerformance('backend', 'statistics-calendar-guests-cold', $size, 'superadmin', PerformanceProbe::livewire('/admin/statistics', $gallery->superAdmin, 'Statistics', calls: [['method' => 'setCalendar', 'params' => ['guests']]], beforeEach: $cold));
    expectLivewireUpdated($measured);
})->with(['small', 'large']);
