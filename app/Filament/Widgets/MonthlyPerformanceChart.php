<?php

namespace App\Filament\Widgets;

use App\Services\StoreMetricsService;
use Filament\Widgets\ChartWidget;

class MonthlyPerformanceChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Hoa hồng · Chi phí Ads · Lợi nhuận theo tháng';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $trend = app(StoreMetricsService::class)->monthlyTrend(8);

        return [
            'datasets' => [
                [
                    'label' => 'Hoa hồng',
                    'data' => array_column($trend, 'commissions'),
                    'borderColor' => '#0f766e',
                    'backgroundColor' => 'rgba(15,118,110,0.12)',
                    'tension' => 0.3,
                ],
                [
                    'label' => 'Chi phí Ads',
                    'data' => array_column($trend, 'ads'),
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245,158,11,0.15)',
                    'tension' => 0.3,
                ],
                [
                    'label' => 'Lợi nhuận',
                    'data' => array_column($trend, 'profit'),
                    'borderColor' => '#6366f1',
                    'backgroundColor' => 'rgba(99,102,241,0.15)',
                    'tension' => 0.3,
                ],
            ],
            'labels' => array_keys($trend),
        ];
    }
}
