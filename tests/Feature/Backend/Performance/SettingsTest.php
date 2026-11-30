<?php

use App\Models\Setting;
use App\Support\SiteSettings;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('every settings page', function (string $size) {
    $gallery = performanceGallery($size);
    $pages = ['access', 'activity-log', 'app', 'background-jobs', 'email', 'general', 'licenses', 'photos', 'search-engines', 'storage', 'tags', 'updates'];

    foreach (['settings' => '/admin/settings', 'test-mailbox' => '/admin/test-mailbox'] + array_combine($pages, array_map(fn (string $page) => "/admin/settings/{$page}", $pages)) as $name => $url) {
        $measured = recordPerformance('backend', "settings-{$name}", $size, 'superadmin', PerformanceProbe::request($url, $gallery->superAdmin));
        expect($measured['status'])->toBeIn([200, 302]);
    }

    foreach (['admin' => $gallery->admin, 'moderator' => $gallery->moderator] as $who => $user) {
        $measured = recordPerformance('backend', 'settings-general', $size, $who, PerformanceProbe::request('/admin/settings/general', $user));
        expect($measured['status'])->toBeIn([200, 403]);
    }
})->with(['small', 'large']);

test('saving the general settings', function (string $size) {
    $gallery = performanceGallery($size);

    $measured = recordPerformance('backend', 'settings-general-save', $size, 'superadmin', PerformanceProbe::livewire('/admin/settings/general', $gallery->superAdmin, 'GeneralSettings', ['data.name' => 'Audit gallery'], [['method' => 'save']]));
    expectLivewireUpdated($measured);
    expect(Setting::get(SiteSettings::NAME))->toBe('Audit gallery');
})->with(['small', 'large']);
