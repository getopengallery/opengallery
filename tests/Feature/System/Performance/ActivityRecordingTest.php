<?php

use App\Enums\ActivityLevel;
use App\Models\Photo;
use App\Models\Setting;
use App\Support\ActivityLog;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\DB;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('recording a change with the activity log on and off', function (string $size) {
    $gallery = performanceGallery($size);
    $this->actingAs($gallery->admin);
    $album = $gallery->topAlbum;
    $ids = Photo::query()->orderBy('id')->limit(200)->pluck('id')->all();

    foreach (['on' => ActivityLevel::Changes, 'off' => ActivityLevel::Off] as $name => $level) {
        Setting::put(SiteSettings::ACTIVITY_LEVEL, $level->value);
        SiteSettings::apply();
        $before = DB::table('activity_events')->count();

        recordPerformance('system', "activity-update-album-{$name}", $size, 'admin', PerformanceProbe::work(function () use ($album) {
            $album->update(['description' => 'Audit '.uniqid()]);

            return 1;
        }));

        recordPerformance('system', "activity-bulk-update-200-photos-{$name}", $size, 'admin', PerformanceProbe::work(function () use ($ids) {
            ActivityLog::batch(fn () => Photo::query()->whereKey($ids)->get()->each(function (Photo $photo): void {
                $photo->update(['description' => 'Audit '.uniqid()]);
                ActivityLog::changedInBulk($photo);
            }));

            return count($ids);
        }, runs: 2));

        expect(DB::table('activity_events')->count() > $before)->toBe($level !== ActivityLevel::Off);
    }
})->with(['small', 'large']);
