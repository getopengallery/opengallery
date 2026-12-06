<?php

namespace App\Support\Statistics;

use App\Support\DateFormat;
use Carbon\CarbonImmutable;

/**
 * The days the statistics cover, both ends included: one of the fixed ranges
 * (App\Enums\StatisticsRange::period(), ending today) or dates the person
 * chose (custom()). Charts split it into days, weeks or months.
 */
final readonly class StatisticsPeriod
{
    /** The longest custom period, so a typo cannot ask for centuries of buckets. */
    public const MAX_DAYS = 3660;

    /** @param  'day'|'week'|'month'  $bucket */
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        private string $bucket,
        private ?string $label = null,
    ) {}

    /**
     * A period between two dates (Y-m-d), or null when they are not valid:
     * unreadable, in the wrong order, in the future or too far apart.
     */
    public static function custom(?string $from, ?string $until): ?self
    {
        $start = self::date($from);
        $end = self::date($until);

        if ($start === null || $end === null || $start->gt($end) || $end->gt(CarbonImmutable::today()) || $start->diffInDays($end) >= self::MAX_DAYS) {
            return null;
        }

        $days = (int) $start->diffInDays($end) + 1;

        return new self($start, $end, match (true) {
            $days <= 31 => 'day',
            $days <= 120 => 'week',
            default => 'month',
        });
    }

    private static function date(?string $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->toDateString() === $value ? $date : null;
    }

    public function getLabel(): string
    {
        return $this->label ?? __(':from – :until', ['from' => DateFormat::date($this->start), 'until' => DateFormat::date($this->end)]);
    }

    /** Number of days, both ends included. */
    public function days(): int
    {
        return (int) $this->start->diffInDays($this->end) + 1;
    }

    /** Whether the period runs up to today, so its last bucket is still filling. */
    public function endsToday(): bool
    {
        return $this->end->isSameDay(CarbonImmutable::today());
    }

    /** The first moment after the period, for "created_at < ..." */
    public function after(): CarbonImmutable
    {
        return $this->end->addDay()->startOfDay();
    }

    /** Identifies the period in cache keys. */
    public function key(): string
    {
        return $this->start->toDateString().'.'.$this->end->toDateString();
    }

    /** How the period is split for charts: 'day', 'week' (starting Monday) or 'month'. */
    public function bucket(): string
    {
        return $this->bucket;
    }

    /**
     * The chart buckets of the period, oldest first.
     *
     * @return list<CarbonImmutable> the first day of each bucket
     */
    public function buckets(): array
    {
        $buckets = [];
        for ($date = $this->bucketOf($this->start); $date->lte($this->end); $date = $this->next($date)) {
            $buckets[] = $date;
        }

        return $buckets;
    }

    /** The first day of the bucket that $day falls in. */
    public function bucketOf(CarbonImmutable $day): CarbonImmutable
    {
        return match ($this->bucket) {
            'week' => $day->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $day->startOfMonth(),
            default => $day->startOfDay(),
        };
    }

    private function next(CarbonImmutable $date): CarbonImmutable
    {
        return match ($this->bucket) {
            'week' => $date->addWeek(),
            'month' => $date->addMonth(),
            default => $date->addDay(),
        };
    }
}
