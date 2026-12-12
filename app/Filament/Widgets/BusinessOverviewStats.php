<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\InteractsWithDashboardPeriod;
use App\Services\StoreMetricsService;
use App\Support\Money;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BusinessOverviewStats extends StatsOverviewWidget
{
    use InteractsWithDashboardPeriod;

    protected static ?int $sort = 1;

    protected ?string $heading = 'Hiệu quả kinh doanh';

    protected int|array|null $columns = ['default' => 1, 'sm' => 2, 'xl' => 4];

    protected function getStats(): array
    {
        $totals = app(StoreMetricsService::class)->dashboardTotals(...$this->dashboardPeriod());
        $actualProfit = round($totals['paid'] - $totals['ads'], 2);

        return [
            Stat::make('Tổng hoa hồng', Money::usd($totals['commissions']))
                ->icon(Heroicon::OutlinedCurrencyDollar)
                ->description('Hoa hồng ghi nhận trong kỳ')
                ->extraAttributes($this->tone('blue')),
            Stat::make('Chi phí Ads', Money::usd($totals['ads']))
                ->icon(Heroicon::OutlinedMegaphone)
                ->description('Chi phí quảng cáo ghi nhận')
                ->extraAttributes($this->tone('amber')),
            Stat::make('Lợi nhuận tạm tính', Money::usd($totals['estimated_profit']))
                ->icon(Heroicon::OutlinedArrowTrendingUp)
                ->description('Hoa hồng đã duyệt và đã thanh toán trừ chi phí Ads')
                ->color($totals['estimated_profit'] >= 0 ? 'success' : 'danger')
                ->extraAttributes($this->tone($totals['estimated_profit'] >= 0 ? 'green' : 'red')),
            Stat::make('Lợi nhuận thực tế', Money::usd($actualProfit))
                ->icon(Heroicon::OutlinedChartBar)
                ->description('Tiền đã nhận trừ chi phí Ads')
                ->color($actualProfit >= 0 ? 'success' : 'danger')
                ->extraAttributes($this->tone($actualProfit >= 0 ? 'teal' : 'red')),
            Stat::make('Đã thanh toán', Money::usd($totals['paid']))
                ->icon(Heroicon::OutlinedBanknotes)
                ->description('Số tiền đã nhận trong kỳ')
                ->extraAttributes($this->tone('indigo')),
            Stat::make('Chưa thanh toán', Money::usd($totals['unpaid']))
                ->icon(Heroicon::OutlinedClock)
                ->description('Hoa hồng trừ số tiền đã nhận')
                ->color('warning')
                ->extraAttributes($this->tone('orange')),
            Stat::make('Tổng số Store', $totals['stores'])
                ->icon(Heroicon::OutlinedBuildingStorefront)
                ->description($totals['active_stores'].' Store đang hoạt động')
                ->extraAttributes($this->tone('sky')),
            Stat::make('Store có chi phí Ads', $totals['ads_stores'])
                ->icon(Heroicon::OutlinedReceiptPercent)
                ->description('Có phát sinh chi phí trong kỳ')
                ->extraAttributes($this->tone('violet')),
        ];
    }

    /**
     * @return array{class: string}
     */
    private function tone(string $tone): array
    {
        return ['class' => 'aff-stat aff-stat--'.$tone];
    }
}
