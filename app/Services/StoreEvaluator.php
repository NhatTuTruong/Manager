<?php

namespace App\Services;

use App\Enums\EvaluationStatus;
use App\Models\Store;

class StoreEvaluator
{
    public function __construct(private StoreMetricsService $metrics) {}

    public function evaluate(Store $store): EvaluationStatus
    {
        $data = $this->metrics->forStore($store);

        return EvaluationStatus::fromAmounts(
            (float) $data['commissions_usd'],
            (float) $data['ads_usd'],
        );
    }

    public function commissionAdsRatio(Store $store): ?float
    {
        $data = $this->metrics->forStore($store);
        $commissions = (float) $data['commissions_usd'];
        $ads = (float) $data['ads_usd'];

        if ($ads <= 0) {
            return $commissions > 0 ? INF : null;
        }

        return round($commissions / $ads, 4);
    }

    public function refresh(Store $store): EvaluationStatus
    {
        $status = $this->evaluate($store);
        $store->forceFill(['evaluation_status' => $status])->saveQuietly();

        return $status;
    }

    public function refreshAll(): int
    {
        $count = 0;

        Store::query()->each(function (Store $store) use (&$count): void {
            $this->refresh($store);
            $count++;
        });

        return $count;
    }
}
