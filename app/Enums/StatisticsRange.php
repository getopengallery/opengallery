<?php

namespace App\Enums;

use App\Support\Statistics\StatisticsPeriod;
use Carbon\CarbonImmutable;
use Filament\Support\Contracts\HasLabel;

/**
 * The ready-made periods the statistics page offers, ending today (besides
 * dates the person picks: App\Support\Statistics\StatisticsPeriod::custom()).
 * The dashboard shares their cache entries when it shows the same period.
 */
enum StatisticsRange: int implements HasLabel
{
    case Week = 7;
    case Month = 30;
    case Quarter = 90;
    case Year = 365;

    public function getLabel(): string
    {
        return match ($this) {
            self::Week => __('Last 7 days'),
            self::Month => __('Last 30 days'),
            self::Quarter => __('Last 90 days'),
            self::Year => __('Last 12 months'),
        };
    }

    /** The first day of the period (today counts as one of its days). */
    public function start(): CarbonImmutable
    {
        return match ($this) {
            self::Year => CarbonImmutable::today()->startOfMonth()->subMonths(11),
            default => CarbonImmutable::today()->subDays($this->value - 1),
        };
    }

    /** The period, ending today. */
    public function period(): StatisticsPeriod
    {
        return new StatisticsPeriod($this->start(), CarbonImmutable::today(), match ($this) {
            self::Week, self::Month => 'day',
            self::Quarter => 'week',
            self::Year => 'month',
        }, $this->getLabel());
    }
}
