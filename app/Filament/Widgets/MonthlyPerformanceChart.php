<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\InteractsWithDashboardPeriod;
use App\Services\StoreMetricsService;
use App\Support\DisplayCurrency;
use Filament\Widgets\ChartWidget;

class MonthlyPerformanceChart extends ChartWidget
{
    use InteractsWithDashboardPeriod;

    protected static ?int $sort = 2;

    protected ?string $heading = 'Hoa hồng · Chi phí Ads · Lợi nhuận theo kỳ';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $trend = app(StoreMetricsService::class)->performanceTrend(...$this->dashboardPeriod());
        $series = fn (string $key): array => array_map(
            fn (array $bucket): float => DisplayCurrency::fromUsd($bucket[$key]),
            array_values($trend),
        );

        return [
            'datasets' => [
                [
                    'label' => 'Hoa hồng',
                    'data' => $series('commissions'),
                    'borderColor' => '#0c2340',
                    'backgroundColor' => 'rgba(12,35,64,0.12)',
                    'tension' => 0.3,
                ],
                [
                    'label' => 'Chi phí Ads',
                    'data' => $series('ads'),
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245,158,11,0.15)',
                    'tension' => 0.3,
                ],
                [
                    'label' => 'Lợi nhuận',
                    'data' => $series('profit'),
                    'borderColor' => '#6366f1',
                    'backgroundColor' => 'rgba(99,102,241,0.15)',
                    'tension' => 0.3,
                ],
            ],
            'labels' => array_keys($trend),
        ];
    }
}
