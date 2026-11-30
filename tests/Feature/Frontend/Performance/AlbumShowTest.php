<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('an album page', function (string $size) {
    $gallery = performanceGallery($size);
    $people = ['guest' => null, 'member' => $gallery->member, 'admin' => $gallery->admin];

    foreach ($people as $who => $user) {
        foreach (['top' => $gallery->topAlbum, 'deep' => $gallery->deepAlbum] as $name => $album) {
            $measured = recordPerformance('frontend', "album-show-{$name}", $size, $who, PerformanceProbe::request(route('albums.show', $album), $user));
            expect($measured['status'])->toBe(200);
        }

        $measured = recordPerformance('frontend', 'album-show-page-2', $size, $who, PerformanceProbe::request(route('albums.show', $gallery->topAlbum).'?page=2', $user));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);

test('the endless scroll and lightbox endpoint of an album', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['guest' => null, 'member' => $gallery->member, 'admin' => $gallery->admin] as $who => $user) {
        $measured = recordPerformance('frontend', 'album-photos-page-1', $size, $who, PerformanceProbe::request(route('albums.photos', $gallery->topAlbum), $user));
        expect($measured['status'])->toBe(200);

        $measured = recordPerformance('frontend', 'album-photos-page-2', $size, $who, PerformanceProbe::request(route('albums.photos', $gallery->topAlbum).'?page=2', $user));
        expect($measured['status'])->toBe(200);
    }
})->with(['small', 'large']);

test('an album opened with its share link', function (string $size) {
    $gallery = performanceGallery($size);
    $url = route('albums.shared', $gallery->sharedByLinkAlbum->share_token);

    $measured = recordPerformance('frontend', 'album-shared', $size, 'guest', PerformanceProbe::request($url));
    expect($measured['status'])->toBe(200);

    $measured = recordPerformance('frontend', 'album-shared', $size, 'member', PerformanceProbe::request($url, $gallery->member));
    expect($measured['status'])->toBe(200);
})->with(['small', 'large']);

test('an album opened by a guest who entered the code', function (string $size) {
    $gallery = performanceGallery($size);
    $session = ['album_guests' => [$gallery->guestAlbum->id => $gallery->guest->id.':'.$gallery->guest->fingerprint()]];

    $measured = recordPerformance('frontend', 'album-show-guest-code', $size, 'guest', PerformanceProbe::request(route('albums.show', $gallery->guestAlbum), sessionData: $session));
    expect($measured['status'])->toBe(200);
})->with(['small', 'large']);

test('a restricted album', function (string $size) {
    $gallery = performanceGallery($size);

    $measured = recordPerformance('frontend', 'album-show-restricted', $size, 'member', PerformanceProbe::request(route('albums.show', $gallery->restrictedAlbum), $gallery->member));
    expect($measured['status'])->toBe(200);
})->with(['small', 'large']);
