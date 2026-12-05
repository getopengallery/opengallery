<?php

use App\Enums\BackgroundJobMode;
use App\Models\ActivityEvent;
use App\Models\Setting;
use App\Models\User;
use App\Support\BackgroundJobs;
use App\Support\DatabaseExport;
use App\Support\MailQueue;
use Illuminate\Database\Events\ModelsPruned;
use Illuminate\Queue\Events\JobPopping;
use Illuminate\Queue\Events\WorkerStarting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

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

describe('database downloads nobody fetched', function () {
    beforeEach(function () {
        $this->exports = storage_path('framework/testing/exports-'.Str::lower(Str::random(10)));
        DatabaseExport::useRoot($this->exports);
    });

    afterEach(function () {
        DatabaseExport::useRoot(null);
        File::deleteDirectory($this->exports);
    });

    it('are removed by a pass once they are older than an hour', function () {
        $this->freezeTime();
        $abandoned = writtenDatabaseExport();
        $this->travel(30)->minutes();
        $recent = writtenDatabaseExport();
        $this->travel(31)->minutes();

        $this->artisan('gallery:background-jobs')->assertSuccessful();

        expect(is_dir("{$this->exports}/{$abandoned->id()}"))->toBeFalse()
            ->and($recent->file())->toBeFile();
    });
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

describe('a pass the server stops in the middle of the daily clean-up', function () {
    beforeEach(function () {
        $this->freezeTime();
        $this->stoppedPasses = [];
        // Starts a pass that stays in the middle of the clean-up of the activity log, as it is when the server
        // stops PHP: nothing after that runs, not even the release of the lock. Null if the pass ended by itself.
        $this->stopPass = function (): ?Fiber {
            staleActivityEvent();
            // model:prune removes the listeners of this event when it ends.
            Event::forget(ModelsPruned::class);
            Event::listen(fn (ModelsPruned $event) => Fiber::getCurrent() && Fiber::suspend());
            $pass = new Fiber(fn () => BackgroundJobs::run(BackgroundJobMode::Ajax));
            $pass->start();

            return $pass->isTerminated() ? null : $this->stoppedPasses[] = $pass;
        };
        $this->ranAt = fn (string $task): ?int => Setting::get(BackgroundJobs::TASKS_RUN)[$task] ?? null;
    });

    it('keeps other passes out only until the lock expires, then goes on with the other tasks', function () {
        expect(($this->stopPass)())->not->toBeNull()
            ->and(($this->ranAt)('prune-uploads'))->toBeNull();

        $this->travel(BackgroundJobs::QUEUE_SECONDS + 599)->seconds();
        expect(BackgroundJobs::run(BackgroundJobMode::Ajax))->toBeFalse();

        $this->travel(1)->seconds();
        expect(BackgroundJobs::run(BackgroundJobMode::Ajax))->toBeTrue()
            ->and(($this->ranAt)('prune-uploads'))->toBe(now()->getTimestamp())
            ->and(($this->ranAt)('mail'))->toBe(now()->getTimestamp());
    });

    it('tries the task again after an hour instead of a day, and once it worked only a day later', function () {
        ($this->stopPass)();
        $event = staleActivityEvent();

        $this->travel(3599)->seconds();
        BackgroundJobs::run(BackgroundJobMode::Ajax);
        expect(ActivityEvent::find($event->id))->not->toBeNull();

        $this->travel(BackgroundJobs::MIN_SECONDS)->seconds();
        BackgroundJobs::run(BackgroundJobMode::Ajax);
        expect(ActivityEvent::find($event->id))->toBeNull();

        $event = staleActivityEvent();
        $this->travel(86399)->seconds();
        BackgroundJobs::run(BackgroundJobMode::Ajax);
        expect(ActivityEvent::find($event->id))->not->toBeNull();

        $this->travel(BackgroundJobs::MIN_SECONDS)->seconds();
        BackgroundJobs::run(BackgroundJobMode::Ajax);
        expect(ActivityEvent::find($event->id))->toBeNull();
    });

    it('tries a task that never finishes less and less often, after all the others', function () {
        $stoppedAfterHours = [];
        $startedAt = now()->getTimestamp();

        foreach (range(0, 72) as $hour) {
            if (($this->stopPass)()) {
                $stoppedAfterHours[] = $hour;
            }

            // Its retries leave every other task of the pass done; at its interval it keeps its place.
            if (in_array($hour, [1, 5, 17], true)) {
                expect(($this->ranAt)('site-health'))->toBe($startedAt + $hour * 3600)
                    ->and(($this->ranAt)('mail'))->toBe($startedAt + $hour * 3600);
            }

            $this->travel(1)->hour();
        }

        expect($stoppedAfterHours)->toBe([0, 1, 5, 17, 41, 65]);
    });

    it('starts over with the first wait after the task worked again', function () {
        ($this->stopPass)();
        $this->travel(1)->hour();
        ($this->stopPass)();
        $this->travel(4)->hours();
        BackgroundJobs::run(BackgroundJobMode::Ajax);
        $this->travel(1)->day();
        ($this->stopPass)();
        $event = staleActivityEvent();

        $this->travel(1)->hour();
        BackgroundJobs::run(BackgroundJobMode::Ajax);

        expect(ActivityEvent::find($event->id))->toBeNull();
    });

    it('does not start a task again that is still running', function () {
        $running = ($this->stopPass)();
        $startedAt = now()->getTimestamp();

        // Long after the lock of the pass expired.
        $this->travel(3599)->seconds();
        BackgroundJobs::run(BackgroundJobMode::Ajax);
        expect(($this->ranAt)('prune-models'))->toBe($startedAt)
            ->and(($this->ranAt)('mail'))->toBe($startedAt + 3599);

        // It ends after all.
        $running->resume();
        $this->travel(2)->hours();
        BackgroundJobs::run(BackgroundJobMode::Ajax);
        expect(($this->ranAt)('prune-models'))->toBe($startedAt);
    });

    it('is not recorded for the tasks of every pass, which run again soon anyway', function () {
        BackgroundJobs::run(BackgroundJobMode::Ajax);
        Setting::query()->whereKey(BackgroundJobs::TASKS_STOPPED)->delete();

        $this->travel(BackgroundJobs::MIN_SECONDS)->seconds();
        BackgroundJobs::run(BackgroundJobMode::Ajax);

        expect(($this->ranAt)('mail'))->toBe(now()->getTimestamp())
            ->and(Setting::query()->whereKey(BackgroundJobs::TASKS_STOPPED)->exists())->toBeFalse();
    });

    it('lets a task that fails by itself wait for its interval, as before', function () {
        $runs = 0;
        Event::listen(function (ModelsPruned $event) use (&$runs) {
            $runs++;

            throw new RuntimeException('The table is broken.');
        });

        foreach ([0, 2, 21, 2] as $hours) {
            $this->travel($hours)->hours();
            staleActivityEvent();
            BackgroundJobs::run(BackgroundJobMode::Ajax);
            $ran[] = $runs;
        }

        expect($ran)->toBe([1, 1, 1, 2]);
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
