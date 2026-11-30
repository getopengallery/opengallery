<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the users pages', function (string $size) {
    $gallery = performanceGallery($size);
    $record = $gallery->member;

    foreach (['superadmin' => $gallery->superAdmin, 'admin' => $gallery->admin, 'moderator' => $gallery->moderator, 'uploader' => $gallery->uploader] as $who => $user) {
        $measured = recordPerformance('backend', 'users-list', $size, $who, PerformanceProbe::request('/admin/users', $user));
        expect($measured['status'])->toBeIn([200, 403]);
    }

    foreach (['users-edit' => "/admin/users/{$record->getRouteKey()}/edit", 'users-create' => '/admin/users/create'] as $name => $url) {
        $measured = recordPerformance('backend', $name, $size, 'superadmin', PerformanceProbe::request($url, $gallery->superAdmin));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);

test('searching and paging the users list', function (string $size) {
    $gallery = performanceGallery($size);
    $updates = [
        'search' => [['tableSearch' => 'Anna'], []],
        'page-2' => [[], [['method' => 'gotoPage', 'params' => [2]]]],
        'sort' => [[], [['method' => 'sortTable', 'params' => ['name']]]],
    ];

    foreach ($updates as $name => [$changes, $calls]) {
        $measured = recordPerformance('backend', "users-list-{$name}", $size, 'superadmin', PerformanceProbe::livewire('/admin/users', $gallery->superAdmin, 'ListUsers', $changes, $calls));
        expectLivewireUpdated($measured);
    }
})->with(['small', 'large']);
