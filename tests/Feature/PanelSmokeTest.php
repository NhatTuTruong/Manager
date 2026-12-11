<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Filament\Pages\ProfitLoss;
use App\Filament\Pages\StoreEvaluation;
use App\Filament\Resources\AdCostResource;
use App\Filament\Resources\AdCostResource\Pages\ListAdCosts;
use App\Filament\Resources\CommissionResource\Pages\ListCommissions;
use App\Filament\Resources\GoogleAdsAccountResource\Pages\ListGoogleAdsAccounts;
use App\Filament\Resources\GoogleAdsCampaignResource;
use App\Filament\Resources\GoogleAdsCampaignResource\Pages\ListGoogleAdsCampaigns;
use App\Models\AdCost;
use App\Models\Commission;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Payment;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PanelSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_login_page_loads(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_guest_is_redirected_from_dashboard(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_tables_show_fifty_records_per_page_by_default(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        foreach ([ListGoogleAdsCampaigns::class, ListAdCosts::class, ProfitLoss::class] as $component) {
            $this->assertSame(50, Livewire::test($component)->instance()->getTableRecordsPerPage());
        }
    }

    public function test_tables_stack_into_cards_on_mobile(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        foreach ([ListCommissions::class, ListAdCosts::class, ProfitLoss::class] as $component) {
            Livewire::test($component)
                ->assertSeeHtml('fi-ta-table-stacked-on-mobile')
                ->assertSeeHtml('fi-ta-cell-label');
        }
    }

    public function test_tables_apply_filters_as_soon_as_they_change(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        foreach ([ListCommissions::class, ListAdCosts::class, ProfitLoss::class] as $component) {
            $this->assertFalse(Livewire::test($component)->instance()->getTable()->hasDeferredFilters());
        }
    }

    public function test_ad_costs_can_be_filtered_by_google_ads_account(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $campaign = GoogleAdsCampaign::query()->whereNotNull('store_id')->firstOrFail();
        $otherAccount = GoogleAdsAccount::query()->create(['customer_id' => '999-888-7777', 'name' => 'Tài khoản khác', 'is_active' => true]);
        $otherCampaign = GoogleAdsCampaign::query()->create([
            'google_ads_account_id' => $otherAccount->getKey(),
            'store_id' => $campaign->store_id,
            'name' => 'Other campaign',
            'status' => 'enabled',
            'allocation_percent' => 100,
        ]);
        $date = now()->subMonths(6)->toDateString();
        $accountCost = AdCost::query()->create(['store_id' => $campaign->store_id, 'google_ads_campaign_id' => $campaign->getKey(), 'period_date' => $date, 'cost' => 12, 'currency' => 'USD']);
        $otherCost = AdCost::query()->create(['store_id' => $campaign->store_id, 'google_ads_campaign_id' => $otherCampaign->getKey(), 'period_date' => $date, 'cost' => 15, 'currency' => 'USD']);

        Livewire::test(ListAdCosts::class)
            ->set('selectedPeriod', 'all')
            ->assertTableColumnStateSet('campaign.account.name', 'Tài khoản khác', $otherCost)
            ->filterTable('google_ads_account_id', $otherAccount->getKey())
            ->assertCanSeeTableRecords([$otherCost])
            ->assertCanNotSeeTableRecords([$accountCost]);
    }

    public function test_store_mapping_filter_defaults_to_mapped_records(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $mappedCampaign = GoogleAdsCampaign::query()->whereNotNull('store_id')->firstOrFail();
        $unmappedCampaign = GoogleAdsCampaign::query()->create([
            'google_ads_account_id' => $mappedCampaign->google_ads_account_id,
            'name' => 'Chưa khớp Store',
            'status' => 'enabled',
            'allocation_percent' => 100,
        ]);

        Livewire::test(ListGoogleAdsCampaigns::class)
            ->assertCanSeeTableRecords([$mappedCampaign])
            ->assertCanNotSeeTableRecords([$unmappedCampaign])
            ->filterTable('store_mapping', 'unmapped')
            ->assertCanSeeTableRecords([$unmappedCampaign])
            ->assertCanNotSeeTableRecords([$mappedCampaign])
            ->filterTable('store_mapping', 'all')
            ->assertCanSeeTableRecords([$mappedCampaign, $unmappedCampaign]);

        $adCost = AdCost::query()->firstOrFail();

        Livewire::test(ListAdCosts::class)
            ->set('selectedPeriod', 'all')
            ->assertTableFilterExists('store_mapping')
            ->assertCanSeeTableRecords([$adCost])
            ->filterTable('store_mapping', 'unmapped')
            ->assertCanNotSeeTableRecords([$adCost]);
    }

    public function test_account_row_opens_campaigns_filtered_by_that_account(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $account = GoogleAdsAccount::query()->has('campaigns')->firstOrFail();
        $otherAccount = GoogleAdsAccount::query()->create(['customer_id' => '999-888-7777', 'name' => 'Other', 'is_active' => true]);
        $otherCampaign = GoogleAdsCampaign::query()->create([
            'google_ads_account_id' => $otherAccount->getKey(),
            'store_id' => $account->campaigns()->value('store_id'),
            'name' => 'Other campaign',
            'status' => 'enabled',
            'allocation_percent' => 100,
        ]);
        $filters = ['google_ads_account_id' => ['value' => $account->getKey()]];

        $accountTable = Livewire::test(ListGoogleAdsAccounts::class)->instance()->getTable();

        $this->assertSame(
            GoogleAdsCampaignResource::getUrl('index', ['filters' => $filters]),
            $accountTable->getRecordUrl($account),
        );

        Livewire::withQueryParams(['filters' => $filters])
            ->test(ListGoogleAdsCampaigns::class)
            ->assertCanSeeTableRecords($account->campaigns()->get())
            ->assertCanNotSeeTableRecords([$otherCampaign]);
    }

    public function test_campaign_row_opens_ad_costs_filtered_by_that_campaign(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $campaign = GoogleAdsCampaign::query()->orderBy('id')->firstOrFail();
        $otherCampaign = GoogleAdsCampaign::query()->whereKeyNot($campaign->getKey())->firstOrFail();
        $campaignCost = AdCost::query()->create([
            'store_id' => $campaign->store_id,
            'google_ads_campaign_id' => $campaign->getKey(),
            'period_date' => now()->subMonths(6)->toDateString(),
            'cost' => 12,
            'currency' => 'USD',
        ]);
        $otherCost = AdCost::query()->create([
            'store_id' => $otherCampaign->store_id,
            'google_ads_campaign_id' => $otherCampaign->getKey(),
            'period_date' => now()->subMonths(6)->toDateString(),
            'cost' => 15,
            'currency' => 'USD',
        ]);

        $expectedUrl = AdCostResource::getUrl('index', [
            'period' => 'all',
            'filters' => ['google_ads_campaign_id' => ['value' => $campaign->getKey()]],
        ]);
        $campaignTable = Livewire::test(ListGoogleAdsCampaigns::class)->instance()->getTable();

        $this->assertSame($expectedUrl, $campaignTable->getRecordUrl($campaign));

        Livewire::withQueryParams([
            'period' => 'all',
            'filters' => ['google_ads_campaign_id' => ['value' => $campaign->getKey()]],
        ])->test(ListAdCosts::class)
            ->assertCanSeeTableRecords([$campaignCost])
            ->assertCanNotSeeTableRecords([$otherCost]);
    }

    public function test_campaign_table_deletes_only_selected_campaigns(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $campaigns = GoogleAdsCampaign::query()->orderBy('id')->take(3)->get();
        $selectedCampaigns = $campaigns->take(2);
        $unselectedCampaign = $campaigns->last();

        Livewire::test(ListGoogleAdsCampaigns::class)
            ->assertSee('Ngân sách')
            ->callTableBulkAction('delete', $selectedCampaigns);

        foreach ($selectedCampaigns as $campaign) {
            $this->assertSoftDeleted($campaign);
        }

        $this->assertModelExists($unselectedCampaign);
    }

    public function test_authenticated_pages_load(): void
    {
        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();

        $this->actingAs($user);

        foreach ([
            '/',
            '/stores',
            '/affiliate-networks',
            '/commissions',
            '/payments',
            '/payment-calendar',
            '/google-ads-connection',
            '/google-ads-accounts',
            '/google-ads-campaigns',
            '/ad-costs',
            '/email-templates',
            '/email-logs',
            '/gmail-connection',
            '/profit-loss',
            '/store-evaluation',
            '/no-orders',
            '/reports',
            '/settings',
        ] as $uri) {
            $this->get($uri)->assertOk();
        }
    }

    public function test_period_filter_appears_left_of_search_on_finance_insight_tables(): void
    {
        $user = User::query()->where('email', 'admin@affmanager.test')->firstOrFail();

        $this->actingAs($user);

        foreach (['/commissions', '/payments', '/profit-loss', '/store-evaluation', '/ad-costs', '/work-schedules'] as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee('wire:model.live="selectedPeriod"', false)
                ->assertSee('Hôm nay', false)
                ->assertSee('Hôm qua', false)
                ->assertSee('7 ngày', false)
                ->assertSee('14 ngày', false)
                ->assertSee('30 ngày', false)
                ->assertSee('Tháng này', false)
                ->assertSee('Tháng trước', false)
                ->assertSee('<option value="all">Tất cả</option>', false)
                ->assertSee('Tùy chỉnh', false)
                ->assertDontSee('wire:model.blur.live="dateFrom"', false);

            $html = $this->get($uri)->getContent();
            $selectStart = strpos($html, 'wire:model.live="selectedPeriod"');
            $this->assertNotFalse($selectStart, "Missing period select on {$uri}.");
            $selectHtml = substr($html, $selectStart, (int) strpos($html, '</select>', $selectStart) - $selectStart);
            $previous = 0;

            foreach (['today', 'yesterday', 'last_7_days', 'last_14_days', 'last_30_days', 'this_month', 'last_month', 'all', 'custom'] as $value) {
                $position = strpos($selectHtml, 'value="'.$value.'"');
                $this->assertNotFalse($position, "Missing period option [{$value}] on {$uri}.");
                $this->assertGreaterThan($previous, $position, "Period option [{$value}] is out of order on {$uri}.");
                $previous = $position;
            }

            $this->get($uri.'?period=custom')
                ->assertOk()
                ->assertSee('Từ ngày', false)
                ->assertSee('Đến ngày', false)
                ->assertSee('data-aff-period-range', false)
                ->assertSee('data-aff-range-from', false)
                ->assertSee('data-aff-range-until', false)
                ->assertSee('aff-period-filter__calendar-icon', false)
                ->assertSee('dd/mm/yyyy', false);
        }
    }

    public function test_custom_period_range_can_be_applied_from_the_calendar(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        Livewire::test(ListAdCosts::class)
            ->set('selectedPeriod', 'custom')
            ->call('applyCustomPeriod', '31/01/2026', '01/01/2026')
            ->assertSet('dateFrom', '01/01/2026')
            ->assertSet('dateUntil', '31/01/2026')
            ->assertSet('selectedPeriod', 'custom');
    }

    public function test_ad_cost_last_seven_days_period_excludes_older_rows(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $store = Store::query()->create(['name' => 'Ad Period Store']);
        $inside = AdCost::query()->create([
            'store_id' => $store->id,
            'period_date' => now()->subDays(6)->toDateString(),
            'cost' => 11,
            'currency' => 'USD',
        ]);
        $today = AdCost::query()->create([
            'store_id' => $store->id,
            'period_date' => now()->toDateString(),
            'cost' => 12,
            'currency' => 'USD',
        ]);
        $older = AdCost::query()->create([
            'store_id' => $store->id,
            'period_date' => now()->subDays(7)->toDateString(),
            'cost' => 13,
            'currency' => 'USD',
        ]);

        Livewire::test(ListAdCosts::class)
            ->set('selectedPeriod', 'last_7_days')
            ->filterTable('store_id', $store->id)
            ->assertCanSeeTableRecords([$inside, $today])
            ->assertCanNotSeeTableRecords([$older]);
    }

    public function test_ad_cost_table_shows_totals_for_the_selected_store_and_period(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $storeId = AdCost::query()->firstOrFail()->store_id;
        $storeCosts = AdCost::query()->where('store_id', $storeId);
        $lastMonth = now()->startOfMonth()->subMonth();
        $lastMonthCosts = (clone $storeCosts)->whereBetween('period_date', [
            $lastMonth->toDateString(),
            $lastMonth->copy()->endOfMonth()->toDateString(),
        ]);

        Livewire::test(ListAdCosts::class)
            ->set('selectedPeriod', 'all')
            ->filterTable('store_id', $storeId)
            ->assertSee('Tổng')
            ->assertTableColumnSummarySet('cost_usd', 'total', $storeCosts->sum('cost_usd'))
            ->set('selectedPeriod', 'last_month')
            ->assertCanSeeTableRecords($lastMonthCosts->get())
            ->assertCanNotSeeTableRecords($storeCosts->get()->diff($lastMonthCosts->get()))
            ->assertTableColumnSummarySet('cost_usd', 'total', $lastMonthCosts->sum('cost_usd'))
            ->assertTableColumnSummarySet('clicks', 'total', $lastMonthCosts->sum('clicks'))
            ->assertTableColumnSummarySet('impressions', 'total', $lastMonthCosts->sum('impressions'));
    }

    public function test_finance_tables_show_money_total_row(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        foreach (['/commissions', '/payments', '/profit-loss', '/store-evaluation'] as $uri) {
            $this->get($uri.'?period=all')->assertOk()->assertSee('Tổng');
        }

        $commissions = (float) Commission::query()->where('status', '!=', CommissionStatus::Rejected)->sum('amount_usd');
        $approved = (float) Commission::query()->where('status', CommissionStatus::Approved)->sum('amount_usd');
        $paid = (float) Commission::query()->where('status', CommissionStatus::Paid)->sum('amount_usd');
        $payments = (float) Payment::query()->sum('amount_usd');
        $ads = (float) AdCost::query()->sum('cost_usd');

        Livewire::withQueryParams(['period' => 'all'])
            ->test(ProfitLoss::class)
            ->assertSet('selectedPeriod', 'all')
            ->assertSee('Hoa hồng đã duyệt')
            ->assertTableColumnSummarySet('estimated_profit', 'total', round($approved + $paid - $ads, 2))
            ->assertTableColumnSummarySet('actual_profit', 'total', round($payments - $ads, 2));

        Livewire::withQueryParams(['period' => 'all'])
            ->test(StoreEvaluation::class)
            ->assertSet('selectedPeriod', 'all')
            ->assertTableColumnSummarySet('profit', 'total', round($commissions - $ads, 2));
    }

    public function test_profit_loss_estimated_profit_and_roi_use_approved_and_paid_commissions(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $store = Store::query()->create(['name' => 'PL Approved Store']);
        AdCost::query()->create([
            'store_id' => $store->id,
            'period_date' => now()->toDateString(),
            'cost' => 25,
            'currency' => 'USD',
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 80,
            'currency' => 'USD',
            'status' => CommissionStatus::Pending,
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 50,
            'currency' => 'USD',
            'status' => CommissionStatus::Approved,
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 20,
            'currency' => 'USD',
            'status' => CommissionStatus::Paid,
        ]);
        Commission::query()->create([
            'store_id' => $store->id,
            'occurred_on' => now()->toDateString(),
            'amount' => 30,
            'currency' => 'USD',
            'status' => CommissionStatus::Processing,
        ]);

        Livewire::withQueryParams(['period' => 'all'])
            ->test(ProfitLoss::class)
            ->assertSet('selectedPeriod', 'all')
            ->assertTableColumnStateSet('approved_usd', 50.0, $store)
            ->assertTableColumnStateSet('estimated_profit', 45.0, $store)
            ->assertTableColumnStateSet('roi', '180.0%', $store);
    }

    public function test_profit_loss_table_sorts_calculated_columns_and_defaults_to_actual_profit_desc(): void
    {
        $this->actingAs(User::query()->where('email', 'admin@affmanager.test')->firstOrFail());

        $high = $this->profitLossStore('SortPL High', payment: 300, ads: 10, approved: 40);
        $mid = $this->profitLossStore('SortPL Mid', payment: 80, ads: 30, approved: 20, paid: 20);
        $low = $this->profitLossStore('SortPL Low', payment: 10, ads: 50, approved: 5, pending: 10);
        $fresh = $this->profitLossStore('SortPL New');

        Livewire::withQueryParams(['period' => 'all'])
            ->test(ProfitLoss::class)
            ->assertSet('tableSort', 'actual_profit:desc')
            ->searchTable('SortPL')
            ->assertCanSeeTableRecords([$high, $mid, $fresh, $low], inOrder: true)
            ->sortTable('remaining_receivable', 'asc')
            ->assertCanSeeTableRecords([$high, $mid, $fresh, $low], inOrder: true)
            ->sortTable('estimated_profit', 'desc')
            ->assertCanSeeTableRecords([$high, $mid, $fresh, $low], inOrder: true)
            ->sortTable('roi', 'desc')
            ->assertCanSeeTableRecords([$high, $mid, $low, $fresh], inOrder: true)
            ->sortTable('evaluation_status', 'desc')
            ->assertCanSeeTableRecords([$high, $mid, $low, $fresh], inOrder: true);
    }

    private function profitLossStore(
        string $name,
        float $payment = 0,
        float $ads = 0,
        float $approved = 0,
        float $paid = 0,
        float $pending = 0,
    ): Store {
        $store = Store::query()->create(['name' => $name]);
        $today = now()->toDateString();

        if ($payment > 0) {
            Payment::query()->create([
                'store_id' => $store->id,
                'paid_on' => $today,
                'amount' => $payment,
                'currency' => 'USD',
            ]);
        }

        if ($ads > 0) {
            AdCost::query()->create([
                'store_id' => $store->id,
                'period_date' => $today,
                'cost' => $ads,
                'currency' => 'USD',
            ]);
        }

        foreach ([[CommissionStatus::Approved, $approved], [CommissionStatus::Paid, $paid], [CommissionStatus::Pending, $pending]] as [$status, $amount]) {
            if ($amount <= 0) {
                continue;
            }

            Commission::query()->create([
                'store_id' => $store->id,
                'occurred_on' => $today,
                'amount' => $amount,
                'currency' => 'USD',
                'status' => $status,
            ]);
        }

        return $store;
    }
}
