<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AdCost;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GoogleAdsOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_only_sees_ads_from_their_accounts_even_when_stores_are_shared(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $first = User::factory()->create(['role' => UserRole::Manager]);
        $second = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($admin);
        $store = Store::query()->create(['name' => 'Shared store']);
        StoreAssignment::query()->create(['store_id' => $store->id, 'assignee_user_id' => $second->id, 'is_active' => true]);

        $this->actingAs($first);
        $firstAccount = GoogleAdsAccount::query()->create(['customer_id' => '111-222-3333', 'name' => 'First']);
        $firstCampaign = GoogleAdsCampaign::query()->create(['google_ads_account_id' => $firstAccount->id, 'store_id' => $store->id, 'name' => 'First campaign']);
        $firstCost = AdCost::query()->create(['google_ads_campaign_id' => $firstCampaign->id, 'store_id' => $store->id, 'period_date' => today(), 'cost' => 10, 'currency' => 'USD']);

        $this->actingAs($second);
        $secondAccount = GoogleAdsAccount::query()->create(['customer_id' => '444-555-6666', 'name' => 'Second']);
        $secondCampaign = GoogleAdsCampaign::query()->create(['google_ads_account_id' => $secondAccount->id, 'name' => 'Unmapped campaign']);

        $this->assertSame([$secondAccount->id], GoogleAdsAccount::query()->pluck('id')->all());
        $this->assertSame([$secondCampaign->id], GoogleAdsCampaign::query()->pluck('id')->all());
        $this->assertFalse(AdCost::query()->whereKey($firstCost->id)->exists());

        $this->actingAs($first);
        $this->assertTrue(AdCost::query()->whereKey($firstCost->id)->exists());
        $this->assertSame($first->id, $firstCampaign->user_id);
        $this->assertSame($first->id, $firstCost->user_id);

        $this->actingAs($admin);
        $this->assertSame(2, GoogleAdsAccount::query()->count());
        $this->assertSame(2, GoogleAdsCampaign::query()->count());
        $this->assertTrue(AdCost::query()->whereKey($firstCost->id)->exists());
    }

    public function test_employee_cannot_attach_campaign_to_another_employees_account(): void
    {
        $first = User::factory()->create(['role' => UserRole::Manager]);
        $second = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($first);
        $account = GoogleAdsAccount::query()->create(['customer_id' => '111-222-3333', 'name' => 'First']);

        $this->actingAs($second);
        $this->expectException(ValidationException::class);

        GoogleAdsCampaign::query()->create(['google_ads_account_id' => $account->id, 'name' => 'Forbidden']);
    }
}
