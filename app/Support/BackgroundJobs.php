<?php

namespace App\Support;

use App\Enums\BackgroundJobMode;
use App\Models\Setting;
use App\Support\Dashboard\SiteHealth;
use App\Support\Updates\UpdateInstaller;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Regular housekeeping ("background jobs"), started the way chosen in
 * Admin → Settings (SiteSettings::backgroundJobs()): by visitors' browsers
 * (AJAX), by an outside service opening the webcron address, or by the
 * server's cron job (`schedule:run`, which calls `gallery:background-jobs`).
 *
 * run() makes at most one pass per MIN_SECONDS. Each task in tasks() runs
 * when its own interval has passed; sending waiting e-mails (MailQueue) and,
 * with queued conversions on the database queue, working through waiting jobs
 * are tasks too, so no separate queue worker is needed.
 *
 * All tasks of a pass share one time budget (PASS_SECONDS), because many hosts
 * stop a web request after 30 seconds. Tasks with a time limit leave
 * MIN_TASK_SECONDS for each such task after them. What does not fit waits for
 * the next pass and is first in line there.
 */
class BackgroundJobs
{
    /** Setting: the last pass as ['at' => unix time, 'via' => BackgroundJobMode value]. */
    public const LAST_RUN = 'jobs.last_run';

    /** Setting: task key => unix time it last ran. */
    public const TASKS_RUN = 'jobs.tasks';

    /** Setting: task key => how many times in a row it was started and not finished, because the server stopped the pass. */
    public const TASKS_STOPPED = 'jobs.tasks_stopped';

    /** Setting: the secret part of the webcron address. */
    public const WEBCRON_TOKEN = 'jobs.webcron_token';

    /** Shortest time between two passes, in seconds (a little under a minute, so a cron job every minute is never skipped). */
    public const MIN_SECONDS = 55;

    /** How long after a pass visitors' browsers start the next one (AJAX), in seconds. */
    public const AJAX_SECONDS = 300;

    /** The same while thumbnails are made in the background, e-mails wait or photos are compressed, so they do not wait long. */
    public const AJAX_QUEUE_SECONDS = 60;

    /**
     * The time budget of one pass in a web request, in seconds. The last task
     * finishes the photo or e-mail it is at, so this stays well below 30.
     */
    public const PASS_SECONDS = 20;

    /** The same for the server's cron job, which no web server stops. */
    public const CRON_PASS_SECONDS = 60;

    /** No task starts with less time left, and each task with a time limit gets at least this, in seconds. */
    public const MIN_TASK_SECONDS = 2;

    /** How long one pass works through queued jobs at most, in seconds. */
    public const QUEUE_SECONDS = 20;

    /** Without a pass for this long, site health reports that the jobs do not run. */
    public const LATE_SECONDS = 26 * 3600;

    /**
     * When a task the server stopped in the middle is tried again, if that is
     * sooner than its interval: after one hour, then four, then twelve, then
     * only at its interval. The first one is far longer than any task takes,
     * so a task that is still running is not started a second time.
     */
    public const RETRY_SECONDS = [3600, 14400, 43200];

    private const HOUR = 3600;

    private const DAY = 86400;

    private const LOCK = 'gallery.background-jobs';

    /** How long a stopped pass keeps the others from starting; a pass that ends gives the lock back at once. */
    private const LOCK_SECONDS = self::QUEUE_SECONDS + 600;

    /** Cache key prefix: when each trigger last called run(), even if the pass was skipped. */
    private const SEEN = 'gallery.background-jobs.seen.';

    /**
     * The tasks of a pass: how often each runs and, for those that work
     * through a backlog, how long one pass may spend on it at most (both in
     * seconds). `run` gets the seconds it may really spend.
     *
     * @return array<string, array{interval: int, seconds?: int, run: callable(int): mixed}>
     */
    private static function tasks(): array
    {
        $tasks = [
            // Activity log retention (ActivityEvent is mass-prunable).
            'prune-models' => ['interval' => self::DAY, 'run' => fn () => Artisan::call('model:prune')],
            'prune-uploads' => ['interval' => self::DAY, 'run' => fn () => PhotoUploads::prune()],
            // The `small` size for photos uploaded before it existed, a few seconds per pass.
            'small-thumbnails' => ['interval' => self::MIN_SECONDS, 'seconds' => SmallThumbnails::SECONDS, 'run' => fn (int $seconds) => SmallThumbnails::makeMissing($seconds)],
            // Photos stored before compression was turned on, after an admin asked for it.
            'compress-existing' => ['interval' => self::MIN_SECONDS, 'seconds' => PhotoCompression::SECONDS, 'run' => fn (int $seconds) => PhotoCompression::compressExisting($seconds)],
            // Sizes of the generated files of photos stored before the statistics recorded them.
            'media-sizes' => ['interval' => self::MIN_SECONDS, 'seconds' => MediaSizes::SECONDS, 'run' => fn (int $seconds) => MediaSizes::fillMissing($seconds)],
            // The site health checks that scan tables and files, so the dashboard only reads them;
            // then people who change settings are told about new problems.
            'site-health' => ['interval' => SiteHealth::REFRESH_SECONDS, 'run' => function (): void {
                SiteHealth::refresh();
                SiteHealthNotices::check();
            }],
            // Notifications older than Inbox::KEEP_DAYS.
            'prune-notifications' => ['interval' => self::DAY, 'run' => fn () => Inbox::prune()],
            // Does nothing unless the admin turned update checks on.
            'update-check' => ['interval' => self::DAY, 'run' => fn () => UpdateCheck::run()],
            // Update preparations nobody finished.
            'prune-updates' => ['interval' => self::DAY, 'run' => fn () => UpdateInstaller::prune()],
            // Database downloads nobody fetched: the files hold password hashes.
            'prune-database-exports' => ['interval' => self::HOUR, 'run' => fn () => DatabaseExport::prune()],
            // Waiting e-mails, and other work that must not happen during a request.
            'notices' => ['interval' => self::MIN_SECONDS, 'seconds' => MailQueue::NOTICE_SECONDS, 'run' => fn (int $seconds) => MailQueue::workNotices($seconds)],
            'mail' => ['interval' => self::MIN_SECONDS, 'seconds' => MailQueue::MAIL_SECONDS, 'run' => fn (int $seconds) => MailQueue::workMail($seconds)],
        ];

        if (self::worksQueue()) {
            $tasks['queue'] = ['interval' => self::MIN_SECONDS, 'seconds' => self::QUEUE_SECONDS, 'run' => fn (int $seconds) => Artisan::call('queue:work', [
                'connection' => config('queue.default'),
                '--max-time' => $seconds,
                '--tries' => 3,
                ...MailQueue::WORKER_OPTIONS,
            ])];
        }

        return $tasks;
    }

    /**
     * Makes a pass unless the last one was less than MIN_SECONDS ago or
     * another pass is running.
     *
     * @return bool whether a pass ran
     */
    public static function run(BackgroundJobMode $via): bool
    {
        Cache::put(self::SEEN.$via->value, now()->getTimestamp(), self::LATE_SECONDS);

        if (! self::due(self::MIN_SECONDS)) {
            return false;
        }

        if (! app()->runningInConsole()) {
            ignore_user_abort(true);
            @set_time_limit(self::QUEUE_SECONDS + 120);
        }

        return (bool) Cache::lock(self::LOCK, self::LOCK_SECONDS)->get(function () use ($via): bool {
            if (! self::due(self::MIN_SECONDS)) {
                return false;
            }

            $startedAt = now()->getTimestamp();
            Setting::put(self::LAST_RUN, ['at' => $startedAt, 'via' => $via->value]);

            self::runTasks($startedAt, $via === BackgroundJobMode::Cron ? self::CRON_PASS_SECONDS : self::PASS_SECONDS);

            return true;
        });
    }

    /**
     * Runs the tasks that are due, those that ran longest ago first, until
     * $budget seconds are used up. Every task of a pass is remembered with the
     * start of the pass, so tasks there was no time for come first in the next
     * one. A task is remembered before it runs: if the server stops the
     * request in the middle of it, the next pass goes on with the others. Such
     * a task does not wait for its whole interval (RETRY_SECONDS), but until
     * then it only comes after all other tasks, in case it is stopped again.
     */
    private static function runTasks(int $startedAt, int $budget): void
    {
        $deadline = now()->addSeconds($budget);
        $ran = (array) Setting::get(self::TASKS_RUN, []);
        $stopped = (array) Setting::get(self::TASKS_STOPPED, []);
        $secondsSince = fn (string $key): int => $startedAt - (int) ($ran[$key] ?? 0);

        $due = collect(self::tasks())
            ->filter(fn (array $task, string $key) => $secondsSince($key) >= min($task['interval'], self::RETRY_SECONDS[($stopped[$key] ?? 0) - 1] ?? $task['interval']))
            ->sortBy(fn (array $task, string $key) => [$secondsSince($key) < $task['interval'], -$secondsSince($key)]);
        $limitedLeft = $due->whereNotNull('seconds')->count();

        foreach ($due as $key => $task) {
            $secondsLeft = (int) floor(now()->diffInSeconds($deadline));

            if ($secondsLeft < self::MIN_TASK_SECONDS) {
                break;
            }

            $limitedLeft -= isset($task['seconds']) ? 1 : 0;
            $seconds = max(self::MIN_TASK_SECONDS, min($task['seconds'] ?? $secondsLeft, $secondsLeft - $limitedLeft * self::MIN_TASK_SECONDS));

            // Tasks that run again soon anyway need no record of whether they finished.
            $isRetried = $task['interval'] > self::RETRY_SECONDS[0];

            if ($isRetried) {
                $stopped[$key] = ($stopped[$key] ?? 0) + 1;
                Setting::put(self::TASKS_STOPPED, $stopped);
            }

            $ran[$key] = $startedAt;
            Setting::put(self::TASKS_RUN, $ran);

            try {
                $task['run']($seconds);
            } catch (Throwable $exception) {
                report($exception);
            }

            if ($isRetried) {
                unset($stopped[$key]);
                Setting::put(self::TASKS_STOPPED, $stopped);
            }
        }
    }

    /** Whether a page should start a pass from the visitor's browser now. */
    public static function ajaxDue(): bool
    {
        if (SiteSettings::backgroundJobs() !== BackgroundJobMode::Ajax) {
            return false;
        }

        return self::due(self::AJAX_SECONDS)
            || (self::due(self::AJAX_QUEUE_SECONDS) && (self::worksQueue() || MailQueue::hasWork() || PhotoCompression::hasWork()));
    }

    /**
     * Whether the jobs seem not to run: no pass for LATE_SECONDS, or never
     * one while cron or webcron is chosen. (With AJAX the next page view
     * starts the first pass.)
     */
    public static function isLate(): bool
    {
        $last = self::lastRun();

        if ($last === null) {
            return SiteSettings::backgroundJobs() !== BackgroundJobMode::Ajax;
        }

        return $last['at']->lt(now()->subSeconds(self::LATE_SECONDS));
    }

    /** @return array{at: CarbonImmutable, via: ?BackgroundJobMode}|null the last pass, if any */
    public static function lastRun(): ?array
    {
        $last = Setting::get(self::LAST_RUN);

        if (! is_array($last) || ! is_numeric($last['at'] ?? null)) {
            return null;
        }

        return [
            'at' => CarbonImmutable::createFromTimestamp((int) $last['at'], config('app.timezone')),
            'via' => BackgroundJobMode::tryFrom((string) ($last['via'] ?? '')),
        ];
    }

    /** When $via last tried to start a pass (kept for LATE_SECONDS), so the settings page can tell whether a cron job or webcron service is set up. */
    public static function lastSeen(BackgroundJobMode $via): ?CarbonImmutable
    {
        $seen = Cache::get(self::SEEN.$via->value);

        return is_numeric($seen) ? CarbonImmutable::createFromTimestamp((int) $seen, config('app.timezone')) : null;
    }

    /** Whether queued jobs are worked through by the passes (queued conversions on the database queue). */
    public static function worksQueue(): bool
    {
        return (bool) config('gallery.queue_conversions')
            && config('queue.connections.'.config('queue.default').'.driver') === 'database';
    }

    public static function webcronUrl(): string
    {
        return route('background-jobs.webcron', ['token' => self::webcronToken()]);
    }

    /** Whether $token is the secret of the webcron address. */
    public static function isWebcronToken(string $token): bool
    {
        $stored = Setting::get(self::WEBCRON_TOKEN);

        return is_string($stored) && $stored !== '' && hash_equals($stored, $token);
    }

    /** Replaces the webcron address; the old one stops working. */
    public static function renewWebcronToken(): void
    {
        Setting::put(self::WEBCRON_TOKEN, Str::random(40));
    }

    private static function webcronToken(): string
    {
        if (! is_string(Setting::get(self::WEBCRON_TOKEN))) {
            self::renewWebcronToken();
        }

        return (string) Setting::get(self::WEBCRON_TOKEN);
    }

    /** Whether the last pass was at least $seconds ago (or there was none). */
    private static function due(int $seconds): bool
    {
        $last = self::lastRun();

        return $last === null || $last['at']->getTimestamp() <= now()->getTimestamp() - $seconds;
    }
}
