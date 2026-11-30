<?php

namespace Tests\Feature;

use App\Enums\AdCostSource;
use App\Enums\CommissionStatus;
use App\Enums\EvaluationStatus;
use App\Models\AdCost;
use App\Models\Commission;
use App\Models\Store;
use App\Services\StoreEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreEvaluationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_ads_without_commission_is_losing_not_stable(): void
    {
        $this->assertSame(EvaluationStatus::D, EvaluationStatus::fromAmounts(0, 47_320));
        $this->assertSame(EvaluationStatus::D, EvaluationStatus::fromAmounts(0, 191.1));
        $this->assertSame(EvaluationStatus::N, EvaluationStatus::fromAmounts(0, 0));
        $this->assertSame(EvaluationStatus::B, EvaluationStatus::fromAmounts(75, 50));
    }

    public function test_evaluation_grades_follow_commission_ads_ratio(): void
    {
        $store = Store::query()->firstOrFail();
        $evaluator = app(StoreEvaluator::class);

        $cases = [
            [0, 0, EvaluationStatus::N],
            [90, 0, EvaluationStatus::S],
            [90, 30, EvaluationStatus::S],
            [89, 30, EvaluationStatus::A],
            [80, 40, EvaluationStatus::A],
            [75, 50, EvaluationStatus::B],
            [74, 50, EvaluationStatus::C],
            [50, 50, EvaluationStatus::C],
            [49, 50, EvaluationStatus::D],
            [0, 40, EvaluationStatus::D],
        ];

        foreach ($cases as [$commissions, $ads, $expected]) {
            $store->commissions()->delete();
            $store->adCosts()->delete();

            if ($commissions > 0) {
                Commission::query()->create([
                    'store_id' => $store->id,
                    'occurred_on' => now(),
                    'amount' => $commissions,
                    'currency' => 'USD',
                    'status' => CommissionStatus::Approved,
                    'order_reference' => 'EVAL-'.$commissions.'-'.$ads,
                ]);
            }

            if ($ads > 0) {
                AdCost::query()->create([
                    'store_id' => $store->id,
                    'period_date' => now(),
                    'source' => AdCostSource::Manual,
                    'cost' => $ads,
                    'currency' => 'USD',
                ]);
            }

            $this->assertSame(
                $expected,
                $evaluator->refresh($store->fresh()),
                "Expected {$expected->getLabel()} for hoa hồng {$commissions} / ads {$ads}.",
            );
        }
    }
}
