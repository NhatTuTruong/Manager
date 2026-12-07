<?php

namespace Tests\Feature;

use App\Models\AdCost;
use App\Models\GmailAccount;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Services\AdsReportMailbox;
use App\Services\GoogleAdsAutoSyncService;
use App\Services\GoogleAdsCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleAdsAutoSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_import_only_applies_to_allowed_ads_accounts(): void
    {
        $allowed = GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->firstOrFail();
        $other = GoogleAdsAccount::query()->create([
            'name' => 'Other MCC',
            'customer_id' => '999-999-9999',
            'is_active' => true,
        ]);

        $path = tempnam(sys_get_temp_dir(), 'ads');
        file_put_contents($path, <<<'CSV'
Campaign,Campaign ID,Day,Cost,Clicks,Customer ID
Project Demo Search,910001,2026-11-01,11,4,123-456-7890
Other Search,910002,2026-11-01,99,9,999-999-9999
CSV);

        $stats = app(GoogleAdsCsvService::class)->importFromPath(
            $path,
            allowedAccountIds: [$allowed->id],
            createMissingAccounts: false,
        );

        $this->assertSame(1, $stats['costs']);
        $this->assertSame(1, $stats['skipped_other_account']);
        $this->assertNotNull(GoogleAdsCampaign::query()->where('external_campaign_id', '910001')->first());
        $this->assertNull(GoogleAdsCampaign::query()->where('external_campaign_id', '910002')->first());
        $this->assertSame(0, GoogleAdsCampaign::query()->where('google_ads_account_id', $other->id)->count());
    }

    public function test_auto_sync_reads_mailbox_for_selected_accounts_only(): void
    {
        GmailAccount::query()->create([
            'email' => 'owner@gmail.com',
            'name' => 'Owner',
            'app_password' => 'abcdefghijklmnop',
            'is_default' => true,
            'is_active' => true,
            'connected_at' => now(),
        ]);

        $selected = GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->firstOrFail();
        $selected->update(['auto_sync_enabled' => true]);

        GoogleAdsAccount::query()->create([
            'name' => 'Skip MCC',
            'customer_id' => '888-888-8888',
            'is_active' => true,
            'auto_sync_enabled' => false,
        ]);

        $this->app->instance(AdsReportMailbox::class, new class implements AdsReportMailbox
        {
            public function fetchReportCsvs($account): array
            {
                return [[
                    'filename' => 'report.csv',
                    'contents' => "Campaign,Campaign ID,Day,Cost,Clicks,Customer ID\nProject Demo Auto,920001,2026-11-03,18,6,123-456-7890\nSkip Brand,920002,2026-11-03,40,8,888-888-8888\n",
                ]];
            }
        });

        $result = app(GoogleAdsAutoSyncService::class)->sync();

        $this->assertSame(1, $result['files']);
        $this->assertSame(1, $result['costs']);
        $this->assertSame('18.00', AdCost::query()->whereHas('campaign', fn ($query) => $query->where('external_campaign_id', '920001'))->value('cost'));
        $this->assertNull(GoogleAdsCampaign::query()->where('external_campaign_id', '920002')->first());
    }

    public function test_sync_without_gmail_explains_what_is_missing(): void
    {
        GoogleAdsAccount::query()->where('customer_id', '123-456-7890')->update(['auto_sync_enabled' => true]);

        $result = app(GoogleAdsAutoSyncService::class)->sync();

        $this->assertSame('Cần kết nối Gmail (mật khẩu ứng dụng) trước khi đồng bộ Ads.', $result['message']);
    }
}
