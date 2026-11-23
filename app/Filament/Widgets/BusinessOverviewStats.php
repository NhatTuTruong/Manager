<?php

namespace App\Filament\Widgets;

use App\Services\StoreMetricsService;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BusinessOverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Tổng quan kinh doanh';

    protected function getStats(): array
    {
        $totals = app(StoreMetricsService::class)->dashboardTotals();

        return [
            Stat::make('Tổng số Store', $totals['stores'])
                ->description($totals['active_stores'].' đang hoạt động')
                ->color('primary'),
            Stat::make('Store chạy Ads', $totals['ads_stores'])
                ->description('Đang có chi phí Google Ads'),
            Stat::make('Tổng hoa hồng', Money::usd($totals['commissions']))
                ->description('Toàn bộ kỳ hiện có'),
            Stat::make('Đã thanh toán', Money::usd($totals['paid']))
                ->description('Brand đã chuyển')
                ->color('success'),
            Stat::make('Chưa thanh toán', Money::usd($totals['unpaid']))
                ->description('Cần theo dõi thu')
                ->color('warning'),
            Stat::make('Chi phí Ads', Money::usd($totals['ads']))
                ->description('Google Ads đã ghi nhận'),
            Stat::make('Lợi nhuận tạm tính', Money::usd($totals['estimated_profit']))
                ->description('Hoa hồng trừ Ads')
                ->color($totals['estimated_profit'] >= 0 ? 'success' : 'danger'),
        ];
    }
}
