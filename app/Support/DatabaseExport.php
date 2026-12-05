<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use App\Support\Updates\DatabaseBackup;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Writes OpenGallery's tables into one `.sql.gz` file for an administrator to
 * keep, in portions that fit a shared-hosting request. It imports with
 * phpMyAdmin, the mysql client or sqlite3.
 *
 * Unlike App\Support\Updates\DatabaseBackup, whose files only the updater can
 * restore and which expects the site to be offline, the gallery stays online
 * here. Tables without a numeric id (links between records, settings) are read
 * at the start; the others follow in portions, without rows added since.
 *
 * The helpers that look at tables mirror DatabaseBackup, which is not changed
 * for this because it is part of the updater.
 */
final class DatabaseExport
{
    private const BATCH = 500;

    /** Largest INSERT statement, well below the packet limit of MySQL and MariaDB. */
    private const STATEMENT_BYTES = 1024 * 1024;

    /** Recreated empty: rebuilt by themselves, and sessions must not leave the server. */
    private const WITHOUT_ROWS = ['cache', 'cache_locks', 'sessions'];

    /** Files nobody downloaded are removed after this long. */
    private const ABANDONED_SECONDS = 3600;

    private static ?string $root = null;

    private Connection $db;

    public function __construct(private string $directory, ?string $connection = null)
    {
        $this->db = DB::connection($connection);
    }

    /** Only super administrators: the file holds everyone's password hashes. */
    public static function allowed(?User $user): bool
    {
        return $user?->hasRole(Role::SuperAdmin->value) ?? false;
    }

    /** A new export in its own folder, so two people cannot write into one file. */
    public static function create(): self
    {
        self::prune();

        return new self(self::root().'/'.Str::random(32));
    }

    public static function find(string $id): ?self
    {
        return preg_match('/^[A-Za-z0-9]{32}$/', $id) && is_dir(self::root()."/{$id}") ? new self(self::root()."/{$id}") : null;
    }

    /** Removes exports older than an hour (background jobs and every new export). */
    public static function prune(): void
    {
        foreach (glob(self::root().'/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $export = new self($directory);

            // Without a state file the export is just starting; the folder's own time counts then.
            if (now()->getTimestamp() - (int) ($export->state()['started_at'] ?? filemtime($directory)) > self::ABANDONED_SECONDS) {
                $export->delete();
            }
        }
    }

    /** Points the folder of all exports elsewhere (tests); null restores it. */
    public static function useRoot(?string $root): void
    {
        self::$root = $root;
    }

    public static function root(): string
    {
        return self::$root ?? storage_path('app/database-exports');
    }

    public function id(): string
    {
        return basename($this->directory);
    }

    public function file(): string
    {
        return "{$this->directory}/database.sql.gz";
    }

    public function isComplete(): bool
    {
        return ($this->state()['complete'] ?? false) && is_file($this->file());
    }

    public function delete(): void
    {
        File::deleteDirectory($this->directory);
    }

    /**
     * Writes the structure of every table and, in one transaction, the tables
     * that cannot be read in portions.
     *
     * @param  list<string>|null  $migrationPaths  folders with migrations (default: core and plugins)
     */
    public function start(?array $migrationPaths = null): void
    {
        if (! is_dir($this->directory) && ! @mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
            $this->fail();
        }

        $migrationPaths ??= [database_path('migrations'), ...(glob(base_path('plugins/*/database/migrations'), GLOB_ONLYDIR) ?: [])];

        $this->inUtc(fn () => $this->db->transaction(function () use ($migrationPaths) {
            $names = array_values(array_intersect((new DatabaseBackup($this->directory, $this->db->getName()))->ownedTables($migrationPaths), $this->existingTables()));
            $this->write($this->header());

            foreach ($names as $name) {
                $this->write('DROP TABLE IF EXISTS '.$this->quoteName($name).";\n".implode(";\n", $this->schemaOf($name)).";\n");
            }

            $state = ['tables' => [], 'index' => 0, 'cursor' => null, 'written' => 0, 'total' => 0, 'complete' => false, 'started_at' => now()->getTimestamp()];

            foreach ($names as $name) {
                $table = $this->withoutPrefix($name);

                if (in_array($table, self::WITHOUT_ROWS, true)) {
                    continue;
                }

                $key = $this->numericKey($table);

                if ($key === null) {
                    $this->writeWholeTable($table);

                    continue;
                }

                if (($highest = $this->db->table($table)->max($key)) !== null) {
                    $state['tables'][] = ['name' => $table, 'key' => $key, 'highest' => $highest];
                    $state['total'] += $this->db->table($table)->count();
                }
            }

            $this->save($state);
        }));
    }

    /**
     * Writes the next portion, until $deadline.
     *
     * @return bool whether the file is complete
     */
    public function advance(float $deadline): bool
    {
        $state = $this->state() ?? $this->fail();

        $this->inUtc(function () use (&$state, $deadline) {
            while (! $state['complete']) {
                $table = $state['tables'][$state['index']] ?? null;

                if ($table === null) {
                    $this->write($this->footer());
                    $state['complete'] = true;
                } else {
                    $query = $this->db->table($table['name'])
                        ->where($table['key'], '<=', $table['highest'])
                        ->orderBy($table['key'])
                        ->limit(self::BATCH);

                    if ($state['cursor'] !== null) {
                        $query->where($table['key'], '>', $state['cursor']);
                    }

                    $rows = $query->get()->all();
                    $this->writeRows($table['name'], $rows);
                    $state['written'] += count($rows);

                    if (count($rows) < self::BATCH) {
                        $state = [...$state, 'index' => $state['index'] + 1, 'cursor' => null];
                    } else {
                        $state['cursor'] = ((array) end($rows))[$table['key']];
                    }
                }

                $this->save($state);

                if (microtime(true) >= $deadline) {
                    break;
                }
            }
        });

        return $state['complete'];
    }

    public function percent(): int
    {
        $state = $this->state();

        if ($state === null || $state['complete']) {
            return $state === null ? 0 : 100;
        }

        return (int) min(99, 100 * $state['written'] / max(1, $state['total']));
    }

    /**
     * Reads a table in one go, a few rows in memory at a time.
     *
     * shortcut: all such tables are written within the first request, page them by
     * their composite key once a gallery's link tables no longer fit in it.
     */
    private function writeWholeTable(string $table): void
    {
        $query = $this->db->table($table);

        foreach ($this->orderColumns($table) as $column) {
            $query->orderBy($column);
        }

        $query->chunk(self::BATCH, fn ($rows) => $this->writeRows($table, $rows->all()));
    }

    /** @param  array<int, object>  $rows */
    private function writeRows(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $columns = implode(', ', array_map($this->quoteName(...), array_keys((array) $rows[0])));
        $insert = 'INSERT INTO '.$this->quoteName($this->db->getTablePrefix().$table)." ({$columns}) VALUES\n";
        $values = [];
        $bytes = 0;

        foreach ($rows as $row) {
            $line = '('.implode(', ', array_map($this->literal(...), array_values((array) $row))).')';

            if ($values !== [] && $bytes + strlen($line) > self::STATEMENT_BYTES) {
                $this->write($insert.implode(",\n", $values).";\n");
                [$values, $bytes] = [[], 0];
            }

            $values[] = $line;
            $bytes += strlen($line);
        }

        $this->write($insert.implode(",\n", $values).";\n");
    }

    /** One value as SQL. Bytes that are not plain text go in as hexadecimal. */
    private function literal(mixed $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_bool($value) => $value ? '1' : '0',
            is_int($value) => (string) $value,
            is_float($value) => var_export($value, true),
            ! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0") => "X'".bin2hex($value)."'",
            default => (string) $this->db->getPdo()->quote($value),
        };
    }

    private function header(): string
    {
        $settings = $this->isSqlite()
            ? "PRAGMA foreign_keys = OFF;\n"
            : "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS = 0;\n";

        return '-- OpenGallery '.AppVersion::current().' database, '.now()->toIso8601String()."\n-- Photo files are not included.\n{$settings}";
    }

    private function footer(): string
    {
        return ($this->isSqlite() ? "PRAGMA foreign_keys = ON;\n" : "SET FOREIGN_KEY_CHECKS = 1;\n")."-- The export is complete.\n";
    }

    /** Appends to the file; a gzip file may consist of several parts. */
    private function write(string $sql): void
    {
        $handle = @gzopen($this->file(), 'ab6') ?: $this->fail();
        $written = gzwrite($handle, $sql);
        gzclose($handle);

        if ($written !== strlen($sql)) {
            $this->fail();
        }
    }

    /** Dates with a time zone (TIMESTAMP columns) are read, and imported, as UTC. */
    private function inUtc(callable $callback): void
    {
        if ($this->isSqlite()) {
            $callback();

            return;
        }

        $before = $this->db->scalar('SELECT @@session.time_zone');
        $this->db->statement("SET time_zone = '+00:00'");

        try {
            $callback();
        } finally {
            $this->db->statement('SET time_zone = ?', [$before]);
        }
    }

    /** @return list<string> */
    private function existingTables(): array
    {
        if ($this->isSqlite()) {
            return array_column($this->db->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"), 'name');
        }

        return array_map(
            fn (object $row): string => (string) array_values((array) $row)[0],
            $this->db->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"),
        );
    }

    /** @return list<string> the statements that recreate $name with its indexes */
    private function schemaOf(string $name): array
    {
        if ($this->isSqlite()) {
            return array_column($this->db->select(
                "SELECT sql FROM sqlite_master WHERE tbl_name = ? AND sql IS NOT NULL ORDER BY CASE type WHEN 'table' THEN 0 ELSE 1 END",
                [$name],
            ), 'sql');
        }

        return [(string) array_values((array) $this->db->selectOne('SHOW CREATE TABLE '.$this->quoteName($name)))[1]];
    }

    /** The primary key, if it is one numeric column: only then can "rows added since" be told apart. */
    private function numericKey(string $table): ?string
    {
        $schema = $this->db->getSchemaBuilder();
        $primary = collect($schema->getIndexes($table))->firstWhere('primary', true);

        if ($primary === null || count($primary['columns']) !== 1) {
            return null;
        }

        $type = collect($schema->getColumns($table))->firstWhere('name', $primary['columns'][0])['type_name'] ?? '';

        return str_contains(strtolower($type), 'int') ? $primary['columns'][0] : null;
    }

    /** @return list<string> columns that give a stable order */
    private function orderColumns(string $table): array
    {
        $schema = $this->db->getSchemaBuilder();

        return collect($schema->getIndexes($table))->firstWhere('primary', true)['columns'] ?? $schema->getColumnListing($table);
    }

    private function withoutPrefix(string $name): string
    {
        $prefix = $this->db->getTablePrefix();

        return $prefix !== '' && str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : $name;
    }

    private function quoteName(string $name): string
    {
        return $this->isSqlite() ? '"'.str_replace('"', '""', $name).'"' : '`'.str_replace('`', '``', $name).'`';
    }

    private function isSqlite(): bool
    {
        return $this->db->getDriverName() === 'sqlite';
    }

    /** @return array<string, mixed>|null */
    private function state(): ?array
    {
        $file = "{$this->directory}/export.json";
        $state = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($state) ? $state : null;
    }

    /** @param  array<string, mixed>  $state */
    private function save(array $state): void
    {
        $file = "{$this->directory}/export.json";

        if (@file_put_contents("{$file}.tmp", json_encode($state, JSON_THROW_ON_ERROR), LOCK_EX) === false || ! @rename("{$file}.tmp", $file)) {
            $this->fail();
        }
    }

    private function fail(): never
    {
        throw new RuntimeException(__('The database file could not be created.'));
    }
}
