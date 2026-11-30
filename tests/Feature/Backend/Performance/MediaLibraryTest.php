<?php

use App\Models\Photo;
use App\Models\Tag;
use Illuminate\Support\Facades\DB;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the media library pages', function (string $size) {
    $gallery = performanceGallery($size);
    $list = ['media-layout' => 'list'];
    $people = ['superadmin' => $gallery->superAdmin, 'admin' => $gallery->admin, 'moderator' => $gallery->moderator, 'uploader' => $gallery->uploader];

    foreach ($people as $who => $user) {
        foreach (['media-grid' => [], 'media-list' => $list] as $name => $session) {
            $measured = recordPerformance('backend', $name, $size, $who, PerformanceProbe::request('/admin/media', $user, sessionData: $session));
            expect($measured['status'])->toBeIn([200, 403]);

            if ($measured['status'] === 403) {
                break;
            }
        }
    }

    $photo = $gallery->photoIds[0];

    foreach (['media-edit' => "/admin/media/{$photo}/edit", 'media-view' => "/admin/media/{$photo}", 'media-trash' => '/admin/media/trash'] as $name => $url) {
        $measured = recordPerformance('backend', $name, $size, 'superadmin', PerformanceProbe::request($url, $gallery->superAdmin));
        expect($measured['status'])->toBeIn([200, 302]);
    }
})->with(['small', 'large']);

test('paging, searching and sorting the media library', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['grid' => [], 'list' => ['media-layout' => 'list']] as $layout => $session) {
        $page = fn (string $name, array $updates = [], array $calls = []) => recordPerformance('backend', "media-{$layout}-{$name}", $size, 'superadmin', PerformanceProbe::livewire('/admin/media', $gallery->superAdmin, 'ListPhotos', $updates, $calls, sessionData: $session));

        $measured = $page('page-2', calls: [['method' => 'gotoPage', 'params' => [2]]]);
        expectLivewireUpdated($measured);
        expect($measured['content'])->toContain('\"page\":2');

        expectLivewireUpdated($page('search', ['tableSearch' => 'Photo 12']));
        expectLivewireUpdated($page('sort-title', calls: [['method' => 'sortTable', 'params' => ['title']]]));
    }

    $list = ['media-layout' => 'list'];
    $tag = Tag::query()->orderBy('id')->value('id');
    $filters = [
        'filter-album' => ['tableFilters.albums.values' => [$gallery->topAlbum->id]],
        'filter-tag' => ['tableFilters.tags.values' => [$tag]],
        'filter-uploader' => ['tableFilters.uploader.value' => $gallery->uploader->id],
        'filter-album-tag-uploader' => ['tableFilters.albums.values' => [$gallery->topAlbum->id], 'tableFilters.tags.values' => [$tag], 'tableFilters.uploader.value' => $gallery->admin->id],
    ];

    foreach ($filters as $name => $updates) {
        $measured = recordPerformance('backend', "media-list-{$name}", $size, 'superadmin', PerformanceProbe::livewire('/admin/media', $gallery->superAdmin, 'ListPhotos', $updates, sessionData: $list));
        expectLivewireUpdated($measured);
    }

    $measured = recordPerformance('backend', 'media-list-per-page-100', $size, 'superadmin', PerformanceProbe::livewire('/admin/media', $gallery->superAdmin, 'ListPhotos', ['tableRecordsPerPage' => 100], sessionData: $list));
    expectLivewireUpdated($measured);

    $measured = recordPerformance('backend', 'media-switch-to-list', $size, 'superadmin', PerformanceProbe::livewire('/admin/media', $gallery->superAdmin, 'ListPhotos', calls: [['method' => 'setLayout', 'params' => ['list']]]));
    expectLivewireUpdated($measured);
})->with(['small', 'large']);

test('selecting photos in the media library', function (string $size) {
    $gallery = performanceGallery($size);

    foreach ([50, 500] as $count) {
        $ids = array_map('strval', array_slice($gallery->photoIds, 0, $count));
        $measured = recordPerformance('backend', "media-select-{$count}", $size, 'superadmin', PerformanceProbe::livewire('/admin/media', $gallery->superAdmin, 'ListPhotos', ['selectedTableRecords' => $ids]));
        expectLivewireUpdated($measured);
    }

    $ids = array_map('strval', array_slice($gallery->photoIds, 0, 50));
    $measured = recordPerformance('backend', 'media-bulk-mount-50', $size, 'superadmin', PerformanceProbe::livewire('/admin/media', $gallery->superAdmin, 'ListPhotos', ['selectedTableRecords' => $ids], [['method' => 'mountAction', 'params' => ['addTags', [], ['table' => true, 'bulk' => true]]]]));
    expectLivewireUpdated($measured);
    expect($measured['content'])->toContain('addTags');
})->with(['small', 'large']);

test('running a bulk action on selected photos', function (string $size) {
    $gallery = performanceGallery($size);
    $forgetTag = fn () => DB::table('photo_tag')->whereIn('tag_id', Tag::query()->where('name', 'Audit')->select('id'))->delete();

    foreach ([50, 200] as $count) {
        $ids = array_map('strval', array_slice($gallery->photoIds, 0, $count));
        $measured = recordPerformance('backend', "media-bulk-add-tags-{$count}", $size, 'superadmin', PerformanceProbe::livewire(
            '/admin/media',
            $gallery->superAdmin,
            'ListPhotos',
            ['mountedActions.0.data.tags' => ['Audit']],
            [['method' => 'callMountedAction']],
            beforeEach: $forgetTag,
            runs: 2,
            steps: [['updates' => ['selectedTableRecords' => $ids], 'calls' => [['method' => 'mountAction', 'params' => ['addTags', [], ['table' => true, 'bulk' => true]]]]]],
        ));
        expectLivewireUpdated($measured);

        $added = DB::table('photo_tag')->whereIn('tag_id', Tag::query()->where('name', 'Audit')->select('id'))->count();
        expect($added)->toBe(Photo::query()->whereKey($ids)->count());
    }
})->with(['small', 'large']);
