<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Enums\ContactType;
use App\Enums\UserRole;
use App\Enums\WorkShift;
use App\Filament\Resources\StoreResource\Pages\ListStores;
use App\Models\AdCost;
use App\Models\Commission;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Payment;
use App\Models\PaymentPeriod;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\StoreContact;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\GoogleAdsCampaignWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_rows_stay_visible_and_are_not_marked_deleted(): void
    {
        $this->seed();

        $this->assertGreaterThan(0, Store::query()->count());
        $this->assertSame(
            DB::table('stores')->whereNull('deleted_at')->count(),
            Store::query()->count(),
        );
        $this->assertSame(0, DB::table('stores')->whereNotNull('deleted_at')->count());
        $this->assertSame(0, DB::table('commissions')->whereNotNull('deleted_at')->count());
        $this->assertSame(0, DB::table('ad_costs')->whereNotNull('deleted_at')->count());
    }

    public function test_deleting_a_store_hides_it_and_its_cascaded_rows_without_removing_them(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $employee = User::factory()->create(['role' => UserRole::Manager]);
        $this->actingAs($admin);

        $store = Store::query()->create(['name' => 'Soft Store']);
        $contact = StoreContact::query()->create([
            'store_id' => $store->id,
            'type' => ContactType::PaymentSupport,
            'name' => 'Soft Store Support',
            'email' => 'pay@soft.test',
        ]);
        $commission = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 12,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
            'order_reference' => 'SOFT-1',
        ]);
        $payment = Payment::query()->create([
            'store_id' => $store->id,
            'paid_on' => now()->toDateString(),
            'amount' => 10,
            'currency' => 'USD',
        ]);
        $periodId = $payment->periods()->value('id');
        $account = GoogleAdsAccount::query()->create([
            'name' => 'Soft Ads',
            'customer_id' => '111-222-3333',
            'is_active' => true,
        ]);
        $campaign = GoogleAdsCampaign::query()->create([
            'google_ads_account_id' => $account->id,
            'store_id' => $store->id,
            'external_campaign_id' => 'soft-1',
            'name' => 'Soft Store US',
        ]);
        $cost = AdCost::query()->create([
            'store_id' => $store->id,
            'google_ads_campaign_id' => $campaign->id,
            'period_date' => now()->toDateString(),
            'cost' => 8,
            'currency' => 'USD',
        ]);
        $assignment = StoreAssignment::query()->create([
            'assignee_user_id' => $employee->id,
            'store_id' => $store->id,
            'is_active' => true,
        ]);

        $store->delete();

        $this->assertSoftDeleted($store);
        $this->assertNull(Store::query()->find($store->id));
        $this->assertSoftDeleted($contact);
        $this->assertSoftDeleted($commission);
        $this->assertSoftDeleted($payment);
        $this->assertSoftDeleted('payment_periods', ['id' => $periodId]);
        $this->assertSame(0, PaymentPeriod::query()->where('payment_id', $payment->id)->count());
        $this->assertSoftDeleted($cost);
        $this->assertSoftDeleted($assignment);
        $this->assertNull(Commission::query()->find($commission->id));
        $this->assertNotNull(DB::table('commissions')->where('id', $commission->id)->first());
        $this->assertNull($campaign->fresh()->store_id);
        $this->assertNotNull(GoogleAdsCampaign::query()->find($campaign->id));

        $replacement = Store::query()->create(['name' => 'Soft Store']);

        $this->assertNotSame($store->id, $replacement->id);
        $this->assertSame(1, Store::query()->whereRaw('lower(name) = ?', ['soft store'])->count());
    }

    public function test_deleting_a_user_hides_hr_rows_and_keeps_business_rows(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $manager = User::factory()->create(['role' => UserRole::Manager, 'email' => 'gone@example.com']);
        $this->actingAs($admin);

        $store = Store::query()->create(['name' => 'Kept After User Delete']);
        $schedule = WorkSchedule::query()->create([
            'assignee_user_id' => $manager->id,
            'work_date' => '2026-12-06',
            'shift' => WorkShift::FullDay,
        ]);
        $schedule->delete();
        $replacementSchedule = WorkSchedule::query()->create([
            'assignee_user_id' => $manager->id,
            'work_date' => '2026-12-06',
            'shift' => WorkShift::FullDay,
        ]);

        $this->assertNotSame($schedule->id, $replacementSchedule->id);
        $this->assertSame(1, WorkSchedule::query()->where('assignee_user_id', $manager->id)->whereDate('work_date', '2026-12-06')->count());

        $manager->delete();

        $this->assertSoftDeleted($manager);
        $this->assertNull(User::query()->find($manager->id));
        $this->assertNotNull(Store::query()->find($store->id));
        $this->assertSoftDeleted($schedule);
        $this->assertSoftDeleted($replacementSchedule);
        $this->assertNull(WorkSchedule::query()->find($schedule->id));

        $again = User::factory()->create(['role' => UserRole::Manager, 'email' => 'gone@example.com']);

        $this->assertNotSame($manager->id, $again->id);
        $this->assertNotNull(User::query()->find($again->id));

        WorkSchedule::query()->create([
            'assignee_user_id' => $again->id,
            'work_date' => '2026-12-06',
            'shift' => WorkShift::FullDay,
        ]);

        $this->assertSame(1, WorkSchedule::query()->whereDate('work_date', '2026-12-06')->where('assignee_user_id', $again->id)->count());
    }

    public function test_deleting_an_ads_account_hides_campaigns_and_sync_restores_the_same_row(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);

        $account = GoogleAdsAccount::query()->create([
            'name' => 'Restore Ads',
            'customer_id' => '444-555-6666',
            'is_active' => true,
        ]);
        $campaign = GoogleAdsCampaign::query()->create([
            'google_ads_account_id' => $account->id,
            'external_campaign_id' => 'restore-1',
            'name' => 'Restore Campaign',
        ]);
        $cost = AdCost::query()->create([
            'google_ads_campaign_id' => $campaign->id,
            'period_date' => now()->toDateString(),
            'cost' => 4,
            'currency' => 'USD',
        ]);

        $campaign->delete();

        $this->assertSoftDeleted($campaign);
        $this->assertNotNull(AdCost::query()->find($cost->id));

        $restored = app(GoogleAdsCampaignWriter::class)->upsertCampaign(
            $account,
            'restore-1',
            'Restore Campaign',
            'ENABLED',
            collect(),
        );

        $this->assertSame($campaign->id, $restored->id);
        $this->assertNull($restored->deleted_at);
        $this->assertNotNull(GoogleAdsCampaign::query()->find($campaign->id));

        $account->delete();

        $this->assertSoftDeleted($account);
        $this->assertSoftDeleted($campaign->fresh());
        $this->assertNotNull(AdCost::query()->find($cost->id));
    }

    public function test_store_table_filter_restores_a_deleted_store_and_its_commission(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);

        $store = Store::query()->create(['name' => 'Khoi Phuc Store']);
        $commission = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 9,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
            'order_reference' => 'RESTORE-1',
        ]);

        $store->delete();

        Livewire::test(ListStores::class)
            ->assertCanNotSeeTableRecords([$store])
            ->filterTable('trashed', false)
            ->assertCanSeeTableRecords([$store])
            ->callTableAction('restore', $store);

        $this->assertNotNull(Store::query()->find($store->id));
        $this->assertNull($store->fresh()->deleted_at);
        $this->assertNotNull(Commission::query()->find($commission->id));
    }

    public function test_trashed_store_can_be_force_deleted_with_its_commission(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin);

        $store = Store::query()->create(['name' => 'Xoa Cung Store']);
        $commission = Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 4,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
            'order_reference' => 'FORCE-1',
        ]);

        $store->delete();

        Livewire::test(ListStores::class)
            ->filterTable('trashed', false)
            ->callTableAction('forceDelete', $store);

        $this->assertDatabaseMissing('stores', ['id' => $store->id]);
        $this->assertDatabaseMissing('commissions', ['id' => $commission->id]);
    }
}
