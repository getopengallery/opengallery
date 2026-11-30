<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the activity log list', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['superadmin' => $gallery->superAdmin, 'admin' => $gallery->admin, 'moderator' => $gallery->moderator, 'uploader' => $gallery->uploader] as $who => $user) {
        $measured = recordPerformance('backend', 'activity-list', $size, $who, PerformanceProbe::request('/admin/activity', $user));
        expect($measured['status'])->toBeIn([200, 403]);
    }
})->with(['small', 'large']);

test('paging and filtering the activity log', function (string $size) {
    $gallery = performanceGallery($size);
    $updates = [
        'page-2' => [[], [['method' => 'gotoPage', 'params' => [2]]]],
        'filter-kind' => [['tableFilters.kind.value' => 'visits'], []],
        'filter-type' => [['tableFilters.type.values' => ['album_view']], []],
        'filter-member' => [['tableFilters.member.value' => '1'], []],
        'filter-user' => [['tableFilters.user.value' => $gallery->member->id], []],
        'filter-period' => [['tableFilters.period.from' => now()->subDays(30)->toDateString(), 'tableFilters.period.until' => now()->toDateString()], []],
        'search' => [['tableSearch' => $gallery->admin->name], []],
    ];

    foreach ($updates as $name => [$changes, $calls]) {
        $measured = recordPerformance('backend', "activity-list-{$name}", $size, 'superadmin', PerformanceProbe::livewire('/admin/activity', $gallery->superAdmin, 'ManageActivityEvents', $changes, $calls));
        expectLivewireUpdated($measured);
    }
})->with(['small', 'large']);
