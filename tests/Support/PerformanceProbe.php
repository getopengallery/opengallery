<?php

namespace Tests\Support;

use App\Models\User;
use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\DatabaseTransactionsManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Livewire\Features\SupportModels\SupportModels;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;

/**
 * Measures one request the way a shared host runs it: a fresh application for
 * every request, with the sessions and the cache in the database. The
 * application shares the PDO connection of the test, so it sees the test's data.
 *
 * `request()` runs a warm-up and then `RUNS` requests. Numbers are of the
 * median request: `boot_ms` (creating the application), `ms` (handling the
 * request), `queries` (up to the response) and `after` (queries after it, such
 * as saving the session).
 */
final class PerformanceProbe
{
    public const RUNS = 5;

    /**
     * @param  array<string, mixed>  $server
     * @param  array<string, mixed>  $payload  sent as JSON when given
     * @return array<string, mixed>
     */
    public static function request(string $url, ?User $as = null, string $method = 'GET', array $payload = [], array $server = [], array $sessionData = [], int $runs = self::RUNS, ?Closure $beforeEach = null): array
    {
        $samples = [];

        for ($run = 0; $run <= $runs; $run++) {
            $beforeEach?->__invoke();
            $sample = self::once($url, $as, $method, $payload, $server, $sessionData);

            if ($run > 0) {
                $samples[] = $sample;
            }
        }

        usort($samples, fn (array $a, array $b) => $a['ms'] <=> $b['ms']);

        return $samples[intdiv(count($samples), 2)];
    }

    /**
     * Opens a page, then sends Livewire updates to the component named in it, as the browser does.
     * A `__lazyLoad` call without parameters gets the token from the page's placeholder. `$steps`
     * are sent first, unmeasured, each on the snapshot the one before answered with (to mount an
     * action before its form is submitted, for example).
     *
     * @param  array<string, mixed>  $updates
     * @param  list<array{method: string, params?: list<mixed>}>  $calls
     * @param  array<string, mixed>  $sessionData
     * @param  list<array{updates?: array<string, mixed>, calls?: list<array{method: string, params?: list<mixed>}>}>  $steps
     * @return array<string, mixed>
     */
    public static function livewire(string $url, User $as, string $component, array $updates = [], array $calls = [], ?Closure $beforeEach = null, array $sessionData = [], int $runs = self::RUNS, array $steps = []): array
    {
        $page = self::once($url, $as, sessionData: $sessionData);
        $snapshot = self::snapshot($page['content'], $component);
        $token = self::lazyToken($page['content'], $snapshot);
        $uri = app('livewire')->getUpdateUri();

        foreach ($steps as $step) {
            $answer = self::once($uri, $as, 'POST', self::livewirePayload($snapshot, $step['updates'] ?? [], $step['calls'] ?? [], $token), ['HTTP_X_LIVEWIRE' => '1'], $sessionData);
            $snapshot = json_decode($answer['content'], true)['components'][0]['snapshot'] ?? throw new \RuntimeException('A Livewire step did not answer with a snapshot (status '.$answer['status'].').');
        }

        return self::request($uri, $as, 'POST', self::livewirePayload($snapshot, $updates, $calls, $token), ['HTTP_X_LIVEWIRE' => '1'], sessionData: $sessionData, runs: $runs, beforeEach: $beforeEach);
    }

    /**
     * @param  array<string, mixed>  $updates
     * @param  list<array{method: string, params?: list<mixed>}>  $calls
     * @return array<string, mixed>
     */
    private static function livewirePayload(string $snapshot, array $updates, array $calls, ?string $token): array
    {
        return ['components' => [[
            'snapshot' => $snapshot,
            'updates' => (object) $updates,
            'calls' => array_map(fn (array $call) => ['path' => '', 'method' => $call['method'], 'params' => $call['params'] ?? ($call['method'] === '__lazyLoad' ? [$token] : [])], $calls),
        ]]];
    }

    /** The token a lazy component's placeholder sends back to load it. */
    private static function lazyToken(string $html, string $snapshot): ?string
    {
        preg_match_all('/<div\b[^>]*wire:snapshot="[^"]*"[^>]*>/', $html, $tags);

        foreach ($tags[0] as $tag) {
            if (str_contains(html_entity_decode($tag, ENT_QUOTES), $snapshot) && preg_match('/__lazyLoad\(\'([^\']*)\'\)/', html_entity_decode($tag, ENT_QUOTES), $match)) {
                return $match[1];
            }
        }

        return null;
    }

    /** The snapshot of the first component whose name contains $component. */
    public static function snapshot(string $html, string $component): string
    {
        preg_match_all('/wire:snapshot="([^"]*)"/', $html, $matches);
        $names = [];

        foreach ($matches[1] as $encoded) {
            $snapshot = html_entity_decode($encoded, ENT_QUOTES);
            $name = json_decode($snapshot, true)['memo']['name'] ?? '';
            $names[] = $name;

            if (str_contains($name, $component)) {
                return $snapshot;
            }
        }

        throw new \RuntimeException("No Livewire component like [{$component}]. Found: ".implode(', ', $names));
    }

    /** Throws the statistics cache away, for pages measured while it is cold. */
    public static function forgetStatistics(): void
    {
        DB::table('cache')->where('key', 'like', '%stat%')->delete();
    }

    /** @return array<string, mixed> */
    public static function once(string $url, ?User $as = null, string $method = 'GET', array $payload = [], array $server = [], array $sessionData = []): array
    {
        $testApp = app();
        $connection = DB::connection();
        $disks = ['gallery' => Storage::disk('gallery'), 'local' => Storage::disk('local')];
        [$sessionId, $cookieName] = self::session($as, $sessionData);

        // Livewire remembers the models it resolved for the length of a request; here the process outlives it.
        SupportModels::$resolvedModels = [];
        SupportModels::$staleModels = [];

        gc_collect_cycles();
        memory_reset_peak_usage();
        $memory = memory_get_usage();
        $started = hrtime(true);
        $app = self::bootApplication($connection, $disks);
        $bootMs = (hrtime(true) - $started) / 1e6;

        $queries = [];
        $phase = 'request';
        $lazy = [];
        $app['db']->connection()->listen(function ($query) use (&$queries, &$phase): void {
            $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings, 'ms' => $query->time, 'phase' => $phase];
        });
        Model::preventLazyLoading();
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) use (&$lazy): void {
            $lazy[] = class_basename($model).'::'.$relation;
        });

        try {
            $content = $payload === [] ? null : json_encode($payload);
            $path = preg_replace('#^https?://[^/?]+#', '', $url) ?: '/';
            $path = str_starts_with($path, '?') ? '/'.$path : $path;
            $request = Request::create(rtrim((string) config('app.url'), '/').$path, $method, [], [
                $cookieName => encrypt(CookieValuePrefix::create($cookieName, app('encrypter')->getKey()).$sessionId, false),
            ], [], ['HTTP_USER_AGENT' => 'Mozilla/5.0', 'REMOTE_ADDR' => '203.0.113.7'] + $server + ($content === null ? [] : ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json']), $content);

            if ($method !== 'GET') {
                $request->headers->set('X-CSRF-TOKEN', 'performance-token');
            }

            $kernel = $app->make(Kernel::class);
            $started = hrtime(true);
            $response = $kernel->handle($request);
            $body = self::body($response);
            $ms = (hrtime(true) - $started) / 1e6;
            $phase = 'after';
            $kernel->terminate($request, $response);
            $peak = memory_get_peak_usage() - $memory;
        } finally {
            Model::preventLazyLoading(false);
            self::restore($testApp);
        }

        $before = array_values(array_filter($queries, fn (array $query) => $query['phase'] === 'request'));
        $perSql = array_count_values(array_column($before, 'sql'));
        $exact = array_count_values(array_map(fn (array $query) => $query['sql'].json_encode($query['bindings']), $before));
        $duplicates = array_filter($perSql, fn (int $count) => $count > 1);
        arsort($duplicates);
        usort($before, fn (array $a, array $b) => $b['ms'] <=> $a['ms']);

        return [
            'status' => $response->getStatusCode(),
            'queries' => count($before),
            'duplicates' => array_sum($duplicates) - count($duplicates),
            'exact_duplicates' => array_sum($exact) - count($exact),
            'writes' => count(array_filter($queries, fn (array $query) => preg_match('/^(insert|update|delete|replace)/i', $query['sql']) === 1)),
            'after' => count($queries) - count($before),
            'query_ms' => round(array_sum(array_column($before, 'ms')), 2),
            'ms' => round($ms, 1),
            'boot_ms' => round($bootMs, 1),
            'peak_mb' => round($peak / 1048576, 1),
            'bytes' => strlen($body),
            'gzip' => strlen((string) gzencode($body, 6)),
            'images' => preg_match_all('/<img\b/i', $body),
            'lazy_images' => preg_match_all('/loading="lazy"/i', $body),
            'assets' => preg_match_all('/<(script\b[^>]*\bsrc=|link\b[^>]*rel="(stylesheet|modulepreload)")/i', $body),
            'nodes' => preg_match_all('/<[a-z]/i', $body),
            'lazy' => array_count_values($lazy),
            'top_duplicates' => array_slice(array_map(fn (string $sql, int $count) => $count.'× '.Str::limit($sql, 260), array_keys($duplicates), $duplicates), 0, 6),
            'slowest' => array_map(fn (array $query) => $query['ms'].' ms '.Str::limit($query['sql'], 320), array_slice($before, 0, 4)),
            'sql' => array_map(fn (array $query) => $query['sql'], $queries),
            'headers' => $response->headers->all(),
            'content' => $body,
        ];
    }

    /** @return array<string, mixed> the queries, time and memory of $work in the test's own application */
    public static function work(Closure $work, int $runs = self::RUNS): array
    {
        $samples = [];
        $queries = [];
        $listening = false;
        // One listener for every run: they cannot be taken away again, so a listener per run would count each query several times.
        DB::listen(function ($query) use (&$queries, &$listening): void {
            $listening ? $queries[] = ['sql' => $query->sql, 'ms' => $query->time] : null;
        });

        for ($run = 0; $run <= $runs; $run++) {
            $queries = [];
            $listening = true;
            gc_collect_cycles();
            memory_reset_peak_usage();
            $memory = memory_get_usage();
            $started = hrtime(true);
            $result = $work();
            $ms = (hrtime(true) - $started) / 1e6;
            $listening = false;
            $perSql = array_filter(array_count_values(array_column($queries, 'sql')), fn (int $count) => $count > 1);
            arsort($perSql);

            if ($run > 0 || $runs === 0) {
                $samples[] = [
                    'queries' => count($queries), 'duplicates' => array_sum($perSql) - count($perSql), 'query_ms' => round(array_sum(array_column($queries, 'ms')), 2),
                    'ms' => round($ms, 2), 'peak_mb' => round((memory_get_peak_usage() - $memory) / 1048576, 1), 'result' => is_scalar($result) ? $result : null,
                    'top_duplicates' => array_slice(array_map(fn (string $sql, int $count) => $count.'× '.Str::limit($sql, 260), array_keys($perSql), $perSql), 0, 6),
                    'sql' => array_column($queries, 'sql'),
                ];
            }
        }

        usort($samples, fn (array $a, array $b) => $a['ms'] <=> $b['ms']);

        return $samples[intdiv(count($samples), 2)];
    }

    /** @param  array<string, object>  $disks  the test's disks (faked or not), which the request uses too */
    private static function bootApplication(Connection $connection, array $disks): Application
    {
        /** @var Application $app */
        $app = require base_path('bootstrap/app.php');
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $app['config']->set(['session.driver' => 'database', 'cache.default' => 'database', 'cache.stores.database.lock_connection' => null]);
        });
        // The same database, inside the transaction of the test, before anything asks for it.
        $app->extend('db', function ($db) use ($connection) {
            $own = $db->connection();
            $own->setPdo($connection->getPdo())->setReadPdo($connection->getPdo());
            (new ReflectionProperty(Connection::class, 'transactions'))->setValue($own, $connection->transactionLevel());
            $manager = new DatabaseTransactionsManager([$own->getName()]);
            $own->setTransactionManager($manager);

            return $db;
        });
        $app->make(Kernel::class)->bootstrap();
        foreach ($disks as $name => $disk) {
            Storage::set($name, $disk);
        }
        Sleep::fake();

        return $app;
    }

    private static function restore(Application $testApp): void
    {
        Facade::clearResolvedInstances();
        Container::setInstance($testApp);
        Facade::setFacadeApplication($testApp);
        Model::setConnectionResolver($testApp['db']);
        Model::clearBootedModels();
        Model::setEventDispatcher($testApp['events']);
    }

    /** @return array{string, string} a signed-in (or guest) session in the database, and the cookie's name */
    private static function session(?User $as, array $data): array
    {
        $id = substr(hash('sha256', 'performance-'.($as?->id ?? 'guest').json_encode($data)), 0, 40);
        $guard = app('auth')->guard('web');
        $payload = ['_token' => 'performance-token'] + $data;

        if ($as !== null) {
            $payload[$guard->getName()] = $as->id;
            $payload['password_hash_web'] = $guard->hashPasswordForCookie($as->getAuthPassword());
        }

        DB::table('sessions')->updateOrInsert(['id' => $id], [
            'user_id' => $as?->id, 'ip_address' => '203.0.113.7', 'user_agent' => 'Mozilla/5.0',
            'payload' => base64_encode(json_encode($payload)), 'last_activity' => now()->getTimestamp(),
        ]);

        return [$id, config('session.cookie')];
    }

    private static function body(Response $response): string
    {
        if (($content = $response->getContent()) !== false) {
            return $content;
        }

        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }
}
