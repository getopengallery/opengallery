<?php

use App\Enums\BackgroundJobMode;
use App\Models\ActivityEvent;
use App\Models\Setting;
use App\Models\User;
use App\Support\BackgroundJobs;
use App\Support\MailQueue;
use Illuminate\Database\Events\ModelsPruned;
use Illuminate\Queue\Events\JobPopping;
use Illuminate\Queue\Events\WorkerStarting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    config(['gallery.activity_retention_days' => 30]);
});

it('runs each task once per interval, and at most one pass a minute', function () {
    $this->freezeTime();
    $first = staleActivityEvent();

    $this->artisan('gallery:background-jobs')->expectsOutput('Background jobs done.');
    expect(ActivityEvent::find($first->id))->toBeNull();

    $second = staleActivityEvent();
    $this->artisan('gallery:background-jobs')->expectsOutputToContain('Skipped');

    $this->travel(2)->hours();
    $this->artisan('gallery:background-jobs')->expectsOutput('Background jobs done.');
    expect(ActivityEvent::find($second->id))->not->toBeNull('the daily clean-up already ran today');

    $this->travel(1)->day();
    $this->artisan('gallery:background-jobs');
    expect(ActivityEvent::find($second->id))->toBeNull();
});

it('lets the cron job run whatever is chosen in the settings', function () {
    chooseBackgroundJobs(BackgroundJobMode::Ajax);
    $event = staleActivityEvent();

    $this->artisan('gallery:background-jobs')->assertSuccessful();

    expect(ActivityEvent::find($event->id))->toBeNull()
        ->and(BackgroundJobs::lastRun()['via'])->toBe(BackgroundJobMode::Cron);
});

it('works through jobs waiting on the database queue when thumbnails are made in the background', function () {
    config(['gallery.queue_conversions' => true, 'queue.default' => 'database']);
    dispatch(fn () => Setting::put('test.job', 'done'));
    expect(DB::table('jobs')->count())->toBe(1);

    $this->artisan('gallery:background-jobs')->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(Setting::get('test.job'))->toBe('done');
});

describe('the time budget of a pass', function () {
    beforeEach(function () {
        $this->freezeTime();
        deliverToMemory();
        config(['gallery.queue_conversions' => true, 'queue.default' => 'database']);

        // One job on each queue the passes work through.
        $this->addJobs = function (): void {
            MailQueue::later(fn () => null);
            dispatch(fn () => null);
            [$ada, $album] = restrictedAlbumBy();
            shareWith($album, [User::factory()->create()], $ada);
        };
        // The activity log clean-up, the first task, takes this long.
        $this->cleanUpTakes = function (int $seconds): void {
            staleActivityEvent();
            Event::listen(ModelsPruned::class, fn () => $this->travel($seconds)->seconds());
        };
    });

    it('is shared: later tasks get what is left, down to the guaranteed minimum', function () {
        ($this->addJobs)();
        ($this->cleanUpTakes)(12);
        $limits = [];
        Event::listen(function (WorkerStarting $event) use (&$limits) {
            $limits[$event->queue] = (int) $event->workerOptions->maxTime;
            $this->travel($limits[$event->queue])->seconds();
        });
        $startedAt = now()->getTimestamp();

        BackgroundJobs::run(BackgroundJobMode::Ajax);

        expect($limits)->toBe([MailQueue::NOTICES => 3, MailQueue::MAIL => 3, 'default' => BackgroundJobs::MIN_TASK_SECONDS])
            ->and(now()->getTimestamp() - $startedAt)->toBe(BackgroundJobs::PASS_SECONDS);
    });

    it('leaves what does not fit to the next pass', function (BackgroundJobMode $mode) {
        ($this->addJobs)();
        ($this->cleanUpTakes)(BackgroundJobs::PASS_SECONDS - BackgroundJobs::MIN_TASK_SECONDS + 1);

        BackgroundJobs::run($mode);

        expect(array_keys(Setting::get(BackgroundJobs::TASKS_RUN)))->toBe(['prune-models'])
            ->and(DB::table('jobs')->pluck('attempts')->all())->toBe([0, 0, 0])
            ->and(mailsSent())->toBe(0);

        $this->travel(BackgroundJobs::MIN_SECONDS)->seconds();
        BackgroundJobs::run($mode);

        expect(Setting::get(BackgroundJobs::TASKS_RUN))->toHaveKeys(['prune-uploads', 'site-health', 'prune-notifications', 'mail', 'queue'])
            ->and(DB::table('jobs')->count())->toBe(0)
            ->and(mailsSent())->toBe(1);
    })->with([BackgroundJobMode::Ajax, BackgroundJobMode::Webcron]);

    it('is longer for the cron job', function () {
        ($this->addJobs)();
        ($this->cleanUpTakes)(BackgroundJobs::PASS_SECONDS);

        BackgroundJobs::run(BackgroundJobMode::Cron);

        expect(DB::table('jobs')->count())->toBe(0)
            ->and(mailsSent())->toBe(1);
    });

    it('never leaves out the same task again and again', function () {
        $worked = [];
        Event::listen(function (WorkerStarting $event) use (&$worked) {
            $worked[] = $event->queue;
            $this->travel(BackgroundJobs::PASS_SECONDS + 5)->seconds();
        });

        // Each task that has work takes more than the whole budget.
        foreach (range(1, 6) as $pass) {
            ($this->addJobs)();
            BackgroundJobs::run(BackgroundJobMode::Ajax);
            $this->travel(BackgroundJobs::MIN_SECONDS)->seconds();
        }

        expect($worked)->toBe([
            MailQueue::NOTICES, MailQueue::MAIL, 'default',
            MailQueue::NOTICES, MailQueue::MAIL, 'default',
        ]);
    });

    it('runs the daily clean-up first, however much the other tasks have to do', function () {
        BackgroundJobs::run(BackgroundJobMode::Ajax);
        Event::listen(fn (WorkerStarting $event) => $this->travel(BackgroundJobs::PASS_SECONDS + 5)->seconds());
        $this->travel(1)->day();
        $event = staleActivityEvent();
        ($this->addJobs)();

        BackgroundJobs::run(BackgroundJobMode::Ajax);

        expect(ActivityEvent::find($event->id))->toBeNull();
    });

    it('goes on with the other tasks after the server stopped a pass in the middle of one', function () {
        ($this->addJobs)();
        $remembered = null;
        Event::listen(function (WorkerStarting $event) use (&$remembered) {
            $remembered ??= Setting::get(BackgroundJobs::TASKS_RUN);
        });

        BackgroundJobs::run(BackgroundJobMode::Ajax);

        // What a pass stopped while working on the notices leaves behind.
        expect($remembered)->toHaveKey('notices')->not->toHaveKey('mail');
    });

    it('is not spent on waiting for jobs that are not ready', function () {
        ($this->addJobs)();
        dispatch(fn () => null)->delay(300);
        $lookedFor = [];
        Event::listen(function (JobPopping $event) use (&$lookedFor) {
            $lookedFor[] = $event->queue;
        });

        BackgroundJobs::run(BackgroundJobMode::Ajax);

        // Each worker looks once more after its one job, and ends without waiting.
        expect($lookedFor)->toBe([MailQueue::NOTICES, MailQueue::NOTICES, MailQueue::MAIL, MailQueue::MAIL, 'default', 'default'])
            ->and(app('queue.worker')->sleeps)->toBe([0, 0, 0])
            ->and(DB::table('jobs')->sole()->attempts)->toBe(0);
    });

    it('does not let the worker stop early because the pass already used memory', function () {
        ($this->addJobs)();
        $memory = [];
        Event::listen(function (WorkerStarting $event) use (&$memory) {
            $memory[$event->queue] = (int) $event->workerOptions->memory;
        });

        BackgroundJobs::run(BackgroundJobMode::Ajax);

        expect($memory)->toBe(array_fill_keys([MailQueue::NOTICES, MailQueue::MAIL, 'default'], 4096));
    });
});

describe('AJAX', function () {
    it('has pages start a pass from the browser only while one is due', function () {
        $this->get(route('login'))->assertSee('navigator.sendBeacon', false);

        $this->post(route('background-jobs.ajax'))->assertNoContent();

        expect(BackgroundJobs::lastRun()['via'])->toBe(BackgroundJobMode::Ajax);
        $this->get(route('login'))->assertDontSee('navigator.sendBeacon', false);

        $this->travel(BackgroundJobs::AJAX_SECONDS + 1)->seconds();
        $this->get(route('login'))->assertSee('navigator.sendBeacon', false);
    });

    it('does nothing while another trigger is chosen', function (BackgroundJobMode $mode) {
        chooseBackgroundJobs($mode);

        $this->get(route('login'))->assertDontSee('navigator.sendBeacon', false);
        $this->post(route('background-jobs.ajax'))->assertNoContent();

        expect(BackgroundJobs::lastRun())->toBeNull();
    })->with([BackgroundJobMode::Webcron, BackgroundJobMode::Cron]);
});

describe('webcron', function () {
    it('runs a pass when the secret address is opened', function () {
        chooseBackgroundJobs(BackgroundJobMode::Webcron);
        $event = staleActivityEvent();

        $this->get(BackgroundJobs::webcronUrl())->assertOk()->assertSeeText('OK');

        expect(ActivityEvent::find($event->id))->toBeNull()
            ->and(BackgroundJobs::lastRun()['via'])->toBe(BackgroundJobMode::Webcron);
    });

    it('refuses a wrong address', function () {
        chooseBackgroundJobs(BackgroundJobMode::Webcron);
        BackgroundJobs::webcronUrl();

        $this->get(route('background-jobs.webcron', ['token' => 'guessed']))->assertNotFound();

        expect(BackgroundJobs::lastRun())->toBeNull();
    });

    it('does not answer while another trigger is chosen', function () {
        chooseBackgroundJobs(BackgroundJobMode::Cron);

        $this->get(BackgroundJobs::webcronUrl())->assertNotFound();
    });
});
