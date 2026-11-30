<?php

namespace App\Console\Commands;

use App\Services\GoogleAdsAutoSyncService;
use Illuminate\Console\Command;

class SyncGoogleAdsCommand extends Command
{
    protected $signature = 'aff:sync-google-ads {--account=* : ID tài khoản Google Ads cần đồng bộ}';

    protected $description = 'Đồng bộ Campaign, chi phí, CTR, CPC từ Google Ads API (hoặc CSV Gmail nếu chưa kết nối API)';

    public function handle(GoogleAdsAutoSyncService $sync): int
    {
        $accountIds = array_values(array_filter(array_map('intval', (array) $this->option('account'))));

        // Workspace chung: đồng bộ một lần cho toàn bộ tài khoản Google Ads.
        $result = $sync->sync($accountIds === [] ? null : $accountIds);

        $this->info($result['message']);

        $ok = str_starts_with($result['message'], 'Đã ')
            || str_starts_with($result['message'], 'Không có')
            || str_starts_with($result['message'], 'Chưa chọn');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
