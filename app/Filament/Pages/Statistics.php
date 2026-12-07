<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Enums\StatisticsRange;
use App\Filament\Navigation\NavigationGroup;
use App\Filament\Resources\Albums\AlbumResource;
use App\Filament\Resources\Users\UserResource;
use App\Support\SiteSettings;
use App\Support\Statistics\ExposureStats;
use App\Support\Statistics\LibraryStats;
use App\Support\Statistics\MemberActivityStats;
use App\Support\Statistics\StatisticsPeriod;
use App\Support\Statistics\VisitStats;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Site-wide figures for administrators ("View statistics"): visits and
 * downloads over a ready-made or freely chosen period, the activity calendar, album and photo
 * rankings, disk space, growth, member activity and what anonymous visitors
 * can see. The dashboard shows short summaries of some of them and links here.
 * Queries live in App\Support\Statistics and are cached briefly.
 */
class Statistics extends Page
{
    protected string $view = 'filament.pages.statistics';

    protected static ?string $slug = 'statistics';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 60;

    /** Days of the period shown (a StatisticsRange value), unless dates are chosen. */
    #[Url]
    public int $range = StatisticsRange::Month->value;

    /** First and last day (Y-m-d) of a chosen period; it is used while both make a valid one. */
    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $until = null;

    /** Whose activity the calendar shows (VisitStats::MEMBERS or GUESTS). */
    public string $calendar = VisitStats::MEMBERS;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::ViewStatistics->value) ?? false;
    }

    public function getTitle(): string
    {
        return __('Statistics');
    }

    public static function getNavigationLabel(): string
    {
        return __('Statistics');
    }

    public function setRange(int $days): void
    {
        $this->range = (StatisticsRange::tryFrom($days) ?? StatisticsRange::Month)->value;
        $this->from = $this->until = null;
    }

    public function setCalendar(string $mode): void
    {
        $this->calendar = $mode === VisitStats::GUESTS ? VisitStats::GUESTS : VisitStats::MEMBERS;
    }

    /** The chosen ready-made period, or null while chosen dates apply. */
    public function preset(): ?StatisticsRange
    {
        return $this->customPeriod() ? null : (StatisticsRange::tryFrom($this->range) ?? StatisticsRange::Month);
    }

    public function period(): StatisticsPeriod
    {
        return $this->customPeriod() ?? $this->preset()->period();
    }

    private function customPeriod(): ?StatisticsPeriod
    {
        return StatisticsPeriod::custom($this->from, $this->until);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $period = $this->period();
        $viewer = auth()->user();
        $series = VisitStats::series($period);

        return [
            'period' => $period,
            'ranges' => StatisticsRange::cases(),
            'preset' => $this->preset(),
            // Both dates entered, but they do not make a period.
            'invalidDates' => filled($this->from) && filled($this->until) && $this->customPeriod() === null,
            'today' => now()->toDateString(),
            'level' => SiteSettings::activityLevel(),
            'retentionDays' => SiteSettings::activityRetentionDays(),
            'visits' => VisitStats::totals($period),
            'series' => $series,
            'activityCalendar' => VisitStats::calendar($this->calendar),
            'topAlbums' => VisitStats::topAlbums($period, $viewer),
            'unopened' => VisitStats::unopenedAlbums($period),
            'topDownloads' => VisitStats::topDownloads($period),
            'storage' => LibraryStats::storage(),
            'storageByAlbum' => LibraryStats::storageByAlbum(),
            'storageByUploader' => LibraryStats::storageByUploader(),
            'growth' => LibraryStats::growth($period),
            'members' => MemberActivityStats::overview(),
            'leastActive' => MemberActivityStats::leastActive(),
            'inactiveDays' => MemberActivityStats::INACTIVE_DAYS,
            'exposure' => ExposureStats::overview(),
            'userUrl' => UserResource::editUrlFor(...),
            'albumUrl' => AlbumResource::openUrlFor(...),
        ];
    }
}
