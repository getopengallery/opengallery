<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the album pages', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['superadmin' => $gallery->superAdmin, 'admin' => $gallery->admin, 'moderator' => $gallery->moderator, 'uploader' => $gallery->uploader] as $who => $user) {
        $measured = recordPerformance('backend', 'albums-list', $size, $who, PerformanceProbe::request('/admin/albums', $user));
        expect($measured['status'])->toBeIn([200, 403]);
    }

    $pages = [
        'albums-create' => '/admin/albums/create',
        'albums-trash' => '/admin/albums/trash',
        'albums-edit-top' => "/admin/albums/{$gallery->topAlbum->getRouteKey()}/edit",
        'albums-edit-deep' => "/admin/albums/{$gallery->deepAlbum->getRouteKey()}/edit",
        'albums-edit-restricted' => "/admin/albums/{$gallery->restrictedAlbum->getRouteKey()}/edit",
    ];

    foreach ($pages as $name => $url) {
        $measured = recordPerformance('backend', $name, $size, 'superadmin', PerformanceProbe::request($url, $gallery->superAdmin));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);

test('paging, searching, sorting and filtering the album list', function (string $size) {
    $gallery = performanceGallery($size);
    $updates = [
        'page-2' => [[], [['method' => 'gotoPage', 'params' => [2]]]],
        'search' => [['tableSearch' => 'Album 1'], []],
        'sort-title' => [[], [['method' => 'sortTable', 'params' => ['title']]]],
        'filter-owner' => [['tableFilters.owner.value' => $gallery->admin->id], []],
        'per-page-100' => [['tableRecordsPerPage' => 100], []],
    ];

    foreach ($updates as $name => [$changes, $calls]) {
        $measured = recordPerformance('backend', "albums-list-{$name}", $size, 'superadmin', PerformanceProbe::livewire('/admin/albums', $gallery->superAdmin, 'ListAlbums', $changes, $calls));
        expectLivewireUpdated($measured);
    }
})->with(['small', 'large']);

test('the photos of an album on its edit page', function (string $size) {
    $gallery = performanceGallery($size);
    $url = "/admin/albums/{$gallery->topAlbum->getRouteKey()}/edit";

    $measured = recordPerformance('backend', 'albums-photos-page-2', $size, 'superadmin', PerformanceProbe::livewire($url, $gallery->superAdmin, 'PhotosRelationManager', calls: [['method' => 'gotoPage', 'params' => [2]]]));
    expectLivewireUpdated($measured);

    $measured = recordPerformance('backend', 'albums-photos-search', $size, 'superadmin', PerformanceProbe::livewire($url, $gallery->superAdmin, 'PhotosRelationManager', ['tableSearch' => 'Photo 12']));
    expectLivewireUpdated($measured);
})->with(['small', 'large']);

test('saving an album', function (string $size) {
    $gallery = performanceGallery($size);
    $url = "/admin/albums/{$gallery->topAlbum->getRouteKey()}/edit";

    $measured = recordPerformance('backend', 'albums-edit-save', $size, 'superadmin', PerformanceProbe::livewire($url, $gallery->superAdmin, 'EditAlbum', ['data.description' => 'A new description of the album.'], [['method' => 'save']]));
    expectLivewireUpdated($measured);
    expect($gallery->topAlbum->fresh()->description)->toBe('A new description of the album.');
})->with(['small', 'large']);
