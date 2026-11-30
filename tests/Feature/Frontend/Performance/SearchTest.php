<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('searching the home page', function (string $size) {
    $gallery = performanceGallery($size);
    $searches = ['albums-and-photos' => 'Album', 'tag' => 'Tag 1', 'no-match' => 'zzz'];

    foreach (['guest' => null, 'member' => $gallery->member, 'admin' => $gallery->admin] as $who => $user) {
        foreach ($searches as $name => $term) {
            $measured = recordPerformance('frontend', "search-{$name}", $size, $who, PerformanceProbe::request(route('home', ['q' => $term]), $user));
            expect($measured['status'])->toBe(200);
        }
    }
})->with(['small', 'large']);
