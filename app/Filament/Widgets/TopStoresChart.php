<?php

namespace App\Filament\Widgets;

use App\Services\StoreMetricsService;
use Filament\Widgets\ChartWidget;

class TopStoresChart extends ChartWidget
{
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
            ->forAllStores()
            ->sortByDesc('estimated_profit')
            ->take(10)
            ->values();

        return [
            'datasets' => [
                [
                    'label' => 'LN tạm tính (USD)',
                    'data' => $rows->pluck('estimated_profit')->all(),
                    'backgroundColor' => '#10b981',
                ],
            ],
            'labels' => $rows->map(fn (array $row) => $row['store']->name)->all(),
        ];
    }
}
