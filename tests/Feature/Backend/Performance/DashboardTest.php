<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the dashboard with cold and warm caches', function (string $size) {
    $gallery = performanceGallery($size);
    $cold = function (): void {
        PerformanceProbe::forgetStatistics();
        DB::table('cache')->where('key', 'like', '%dashboard.site-health%')->delete();
    };

    $measured = recordPerformance('backend', 'dashboard-cold', $size, 'superadmin', PerformanceProbe::request('/admin', $gallery->superAdmin, beforeEach: $cold));
    expect($measured['status'])->toBe(200);

    $measured = recordPerformance('backend', 'dashboard-warm', $size, 'superadmin', PerformanceProbe::request('/admin', $gallery->superAdmin));
    expect($measured['status'])->toBe(200);

    foreach (['admin' => $gallery->admin, 'moderator' => $gallery->moderator, 'uploader' => $gallery->uploader] as $who => $user) {
        $measured = recordPerformance('backend', 'dashboard-warm', $size, $who, PerformanceProbe::request('/admin', $user));
        expect($measured['status'])->toBeIn([200, 403]);
    }
})->with(['small', 'large']);

test('a dashboard widget updates itself', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['RecentActivity', 'LibraryOverview', 'MembersOverview', 'YourAlbums', 'AlbumsNeedingAttention', 'SiteHealth', 'PopularAlbums', 'RecentUploads'] as $widget) {
        $measured = recordPerformance('backend', "dashboard-widget-{$widget}", $size, 'superadmin', PerformanceProbe::livewire('/admin', $gallery->superAdmin, "Widgets\\{$widget}", calls: [['method' => '$refresh']]));
        expectLivewireUpdated($measured);
    }
})->with(['small', 'large']);

test('the lazy dashboard parts load after the page', function (string $size) {
    $gallery = performanceGallery($size);
    $cold = fn () => PerformanceProbe::forgetStatistics();

    $measured = recordPerformance('backend', 'dashboard-lazy-trends-cold', $size, 'superadmin', PerformanceProbe::livewire('/admin', $gallery->superAdmin, 'Widgets\ActivityTrends', calls: [['method' => '__lazyLoad']], beforeEach: $cold));
    expectLivewireUpdated($measured);

    $measured = recordPerformance('backend', 'dashboard-lazy-trends-warm', $size, 'superadmin', PerformanceProbe::livewire('/admin', $gallery->superAdmin, 'Widgets\ActivityTrends', calls: [['method' => '__lazyLoad']]));
    expectLivewireUpdated($measured);
})->with(['small', 'large']);
