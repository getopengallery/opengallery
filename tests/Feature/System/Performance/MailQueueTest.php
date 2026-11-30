<?php

use App\Enums\BackgroundJobMode;
use App\Enums\Visibility;
use App\Models\Album;
use App\Models\User;
use App\Support\BackgroundJobs;
use App\Support\MailQueue;
use App\Support\ShareNotices;
use Illuminate\Support\Facades\DB;
use Tests\Support\PerformanceProbe;

pest()->group('performance');

test('telling everyone about a shared album and sending the e-mails', function (string $size) {
    $gallery = performanceGallery($size);
    deliverToMemory();
    $album = Album::factory()->visibility(Visibility::Restricted)->create();
    $everyone = User::query()->whereKeyNot($gallery->admin->id)->pluck('id')->all();
    $album->sharedUsers()->attach($everyone);

    $measured = recordPerformance('system', 'mail-share-notices-all-users', $size, 'system', PerformanceProbe::work(fn () => ShareNotices::notifyNew($album, [], $gallery->admin)['told'], runs: 0));
    expect($measured['result'])->toBe(count($everyone))
        ->and(DB::table('jobs')->where('queue', MailQueue::MAIL)->count())->toBe(count($everyone));

    $measured = recordPerformance('system', 'mail-background-pass', $size, 'system', PerformanceProbe::work(fn () => BackgroundJobs::run(BackgroundJobMode::Ajax), runs: 0));
    expect($measured['result'])->toBeTrue()
        ->and(DB::table('jobs')->where('queue', MailQueue::MAIL)->count())->toBeLessThan(count($everyone));
})->with(['small', 'large']);
