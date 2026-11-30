<?php

use App\Models\Role;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the roles pages', function (string $size) {
    $gallery = performanceGallery($size);
    $record = Role::query()->firstOrFail();

    foreach (['superadmin' => $gallery->superAdmin, 'admin' => $gallery->admin, 'moderator' => $gallery->moderator, 'uploader' => $gallery->uploader] as $who => $user) {
        $measured = recordPerformance('backend', 'roles-list', $size, $who, PerformanceProbe::request('/admin/roles', $user));
        expect($measured['status'])->toBeIn([200, 403]);
    }

    foreach (['roles-edit' => "/admin/roles/{$record->getRouteKey()}/edit", 'roles-create' => '/admin/roles/create'] as $name => $url) {
        $measured = recordPerformance('backend', $name, $size, 'superadmin', PerformanceProbe::request($url, $gallery->superAdmin));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);

test('searching and paging the roles list', function (string $size) {
    $gallery = performanceGallery($size);
    $updates = [
        'search' => [['tableSearch' => 'admin'], []],
        'page-2' => [[], [['method' => 'gotoPage', 'params' => [2]]]],
        'sort' => [[], [['method' => 'sortTable', 'params' => ['name']]]],
    ];

    foreach ($updates as $name => [$changes, $calls]) {
        $measured = recordPerformance('backend', "roles-list-{$name}", $size, 'superadmin', PerformanceProbe::livewire('/admin/roles', $gallery->superAdmin, 'ListRoles', $changes, $calls));
        expectLivewireUpdated($measured);
    }
})->with(['small', 'large']);
