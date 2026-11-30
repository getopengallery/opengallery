<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the extension and documentation pages', function (string $size) {
    $gallery = performanceGallery($size);
    $pages = [
        'themes' => '/admin/themes',
        'theme-settings' => '/admin/themes/settings',
        'plugins' => '/admin/plugins',
        'documentation' => '/admin/documentation',
        'documentation-guide' => '/admin/documentation?doc=user/administration/dashboard',
        'licenses' => '/admin/licenses',
    ];

    foreach ($pages as $name => $url) {
        $measured = recordPerformance('backend', "extensions-{$name}", $size, 'superadmin', PerformanceProbe::request($url, $gallery->superAdmin));
        expect($measured['status'])->toBeIn([200, 302]);
    }

    foreach (['admin' => $gallery->admin, 'moderator' => $gallery->moderator] as $who => $user) {
        $measured = recordPerformance('backend', 'extensions-documentation', $size, $who, PerformanceProbe::request('/admin/documentation', $user));
        expect($measured['status'])->toBeIn([200, 403]);
    }
})->with(['small', 'large']);
