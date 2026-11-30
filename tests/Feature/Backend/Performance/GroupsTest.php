<?php

use App\Models\Group;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the groups pages', function (string $size) {
    $gallery = performanceGallery($size);
    $record = Group::query()->firstOrFail();

    foreach (['superadmin' => $gallery->superAdmin, 'admin' => $gallery->admin, 'moderator' => $gallery->moderator, 'uploader' => $gallery->uploader] as $who => $user) {
        $measured = recordPerformance('backend', 'groups-list', $size, $who, PerformanceProbe::request('/admin/groups', $user));
        expect($measured['status'])->toBeIn([200, 403]);
    }

    foreach (['groups-edit' => "/admin/groups/{$record->getRouteKey()}/edit", 'groups-create' => '/admin/groups/create'] as $name => $url) {
        $measured = recordPerformance('backend', $name, $size, 'superadmin', PerformanceProbe::request($url, $gallery->superAdmin));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);

test('searching and paging the groups list', function (string $size) {
    $gallery = performanceGallery($size);
    $updates = [
        'search' => [['tableSearch' => 'a'], []],
        'page-2' => [[], [['method' => 'gotoPage', 'params' => [2]]]],
        'sort' => [[], [['method' => 'sortTable', 'params' => ['name']]]],
    ];

    foreach ($updates as $name => [$changes, $calls]) {
        $measured = recordPerformance('backend', "groups-list-{$name}", $size, 'superadmin', PerformanceProbe::livewire('/admin/groups', $gallery->superAdmin, 'ListGroups', $changes, $calls));
        expectLivewireUpdated($measured);
    }
})->with(['small', 'large']);
