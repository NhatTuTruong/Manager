<?php

namespace Tests\Feature;

use App\Enums\CommissionStatus;
use App\Filament\Pages\ProfitLoss;
use App\Filament\Pages\StoreEvaluation;
use App\Filament\Resources\AdCostResource;
use App\Filament\Resources\AdCostResource\Pages\ListAdCosts;
use App\Filament\Resources\GoogleAdsAccountResource\Pages\ListGoogleAdsAccounts;
use App\Filament\Resources\GoogleAdsCampaignResource;
use App\Filament\Resources\GoogleAdsCampaignResource\Pages\ListGoogleAdsCampaigns;
use App\Models\AdCost;
use App\Models\Commission;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Payment;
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
            ->callTableBulkAction('delete', $selectedCampaigns);

        foreach ($selectedCampaigns as $campaign) {
            $this->assertModelMissing($campaign);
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

        foreach (['/commissions', '/profit-loss', '/store-evaluation', '/ad-costs'] as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee('wire:model.live="selectedPeriod"', false)
                ->assertSee('Hôm nay', false)
                ->assertSee('Tháng này', false)
                ->assertSee('Tháng trước', false)
                ->assertSee('<option value="all">Tất cả</option>', false)
                ->assertSee('Tùy chỉnh', false)
                ->assertDontSee('wire:model.blur.live="dateFrom"', false);

            $this->get($uri.'?period=custom')
                ->assertOk()
                ->assertSee('Từ ngày', false)
                ->assertSee('Đến ngày', false)
                ->assertSee('dateFrom', false)
                ->assertSee('dateUntil', false)
                ->assertSee('dd/mm/yyyy', false);
        }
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
        $payments = (float) Payment::query()->sum('amount_usd');
        $ads = (float) AdCost::query()->sum('cost_usd');

        Livewire::test(ProfitLoss::class)
            ->set('selectedPeriod', 'all')
            ->assertTableColumnSummarySet('estimated_profit', 'total', round($commissions - $ads, 2))
            ->assertTableColumnSummarySet('actual_profit', 'total', round($payments - $ads, 2));

        Livewire::test(StoreEvaluation::class)
            ->set('selectedPeriod', 'all')
            ->assertTableColumnSummarySet('profit', 'total', round($commissions - $ads, 2));
    }
}
