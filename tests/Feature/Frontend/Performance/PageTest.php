<?php

use App\Models\Page;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('a content page', function (string $size) {
    $gallery = performanceGallery($size);
    $photos = array_slice($gallery->photoIds, 0, 30);
    $rich = Page::factory()->create([
        'title' => 'Photos page',
        'body' => '<p>Some words.</p>'.customBlockMarkup('photo', ['photo_id' => $photos[0], 'caption' => 'At the lake'])
            .customBlockMarkup('gallery', ['photo_ids' => $photos, 'layout' => 'justified', 'caption' => 'More photos'])
            .customBlockMarkup('gallery', ['photo_ids' => array_slice($photos, 0, 12), 'layout' => 'grid', 'columns' => 3]),
    ]);

    foreach (['guest' => null, 'member' => $gallery->member, 'admin' => $gallery->admin] as $who => $user) {
        foreach (['page-plain' => $gallery->page, 'page-photos' => $rich] as $name => $page) {
            $measured = recordPerformance('frontend', $name, $size, $who, PerformanceProbe::request(route('pages.show', $page), $user));
            expect($measured['status'])->toBe(200);
        }
    }
})->with(['small', 'large']);
