<?php

use App\Extensions\PluginManager;
use App\Extensions\ThemeManager;
use App\Models\Setting;
use App\Support\RequestMemo;
use App\Support\SiteSettings;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('the first read of the settings, themes and plugins', function (string $size) {
    performanceGallery($size);

    $measured = recordPerformance('system', 'load-settings-first-read', $size, 'system', PerformanceProbe::work(function () {
        Setting::forgetCached();
        RequestMemo::instance()->forget('');

        return Setting::get(SiteSettings::NAME) === null ? 0 : 1;
    }));
    expect($measured['queries'])->toBeGreaterThan(0);

    recordPerformance('system', 'load-site-settings-values', $size, 'system', PerformanceProbe::work(function () {
        Setting::forgetCached();

        return [SiteSettings::activityLevel(), SiteSettings::downloadsEnabled(), SiteSettings::mailHourlyLimit()] === [] ? 0 : 1;
    }));

    $measured = recordPerformance('system', 'load-themes-all', $size, 'system', PerformanceProbe::work(function () {
        app()->forgetInstance(ThemeManager::class);

        return app(ThemeManager::class)->all()->count();
    }));
    expect($measured['result'])->toBeGreaterThan(0);

    recordPerformance('system', 'load-themes-active', $size, 'system', PerformanceProbe::work(function () {
        app()->forgetInstance(ThemeManager::class);
        Setting::forgetCached();

        return app(ThemeManager::class)->active()?->slug === null ? 0 : 1;
    }));

    recordPerformance('system', 'load-plugins-all', $size, 'system', PerformanceProbe::work(function () {
        app()->forgetInstance(PluginManager::class);

        return app(PluginManager::class)->all()->count();
    }));

    recordPerformance('system', 'load-plugins-enabled', $size, 'system', PerformanceProbe::work(function () {
        app()->forgetInstance(PluginManager::class);

        return count(app(PluginManager::class)->enabledSlugs());
    }));
})->with(['small', 'large']);
