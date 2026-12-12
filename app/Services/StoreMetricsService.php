<?php

namespace App\Services;

use App\Enums\CommissionStatus;
use App\Models\AdCost;
use App\Models\AppSetting;
use App\Models\Commission;
use App\Models\PaymentPeriod;
use App\Models\Store;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StoreMetricsService
{
    /** @var array<int, array{type: string, color: string, title: string, store: Store}>|null */
    private ?array $cachedAlerts = null;

    /**
     * @return array{
     *     commissions_usd: float,
     *     pending_usd: float,
     *     approved_usd: float,
     *     paid_commissions_usd: float,
     *     payments_usd: float,
     *     unpaid_usd: float,
     *     ads_usd: float,
     *     clicks: int,
     *     impressions: int,
     *     conversions: int,
     *     estimated_profit: float,
     *     recognized_profit: float,
     *     actual_profit: float,
     *     estimated_roi: float|null,
     *     recognized_roi: float|null,
     *     actual_roi: float|null,
     *     avg_cpc: float|null,
     *     commission_ads_ratio: float|null
     * }
     */
    public function forStore(Store $store, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $commissionQuery = $store->commissions();
        $paymentQuery = $store->paymentPeriods();
        $adQuery = $store->adCosts()->withoutDuplicateConnections();

        if ($from) {
            $commissionQuery->whereDate('occurred_on', '>=', $from);
            $paymentQuery->whereDate('period_month', '>=', $from->copy()->startOfMonth());
            $adQuery->whereDate('period_date', '>=', $from);
        }

        if ($to) {
            $commissionQuery->whereDate('occurred_on', '<=', $to);
            $paymentQuery->whereDate('period_month', '<=', $to);
            $adQuery->whereDate('period_date', '<=', $to);
        }

        $commissions = (clone $commissionQuery)
            ->where('status', '!=', CommissionStatus::Rejected)
            ->sum('amount_usd');

        $pending = (clone $commissionQuery)
            ->where('status', CommissionStatus::Pending)
            ->sum('amount_usd');

        $approved = (clone $commissionQuery)
            ->whereIn('status', [CommissionStatus::Approved, CommissionStatus::Processing])
            ->sum('amount_usd');

        $paidCommissions = (clone $commissionQuery)
            ->where('status', CommissionStatus::Paid)
            ->sum('amount_usd');

        $recognized = (clone $commissionQuery)
            ->whereIn('status', [CommissionStatus::Approved, CommissionStatus::Paid])
            ->sum('amount_usd');

        $payments = (clone $paymentQuery)->sum('payment_periods.amount_usd');
        $ads = (float) (clone $adQuery)->sum('cost_usd');
        $clicks = (int) (clone $adQuery)->sum('clicks');
        $impressions = (int) (clone $adQuery)->sum('impressions');
        $conversions = (int) (clone $adQuery)->sum('conversions');

        $estimatedProfit = (float) $commissions - $ads;
        $recognizedProfit = (float) $recognized - $ads;
        $actualProfit = (float) $payments - $ads;

        return [
            'commissions_usd' => (float) $commissions,
            'pending_usd' => (float) $pending,
            'approved_usd' => (float) $approved,
            'paid_commissions_usd' => (float) $paidCommissions,
            'payments_usd' => (float) $payments,
            'unpaid_usd' => round((float) $commissions - (float) $payments, 2),
            'ads_usd' => $ads,
            'clicks' => $clicks,
            'impressions' => $impressions,
            'conversions' => $conversions,
            'estimated_profit' => round($estimatedProfit, 2),
            'recognized_profit' => round($recognizedProfit, 2),
            'actual_profit' => round($actualProfit, 2),
            'estimated_roi' => $ads > 0 ? round(($estimatedProfit / $ads) * 100, 2) : null,
            'recognized_roi' => $ads > 0 ? round(($recognizedProfit / $ads) * 100, 2) : null,
            'actual_roi' => $ads > 0 ? round(($actualProfit / $ads) * 100, 2) : null,
            'avg_cpc' => $clicks > 0 && $ads > 0 ? round($ads / $clicks, 4) : null,
            'commission_ads_ratio' => $ads > 0 ? round((float) $commissions / $ads, 4) : ($commissions > 0 ? INF : null),
        ];
    }

    /**
     * @param  list<int>|null  $storeIds
     * @return Collection<int, array<string, mixed>>
     */
    public function forAllStores(?Carbon $from = null, ?Carbon $to = null, ?array $storeIds = null): Collection
    {
        $stores = Store::query()
            ->with('network')
            ->when($storeIds !== null, fn ($query) => $query->whereKey($storeIds))
            ->orderBy('name')
            ->get();

        if ($stores->isEmpty()) {
            return collect();
        }

        $ids = $stores->map(fn (Store $store): int => (int) $store->getKey())->all();
        $commissions = $this->commissionTotalsByStore($ids, $from, $to);
        $payments = $this->paymentTotalsByStore($ids, $from, $to);
        $ads = $this->adTotalsByStore($ids, $from, $to);

        return $stores->map(function (Store $store) use ($commissions, $payments, $ads): array {
            $id = (int) $store->getKey();

            return [
                'store' => $store,
                ...$this->metricsFromTotals(
                    $commissions[$id] ?? [],
                    (float) ($payments[$id] ?? 0),
                    $ads[$id] ?? [],
                ),
            ];
        });
    }

    /**
     * Monthly profit is approved plus paid commissions, minus ads.
     * The commissions total still includes every status except rejected.
     *
     * @param  list<int>|null  $storeIds
     * @return array<string, array{commissions: float, ads: float, payments: float, profit: float}>
     */
    public function monthlyTrend(int $months = 8, ?array $storeIds = null): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $keys = collect(range(0, $months - 1))
            ->mapWithKeys(function (int $i) use ($start) {
                $month = $start->copy()->addMonths($i)->format('Y-m');

                return [$month => [
                    'commissions' => 0.0,
                    'ads' => 0.0,
                    'payments' => 0.0,
                    'profit' => 0.0,
                ]];
            })
            ->all();

        $commissions = Commission::query()
            ->select('period_month', DB::raw('SUM(amount_usd) as total'))
            ->where('status', '!=', CommissionStatus::Rejected)
            ->where('occurred_on', '>=', $start)
            ->when($storeIds !== null, fn ($query) => $query->whereIn('store_id', $storeIds))
            ->groupBy('period_month')
            ->pluck('total', 'period_month');

        $recognized = Commission::query()
            ->select('period_month', DB::raw('SUM(amount_usd) as total'))
            ->whereIn('status', [CommissionStatus::Approved, CommissionStatus::Paid])
            ->where('occurred_on', '>=', $start)
            ->when($storeIds !== null, fn ($query) => $query->whereIn('store_id', $storeIds))
            ->groupBy('period_month')
            ->pluck('total', 'period_month');

        $ads = AdCost::query()->withoutDuplicateConnections()
            ->select('period_month', DB::raw('SUM(cost_usd) as total'))
            ->where('period_date', '>=', $start)
            ->when($storeIds !== null, fn ($query) => $query->whereIn('store_id', $storeIds))
            ->groupBy('period_month')
            ->pluck('total', 'period_month');

        $payments = $this->constrainPaymentsToStores(
            PaymentPeriod::query()->whereDate('period_month', '>=', $start),
            $storeIds,
        )
            ->get(['period_month', 'amount_usd'])
            ->groupBy(fn (PaymentPeriod $period) => $period->period_month->format('Y-m'))
            ->map(fn ($rows) => (float) $rows->sum('amount_usd'));

        foreach ($keys as $month => $row) {
            $keys[$month]['commissions'] = (float) ($commissions[$month] ?? 0);
            $keys[$month]['ads'] = (float) ($ads[$month] ?? 0);
            $keys[$month]['payments'] = (float) ($payments[$month] ?? 0);
            $keys[$month]['profit'] = round((float) ($recognized[$month] ?? 0) - $keys[$month]['ads'], 2);
        }

        return $keys;
    }

    /** @return array<string, array{commissions: float, ads: float, profit: float}> */
    public function performanceTrend(?Carbon $from, ?Carbon $until): array
    {
        $commissionsQuery = Commission::query()->where('status', '!=', CommissionStatus::Rejected);
        $recognizedQuery = Commission::query()->whereIn('status', [CommissionStatus::Approved, CommissionStatus::Paid]);
        $adsQuery = AdCost::query()->withoutDuplicateConnections();
        $allTime = $from === null || $until === null;

        if (! $allTime) {
            $commissionsQuery->whereDate('occurred_on', '>=', $from)->whereDate('occurred_on', '<=', $until);
            $recognizedQuery->whereDate('occurred_on', '>=', $from)->whereDate('occurred_on', '<=', $until);
            $adsQuery->whereDate('period_date', '>=', $from)->whereDate('period_date', '<=', $until);
        }

        $commissions = $commissionsQuery
            ->selectRaw('occurred_on, SUM(amount_usd) as total')
            ->groupBy('occurred_on')
            ->pluck('total', 'occurred_on');

        $recognized = $recognizedQuery
            ->selectRaw('occurred_on, SUM(amount_usd) as total')
            ->groupBy('occurred_on')
            ->pluck('total', 'occurred_on');

        $ads = $adsQuery
            ->selectRaw('period_date, SUM(cost_usd) as total')
            ->groupBy('period_date')
            ->pluck('total', 'period_date');

        if ($allTime) {
            $dates = $commissions->keys()->concat($ads->keys());

            if ($dates->isEmpty()) {
                return [];
            }

            $from = Carbon::parse($dates->min());
            $until = Carbon::parse($dates->max());
        }

        $byDay = ! $allTime && $from->diffInDays($until) < 62;
        $keyFormat = $byDay ? 'Y-m-d' : 'Y-m';
        $trend = [];

        for ($date = $byDay ? $from->copy() : $from->copy()->startOfMonth(); $date <= $until; $byDay ? $date->addDay() : $date->addMonth()) {
            $trend[$date->format($keyFormat)] = ['commissions' => 0.0, 'ads' => 0.0, 'profit' => 0.0];
        }

        $keyLength = $byDay ? 10 : 7;

        $recognizedByBucket = [];

        foreach ($commissions as $date => $total) {
            $trend[substr((string) $date, 0, $keyLength)]['commissions'] += (float) $total;
        }

        foreach ($recognized as $date => $total) {
            $key = substr((string) $date, 0, $keyLength);
            $recognizedByBucket[$key] = ($recognizedByBucket[$key] ?? 0) + (float) $total;
        }

        foreach ($ads as $date => $total) {
            $trend[substr((string) $date, 0, $keyLength)]['ads'] += (float) $total;
        }

        foreach ($trend as $key => &$bucket) {
            $bucket['profit'] = round(($recognizedByBucket[$key] ?? 0) - $bucket['ads'], 2);
        }

        return $trend;
    }

    /**
     * @param  list<int>|null  $storeIds
     * @return array{
     *     stores: int,
     *     active_stores: int,
     *     ads_stores: int,
     *     commissions: float,
     *     paid: float,
     *     unpaid: float,
     *     ads: float,
     *     estimated_profit: float
     * }
     */
    public function dashboardTotals(?Carbon $from = null, ?Carbon $until = null, ?array $storeIds = null): array
    {
        $commissionsQuery = Commission::query()->where('status', '!=', CommissionStatus::Rejected);
        $paymentsQuery = $this->constrainPaymentsToStores(PaymentPeriod::query(), $storeIds);
        $adsQuery = AdCost::query()->withoutDuplicateConnections();

        if ($storeIds !== null) {
            $commissionsQuery->whereIn('store_id', $storeIds);
            $adsQuery->whereIn('store_id', $storeIds);
        }

        if ($from && $until) {
            $commissionsQuery->whereDate('occurred_on', '>=', $from)->whereDate('occurred_on', '<=', $until);
            $paymentsQuery->overlappingRange($from, $until);
            $adsQuery->whereDate('period_date', '>=', $from)->whereDate('period_date', '<=', $until);
        }

        $recognized = (float) (clone $commissionsQuery)
            ->whereIn('status', [CommissionStatus::Approved, CommissionStatus::Paid])
            ->sum('amount_usd');
        $commissions = (float) $commissionsQuery->sum('amount_usd');
        $paid = (float) $paymentsQuery->sum('amount_usd');
        $ads = (float) $adsQuery->sum('cost_usd');
        $adsStores = $adsQuery->where('cost_usd', '>', 0)->distinct()->count('store_id');

        $stores = Store::query()->when($storeIds !== null, fn ($query) => $query->whereKey($storeIds));

        return [
            'stores' => (clone $stores)->count(),
            'active_stores' => (clone $stores)->where('status', 'active')->count(),
            'ads_stores' => $adsStores,
            'commissions' => $commissions,
            'paid' => $paid,
            'unpaid' => round($commissions - $paid, 2),
            'ads' => $ads,
            'estimated_profit' => round($recognized - $ads, 2),
        ];
    }

    /**
     * @return array<int, array{type: string, color: string, title: string, store: Store}>
     */
    public function alerts(): array
    {
        return $this->cachedAlerts ??= $this->buildAlerts();
    }

    /**
     * @return array<int, array{type: string, color: string, title: string, store: Store}>
     */
    private function buildAlerts(): array
    {
        $settings = AppSetting::current();
        $items = [];

        Store::query()
            ->whereNotNull('next_payment_date')
            ->whereBetween('next_payment_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->get()
            ->each(function (Store $store) use (&$items): void {
                $items[] = [
                    'type' => 'upcoming_payment',
                    'color' => 'warning',
                    'title' => 'Sắp đến ngày thanh toán '.$store->next_payment_date->format('d/m/Y'),
                    'store' => $store,
                ];
            });

        Store::query()
            ->whereNotNull('next_payment_date')
            ->whereDate('next_payment_date', '<', now())
            ->get()
            ->each(function (Store $store) use (&$items): void {
                $items[] = [
                    'type' => 'overdue_payment',
                    'color' => 'danger',
                    'title' => 'Quá hạn thanh toán từ '.$store->next_payment_date->format('d/m/Y'),
                    'store' => $store,
                ];
            });

        $vndSpendByStore = AdCost::query()->withoutDuplicateConnections()
            ->where('currency', 'VND')
            ->selectRaw('store_id, SUM(cost) as total')
            ->groupBy('store_id')
            ->pluck('total', 'store_id');

        $this->forAllStores()->each(function (array $row) use (&$items, $settings, $vndSpendByStore): void {
            /** @var Store $store */
            $store = $row['store'];

            $vndThreshold = (float) ($settings->ads_spend_warning_vnd ?? 250000);
            $usdThreshold = (float) ($settings->ads_spend_warning_usd ?? 10);
            $adsSpendVnd = round((float) $vndSpendByStore->get($store->getKey(), 0), 2);
            $exceedsVndThreshold = $adsSpendVnd > $vndThreshold;

            if ($exceedsVndThreshold || round($row['ads_usd'], 2) > $usdThreshold) {
                $spendOverThreshold = $exceedsVndThreshold
                    ? number_format($adsSpendVnd, 0, ',', '.').' ₫ vượt ngưỡng '.number_format($vndThreshold, 0, ',', '.').' ₫'
                    : Money::usd($row['ads_usd']).' vượt ngưỡng '.Money::usd($usdThreshold);
                $campaignAdvice = $row['estimated_profit'] > 0
                    ? 'Cân nhắc chạy tiếp nếu lợi nhuận đạt mục tiêu.'
                    : 'Kiểm tra và cân nhắc tạm dừng campaign.';

                $items[] = [
                    'type' => 'ads_spend_threshold',
                    'color' => 'warning',
                    'title' => 'Chi phí Ads tích lũy '.$spendOverThreshold.'. Lợi nhuận tạm tính: '
                        .Money::usd($row['estimated_profit']).'. '.$campaignAdvice,
                    'store' => $store,
                ];
            }

            if ($row['estimated_profit'] <= -(float) $settings->loss_warning_usd) {
                $items[] = [
                    'type' => 'losing',
                    'color' => 'danger',
                    'title' => 'Đang lỗ '.Money::usd($row['estimated_profit']),
                    'store' => $store,
                ];
            }

            $days = $store->daysWithoutOrder() ?? 0;
            if ($store->last_order_at === null && $days >= (int) $settings->no_order_warning_days) {
                $items[] = [
                    'type' => 'no_orders',
                    'color' => 'warning',
                    'title' => 'Chưa có đơn trong '.$days.' ngày',
                    'store' => $store,
                ];
            }

            $overdueDays = (int) ($settings->pending_commission_overdue_days ?? 14);

            if ($row['pending_usd'] > 0 && $store->next_payment_date && $store->next_payment_date->lt(now()->subDays($overdueDays))) {
                $items[] = [
                    'type' => 'pending_long',
                    'color' => 'info',
                    'title' => 'Hoa hồng chờ duyệt '.Money::usd($row['pending_usd']),
                    'store' => $store,
                ];
            }
        });

        return $items;
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<int, array{commissions_usd: float, pending_usd: float, approved_usd: float, paid_commissions_usd: float, recognized_usd: float}>
     */
    private function commissionTotalsByStore(array $storeIds, ?Carbon $from, ?Carbon $to): array
    {
        $rejected = CommissionStatus::Rejected->value;
        $pending = CommissionStatus::Pending->value;
        $approved = CommissionStatus::Approved->value;
        $processing = CommissionStatus::Processing->value;
        $paid = CommissionStatus::Paid->value;

        return Commission::query()
            ->whereIn('store_id', $storeIds)
            ->when($from, fn (Builder $query) => $query->whereDate('occurred_on', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('occurred_on', '<=', $to))
            ->groupBy('store_id')
            ->select('store_id')
            ->selectRaw('SUM(CASE WHEN status != ? THEN amount_usd ELSE 0 END) as commissions_usd', [$rejected])
            ->selectRaw('SUM(CASE WHEN status = ? THEN amount_usd ELSE 0 END) as pending_usd', [$pending])
            ->selectRaw('SUM(CASE WHEN status IN (?, ?) THEN amount_usd ELSE 0 END) as approved_usd', [$approved, $processing])
            ->selectRaw('SUM(CASE WHEN status = ? THEN amount_usd ELSE 0 END) as paid_commissions_usd', [$paid])
            ->selectRaw('SUM(CASE WHEN status IN (?, ?) THEN amount_usd ELSE 0 END) as recognized_usd', [$approved, $paid])
            ->get()
            ->mapWithKeys(fn (Commission $row): array => [(int) $row->store_id => [
                'commissions_usd' => (float) $row->commissions_usd,
                'pending_usd' => (float) $row->pending_usd,
                'approved_usd' => (float) $row->approved_usd,
                'paid_commissions_usd' => (float) $row->paid_commissions_usd,
                'recognized_usd' => (float) $row->recognized_usd,
            ]])
            ->all();
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<int, float>
     */
    private function paymentTotalsByStore(array $storeIds, ?Carbon $from, ?Carbon $to): array
    {
        return PaymentPeriod::query()
            ->join('payments', 'payments.id', '=', 'payment_periods.payment_id')
            ->whereIn('payments.store_id', $storeIds)
            ->whereNull('payments.deleted_at')
            ->whereNull('payment_periods.deleted_at')
            ->when($from, fn (Builder $query) => $query->whereDate('payment_periods.period_month', '>=', $from->copy()->startOfMonth()))
            ->when($to, fn (Builder $query) => $query->whereDate('payment_periods.period_month', '<=', $to))
            ->groupBy('payments.store_id')
            ->selectRaw('payments.store_id as store_id, SUM(payment_periods.amount_usd) as payments_usd')
            ->get()
            ->mapWithKeys(fn (PaymentPeriod $row): array => [(int) $row->store_id => (float) $row->payments_usd])
            ->all();
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<int, array{ads_usd: float, clicks: int, impressions: int, conversions: int}>
     */
    private function adTotalsByStore(array $storeIds, ?Carbon $from, ?Carbon $to): array
    {
        return AdCost::query()
            ->withoutDuplicateConnections()
            ->whereIn('ad_costs.store_id', $storeIds)
            ->when($from, fn (Builder $query) => $query->whereDate('ad_costs.period_date', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('ad_costs.period_date', '<=', $to))
            ->groupBy('ad_costs.store_id')
            ->selectRaw('ad_costs.store_id as store_id, SUM(ad_costs.cost_usd) as ads_usd, SUM(ad_costs.clicks) as clicks, SUM(ad_costs.impressions) as impressions, SUM(ad_costs.conversions) as conversions')
            ->get()
            ->mapWithKeys(fn (AdCost $row): array => [(int) $row->store_id => [
                'ads_usd' => (float) $row->ads_usd,
                'clicks' => (int) $row->clicks,
                'impressions' => (int) $row->impressions,
                'conversions' => (int) $row->conversions,
            ]])
            ->all();
    }

    /**
     * @param  array{commissions_usd?: float, pending_usd?: float, approved_usd?: float, paid_commissions_usd?: float, recognized_usd?: float}  $commissions
     * @param  array{ads_usd?: float, clicks?: int, impressions?: int, conversions?: int}  $ads
     * @return array{
     *     commissions_usd: float,
     *     pending_usd: float,
     *     approved_usd: float,
     *     paid_commissions_usd: float,
     *     payments_usd: float,
     *     unpaid_usd: float,
     *     ads_usd: float,
     *     clicks: int,
     *     impressions: int,
     *     conversions: int,
     *     estimated_profit: float,
     *     recognized_profit: float,
     *     actual_profit: float,
     *     estimated_roi: float|null,
     *     recognized_roi: float|null,
     *     actual_roi: float|null,
     *     avg_cpc: float|null,
     *     commission_ads_ratio: float|null
     * }
     */
    private function metricsFromTotals(array $commissions, float $payments, array $ads): array
    {
        $commissionTotal = (float) ($commissions['commissions_usd'] ?? 0);
        $recognized = (float) ($commissions['recognized_usd'] ?? 0);
        $adSpend = (float) ($ads['ads_usd'] ?? 0);
        $clicks = (int) ($ads['clicks'] ?? 0);
        $estimatedProfit = $commissionTotal - $adSpend;
        $recognizedProfit = $recognized - $adSpend;
        $actualProfit = $payments - $adSpend;

        return [
            'commissions_usd' => $commissionTotal,
            'pending_usd' => (float) ($commissions['pending_usd'] ?? 0),
            'approved_usd' => (float) ($commissions['approved_usd'] ?? 0),
            'paid_commissions_usd' => (float) ($commissions['paid_commissions_usd'] ?? 0),
            'payments_usd' => $payments,
            'unpaid_usd' => round($commissionTotal - $payments, 2),
            'ads_usd' => $adSpend,
            'clicks' => $clicks,
            'impressions' => (int) ($ads['impressions'] ?? 0),
            'conversions' => (int) ($ads['conversions'] ?? 0),
            'estimated_profit' => round($estimatedProfit, 2),
            'recognized_profit' => round($recognizedProfit, 2),
            'actual_profit' => round($actualProfit, 2),
            'estimated_roi' => $adSpend > 0 ? round(($estimatedProfit / $adSpend) * 100, 2) : null,
            'recognized_roi' => $adSpend > 0 ? round(($recognizedProfit / $adSpend) * 100, 2) : null,
            'actual_roi' => $adSpend > 0 ? round(($actualProfit / $adSpend) * 100, 2) : null,
            'avg_cpc' => $clicks > 0 && $adSpend > 0 ? round($adSpend / $clicks, 4) : null,
            'commission_ads_ratio' => $adSpend > 0 ? round($commissionTotal / $adSpend, 4) : ($commissionTotal > 0 ? INF : null),
        ];
    }

    /**
     * Payment periods have no store of their own. Always go through the payment
     * so an employee only counts money on stores assigned to them.
     *
     * @param  Builder<PaymentPeriod>  $query
     * @param  list<int>|null  $storeIds
     * @return Builder<PaymentPeriod>
     */
    private function constrainPaymentsToStores(Builder $query, ?array $storeIds): Builder
    {
        return $query->whereHas('payment', function (Builder $payment) use ($storeIds): void {
            if ($storeIds === null) {
                return;
            }

            $payment->whereIn(
                $payment->qualifyColumn('store_id'),
                $storeIds === [] ? [-1] : $storeIds,
            );
        });
    }
}
