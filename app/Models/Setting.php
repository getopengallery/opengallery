<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Runtime key/value settings (active theme, enabled plugins, site name...).
 * Reads are cached forever and flushed on write. Within one request (or
 * queued job) the cached values are read from the cache store only once
 * (Cache::memo()); every read after that comes from memory.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    private const CACHE_KEY = 'gallery.settings';

    /** While putMany() writes: the cached values are dropped when they are next read, or at the end. */
    private static bool $writingMany = false;

    private static bool $outdated = false;

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$writingMany ? self::$outdated = true : self::forgetCached());
        static::deleted(fn () => self::forgetCached());
    }

    /** Drops the cached values (in memory and in the cache $store, default: the configured one). */
    public static function forgetCached(?string $store = null): void
    {
        Cache::memo($store)->forget(self::CACHE_KEY);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::cachedValues()[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * Stores several values in their order, like put() for each, but looks the
     * stored ones up together and drops the cached values once. When one value
     * cannot be written, the ones before it stay stored.
     *
     * @param  array<string, mixed>  $values  setting key => value
     */
    public static function putMany(array $values): void
    {
        $stored = static::query()->findMany(array_keys($values))->keyBy('key');
        self::$writingMany = true;

        try {
            foreach ($values as $key => $value) {
                $stored->has($key) ? $stored[$key]->update(['value' => $value]) : self::put($key, $value);
            }
        } finally {
            self::$writingMany = false;
            self::forgetOutdated();
        }
    }

    private static function forgetOutdated(): void
    {
        if (self::$outdated) {
            self::$outdated = false;
            self::forgetCached();
        }
    }

    /**
     * Loaded during boot (themes/plugins), so it must survive a missing
     * table, e.g. before the first `php artisan migrate`.
     *
     * @return array<string, mixed>
     */
    private static function cachedValues(): array
    {
        self::forgetOutdated();

        try {
            return Cache::memo()->rememberForever(self::CACHE_KEY, fn () => static::query()->pluck('value', 'key')->all());
        } catch (Throwable) {
            return [];
        }
    }
}
