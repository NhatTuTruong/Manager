<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Services\StoreMetricsService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class Reports extends Page
{
    use \App\Filament\Concerns\ChecksSidebarPermission;

    protected static ?string $permissionKey = 'reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Insights;

    protected static ?string $navigationLabel = 'Báo cáo';

    protected static ?string $title = 'Báo cáo tổng hợp';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.reports';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $metrics = app(StoreMetricsService::class);

        return [
            'totals' => $metrics->dashboardTotals(),
            'monthly' => $metrics->monthlyTrend(8),
            'stores' => $metrics->forAllStores()->sortByDesc('estimated_profit')->values(),
        ];
    }
}
