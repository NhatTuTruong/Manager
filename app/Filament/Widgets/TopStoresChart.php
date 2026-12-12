<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\InteractsWithDashboardPeriod;
use App\Services\StoreMetricsService;
use App\Support\DisplayCurrency;
use Filament\Widgets\ChartWidget;

class TopStoresChart extends ChartWidget
{
    use InteractsWithDashboardPeriod;

    protected static ?int $sort = 3;

    protected ?string $heading = 'Top Store có lợi nhuận cao nhất';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = [
        'md' => 1,
        'xl' => 2,
    ];

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $rows = app(StoreMetricsService::class)
            ->forAllStores(...$this->dashboardPeriod())
            ->filter(fn (array $row): bool => $row['recognized_profit'] > 0)
            ->sortByDesc('recognized_profit')
            ->take(10)
            ->values();

        return [
            'datasets' => [
                [
                    'label' => 'LN tạm tính ('.DisplayCurrency::current().')',
                    'data' => $rows->map(fn (array $row): float => DisplayCurrency::fromUsd($row['recognized_profit']))->all(),
                    'backgroundColor' => '#10b981',
                ],
            ],
            'labels' => $rows->map(fn (array $row) => $row['store']->name)->all(),
        ];
    }
}
