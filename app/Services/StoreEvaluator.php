<?php

namespace App\Services;

use App\Enums\EvaluationStatus;
use App\Models\AppSetting;
use App\Models\Store;
use App\Support\Tenancy;

class StoreEvaluator
{
    public function __construct(private StoreMetricsService $metrics) {}

    public function evaluate(Store $store): EvaluationStatus
    {
        $settings = Tenancy::runAs($store->user_id, fn (): AppSetting => AppSetting::current());
        $data = $this->metrics->forStore($store);
        $profit = $data['estimated_profit'];
        $roi = $data['estimated_roi'];
        $stop = (float) $settings->loss_stop_usd;
        $scale = (float) $settings->roi_scale_up_percent;

        if ($profit <= -$stop) {
            return EvaluationStatus::Stop;
        }

        if ($roi !== null && $roi >= $scale && $profit > 0) {
            return EvaluationStatus::ScaleUp;
        }

        if ($data['ads_usd'] <= 0 && $data['commissions_usd'] > 0) {
            return EvaluationStatus::ScaleUp;
        }

        if ($profit < 0) {
            return EvaluationStatus::Maintain;
        }

        return EvaluationStatus::Maintain;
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
