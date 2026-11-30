<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the content pages', function (string $size) {
    $gallery = performanceGallery($size);
    $record = $gallery->page;

    foreach (['superadmin' => $gallery->superAdmin, 'admin' => $gallery->admin, 'moderator' => $gallery->moderator, 'uploader' => $gallery->uploader] as $who => $user) {
        $measured = recordPerformance('backend', 'pages-list', $size, $who, PerformanceProbe::request('/admin/pages', $user));
        expect($measured['status'])->toBeIn([200, 403]);
    }

    foreach (['pages-edit' => "/admin/pages/{$record->getRouteKey()}/edit", 'pages-create' => '/admin/pages/create'] as $name => $url) {
        $measured = recordPerformance('backend', $name, $size, 'superadmin', PerformanceProbe::request($url, $gallery->superAdmin));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);

test('searching and paging the pages list', function (string $size) {
    $gallery = performanceGallery($size);
    $updates = [
        'search' => [['tableSearch' => 'About'], []],
        'page-2' => [[], [['method' => 'gotoPage', 'params' => [2]]]],
        'sort' => [[], [['method' => 'sortTable', 'params' => ['title']]]],
    ];

    foreach ($updates as $name => [$changes, $calls]) {
        $measured = recordPerformance('backend', "pages-list-{$name}", $size, 'superadmin', PerformanceProbe::livewire('/admin/pages', $gallery->superAdmin, 'ListPages', $changes, $calls));
        expectLivewireUpdated($measured);
    }
})->with(['small', 'large']);
