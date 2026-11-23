<?php

namespace App\Filament\Widgets;

use App\Services\StoreMetricsService;
use Filament\Widgets\ChartWidget;

class LosingStoresChart extends ChartWidget
{
    protected static ?int $sort = 4;

    protected ?string $heading = 'Top Store đang lỗ';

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
            ->forAllStores()
            ->filter(fn (array $row) => $row['estimated_profit'] < 0)
            ->sortBy('estimated_profit')
            ->take(10)
            ->values();

        return [
            'datasets' => [
                [
                    'label' => 'Lỗ (USD)',
                    'data' => $rows->pluck('estimated_profit')->all(),
                    'backgroundColor' => '#ef4444',
                ],
            ],
            'labels' => $rows->map(fn (array $row) => $row['store']->name)->all(),
        ];
    }
}
