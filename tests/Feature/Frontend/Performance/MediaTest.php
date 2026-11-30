<?php

use App\Models\Photo;
use App\Models\Setting;
use App\Support\Avatars;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('a photo file', function (string $size) {
    $gallery = performanceGallery($size);
    $gallery->topAlbum->update(['allow_downloads' => true]);
    Setting::put(SiteSettings::DOWNLOADS_ENABLED, true);
    $media = galleryPhoto($gallery->topAlbum, $gallery->admin, 'Real.jpg', 1600, 1200)->getFirstMedia(Photo::COLLECTION);

    foreach (['guest' => null, 'member' => $gallery->member, 'admin' => $gallery->admin] as $who => $user) {
        foreach (['thumb' => 'thumb', 'preview' => 'preview', 'original' => null] as $name => $conversion) {
            $url = route('media.show', array_filter([$media, $conversion]));
            $first = PerformanceProbe::once($url, $user);
            recordPerformance('frontend', "media-{$name}", $size, $who, $first);
            expect($first['status'])->toBe(200);

            $validators = ['HTTP_IF_NONE_MATCH' => $first['headers']['etag'][0], 'HTTP_IF_MODIFIED_SINCE' => $first['headers']['last-modified'][0]];
            $cached = recordPerformance('frontend', "media-{$name}-304", $size, $who, PerformanceProbe::request($url, $user, server: $validators));
            expect($cached['status'])->toBe(304);
        }
    }
})->with(['small', 'large']);

test('a branding image, a theme file and an avatar', function (string $size) {
    $gallery = performanceGallery($size);
    Storage::fake(SiteSettings::DISK);
    Storage::fake(Avatars::DISK);
    Storage::disk(SiteSettings::DISK)->put('branding/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>');
    Setting::put(SiteSettings::LOGO, 'branding/logo.svg');
    Storage::disk(Avatars::DISK)->put('avatars/performance.webp', 'webp');
    $gallery->member->forceFill(['avatar_path' => 'avatars/performance.webp'])->save();

    $measured = recordPerformance('frontend', 'branding-asset', $size, 'guest', PerformanceProbe::request(route('site.asset', 'logo')));
    expect($measured['status'])->toBe(200);

    $measured = recordPerformance('frontend', 'theme-asset', $size, 'guest', PerformanceProbe::request(route('theme.asset', ['theme' => 'scrapbook', 'path' => 'scrapbook.css'])));
    expect($measured['status'])->toBeIn([200, 404]);

    $measured = recordPerformance('frontend', 'avatar', $size, 'member', PerformanceProbe::request(route('avatars.show', $gallery->member), $gallery->member));
    expect($measured['status'])->toBe(200);
})->with(['small', 'large']);
