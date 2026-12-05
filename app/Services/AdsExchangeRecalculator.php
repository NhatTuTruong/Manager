<?php

namespace App\Services;

use App\Models\AdCost;
use App\Models\GoogleAdsCampaign;

/**
 * Rewrites open-month USD amounts after an exchange rate changes.
 * Closed months stay at the rate used when they were locked.
 */
class AdsExchangeRecalculator
{
    public function __construct(private CurrencyConverter $converter) {}

    public function recalculateOpen(): void
    {
        app()->forgetInstance(CurrencyConverter::class);
        $this->converter = app(CurrencyConverter::class);

        AdCost::query()
            ->whereNotExists(function ($closed): void {
                $closed->selectRaw('1')
                    ->from('ad_cost_months')
                    ->whereColumn('ad_cost_months.user_id', 'ad_costs.user_id')
                    ->whereColumn('ad_cost_months.month', 'ad_costs.period_month')
                    ->whereNotNull('ad_cost_months.closed_at');
            })
            ->orderBy('id')
            ->chunkById(200, function ($costs): void {
                foreach ($costs as $cost) {
                    $this->refreshCost($cost);
                }
            });

        GoogleAdsCampaign::query()
            ->whereNotNull('budget_amount')
            ->whereNotNull('budget_currency')
            ->orderBy('id')
            ->chunkById(200, function ($campaigns): void {
                foreach ($campaigns as $campaign) {
                    $this->refreshBudget($campaign);
                }
            });
    }

    private function refreshCost(AdCost $cost): void
    {
        $currency = $cost->currency ?? 'USD';

        if (! $this->converter->hasRate($currency)) {
            return;
        }

        $costUsd = $this->converter->toUsdIfRated((float) $cost->cost, $currency);
        $valueUsd = $this->converter->toUsdIfRated((float) ($cost->conversion_value ?? 0), $currency);

        if ($cost->cost_usd !== null
            && (float) $cost->cost_usd === (float) $costUsd
            && (float) $cost->conversion_value_usd === (float) $valueUsd) {
            return;
        }

        $cost->save();
    }

    private function refreshBudget(GoogleAdsCampaign $campaign): void
    {
        $usd = $this->converter->toUsdIfRated((float) $campaign->budget_amount, (string) $campaign->budget_currency);

        if ($usd === null || ($campaign->budget_usd !== null && (float) $campaign->budget_usd === $usd)) {
            return;
        }

        $campaign->budget_usd = $usd;
        $campaign->save();
    }
}
