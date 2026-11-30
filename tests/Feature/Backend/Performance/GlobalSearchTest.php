<?php

use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the admin search field', function (string $size) {
    $gallery = performanceGallery($size);

    foreach (['superadmin' => $gallery->superAdmin, 'admin' => $gallery->admin, 'uploader' => $gallery->uploader] as $who => $user) {
        foreach (['album' => 'Album 1', 'photo' => 'Photo 12', 'user' => $user->name, 'settings' => 'email', 'nothing' => 'zzzz'] as $name => $term) {
            $measured = recordPerformance('backend', "global-search-{$name}", $size, $who, PerformanceProbe::livewire('/admin', $user, 'GlobalSearch', ['search' => $term]));
            expectLivewireUpdated($measured);
        }
    }
})->with(['small', 'large']);
