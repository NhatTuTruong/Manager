<?php

namespace App\Filament\Widgets;

use App\Services\StoreMetricsService;
use Filament\Widgets\Widget;

class AlertsWidget extends Widget
{
    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.alerts-widget';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $alerts = app(StoreMetricsService::class)->alerts();

        return [
            'alerts' => $alerts,
        ];
    }
}
