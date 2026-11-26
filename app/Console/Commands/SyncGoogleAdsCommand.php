<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\GoogleAdsAutoSyncService;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class SyncGoogleAdsCommand extends Command
{
    protected $signature = 'aff:sync-google-ads {--account=* : ID tài khoản Google Ads cần đồng bộ}';

    protected $description = 'Đồng bộ Campaign, chi phí, CTR, CPC từ Google Ads API (hoặc CSV Gmail nếu chưa kết nối API)';

    public function handle(GoogleAdsAutoSyncService $sync): int
    {
        $accountIds = array_values(array_filter(array_map('intval', (array) $this->option('account'))));
        $failed = false;

        Tenancy::forEachUser(function (User $user) use ($sync, $accountIds, &$failed): void {
            $result = $sync->sync($accountIds === [] ? null : $accountIds);

            $this->info("{$user->email}: {$result['message']}");

            $ok = str_starts_with($result['message'], 'Đã ')
                || str_starts_with($result['message'], 'Không có')
                || str_starts_with($result['message'], 'Chưa chọn');

            $failed = $failed || ! $ok;
        });

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
