<?php

use App\Models\Album;
use App\Models\Photo;
use App\Support\AlbumCollaboration;
use App\Support\RequestMemo;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('which albums people can list and see', function (string $size) {
    $gallery = performanceGallery($size);
    $people = ['admin' => $gallery->admin, 'member' => $gallery->member, 'uploader' => $gallery->uploader, 'guest' => null];

    foreach ($people as $who => $user) {
        $count = recordPerformance('system', 'access-listable-count', $size, $who, PerformanceProbe::work(function () use ($user) {
            RequestMemo::instance()->forget('');

            return Album::query()->listableFor($user)->count();
        }));
        expect($count['result'])->toBeInt();

        recordPerformance('system', 'access-listable-ids', $size, $who, PerformanceProbe::work(function () use ($user) {
            RequestMemo::instance()->forget('');

            return Album::query()->listableFor($user)->pluck('albums.id')->count();
        }));

        recordPerformance('system', 'access-is-visible-all-albums', $size, $who, PerformanceProbe::work(function () use ($user) {
            RequestMemo::instance()->forget('');

            return Album::query()->get()->filter(fn (Album $album) => $album->isVisibleTo($user))->count();
        }));
    }

    foreach (['admin' => $gallery->admin, 'member' => $gallery->member, 'uploader' => $gallery->uploader] as $who => $user) {
        recordPerformance('system', 'access-photos-visible-first-50', $size, $who, PerformanceProbe::work(function () use ($user) {
            RequestMemo::instance()->forget('');

            return Photo::query()->visibleTo($user)->orderBy('photos.id')->limit(50)->get()->count();
        }));

        recordPerformance('system', 'access-photos-visible-count', $size, $who, PerformanceProbe::work(function () use ($user) {
            RequestMemo::instance()->forget('');

            return Photo::query()->visibleTo($user)->count();
        }));

        recordPerformance('system', 'access-collaboration-resolve', $size, $who, PerformanceProbe::work(function () use ($user) {
            RequestMemo::instance()->forget('');

            return count(AlbumCollaboration::rolesFor($user));
        }));
    }

    $path = recordPerformance('system', 'access-album-path-deep', $size, 'admin', PerformanceProbe::work(function () use ($gallery) {
        return Album::query()->find($gallery->deepAlbum->id)->path();
    }));
    expect($path['queries'])->toBeGreaterThan(0);
})->with(['small', 'large']);
