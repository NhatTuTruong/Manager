<?php

namespace App\Services;

use App\Models\GmailAccount;
use App\Models\GoogleAdsAccount;
use Throwable;

class GoogleAdsAutoSyncService
{
    public function __construct(
        private AdsReportMailbox $mailbox,
        private GoogleAdsCsvService $csv,
        private GoogleAdsApiClient $api,
        private GoogleAdsApiSyncService $apiSync,
    ) {}

    /**
     * @param  list<int>|null  $accountIds
     * @return array{files: int, costs: int, campaigns: int, skipped_other_account: int, skipped_unmapped: int, message: string}
     */
    public function sync(?array $accountIds = null): array
    {
        // Workspace chung: đồng bộ toàn bộ tài khoản, không giới hạn theo user.
        return $this->syncOwnAccounts($accountIds);
    }

    /**
     * @param  list<int>|null  $accountIds
     * @return array{files: int, costs: int, campaigns: int, skipped_other_account: int, skipped_unmapped: int, message: string}
     */
    private function syncOwnAccounts(?array $accountIds): array
    {
        $accounts = GoogleAdsAccount::query()
            ->where('is_active', true)
            ->whereNotNull('customer_id')
            ->when(
                $accountIds !== null,
                fn ($query) => $query->whereIn('id', $accountIds),
                fn ($query) => $query->where('auto_sync_enabled', true),
            )
            ->get();

        $empty = [
            'files' => 0,
            'costs' => 0,
            'campaigns' => 0,
            'skipped_other_account' => 0,
            'skipped_unmapped' => 0,
            'missing_rate' => 0,
            'message' => '',
        ];

        if ($accounts->isEmpty()) {
            $empty['message'] = 'Chưa chọn tài khoản Google Ads nào để đồng bộ. Bật “Tự động” trên từng tài khoản.';

            return $empty;
        }

        if ($this->api->isConfigured()) {
            return $this->apiSync->sync($accountIds);
        }

        $gmail = GmailAccount::defaultActive();

        if (! $gmail) {
            $empty['message'] = 'Cần kết nối Gmail (mật khẩu ứng dụng) trước khi đồng bộ Ads.';

            return $empty;
        }

        try {
            $reports = $this->mailbox->fetchReportCsvs($gmail);
        } catch (Throwable $exception) {
            $accounts->each(fn (GoogleAdsAccount $account) => $account->forceFill([
                'last_sync_error' => $exception->getMessage(),
            ])->save());

            $empty['message'] = $exception->getMessage();

            return $empty;
        }

        $allowedIds = $accounts->pluck('id')->map(fn ($id) => (int) $id)->all();
        $totals = $empty;

        foreach ($reports as $report) {
            $extension = strtolower((string) pathinfo($report['filename'], PATHINFO_EXTENSION)) ?: 'csv';
            $path = tempnam(sys_get_temp_dir(), 'ads-auto').'.'.$extension;
            file_put_contents($path, $report['contents']);

            try {
                $stats = $this->csv->importFromPath(
                    $path,
                    allowedAccountIds: $allowedIds,
                    createMissingAccounts: false,
                );
                $totals['files']++;
                $totals['costs'] += $stats['costs'];
                $totals['campaigns'] += $stats['campaigns'];
                $totals['skipped_other_account'] += $stats['skipped_other_account'];
                $totals['skipped_unmapped'] += $stats['skipped_unmapped'];
                $totals['missing_rate'] = ($totals['missing_rate'] ?? 0) + ($stats['missing_rate'] ?? 0);
            } catch (Throwable $exception) {
                $totals['message'] = $exception->getMessage();
            } finally {
                @unlink($path);
            }
        }

        $failed = $totals['message'] !== '';

        if (! $failed) {
            $totals['message'] = $totals['files'] === 0
                ? 'Không có báo cáo CSV Google Ads mới trong Gmail.'
                : "Đã nhập {$totals['files']} tệp · Campaign mới {$totals['campaigns']} · Chi phí {$totals['costs']}.";
        }

        if (($totals['missing_rate'] ?? 0) > 0 && ! str_contains($totals['message'], 'tỷ giá')) {
            $totals['message'] .= ' Chưa có tỷ giá cho một số dòng, chi phí chưa được quy USD.';
        }

        $accountError = $failed || ($totals['missing_rate'] ?? 0) > 0 ? $totals['message'] : null;

        $accounts->each(fn (GoogleAdsAccount $account) => $account->forceFill([
            'last_sync_error' => $accountError,
        ])->save());

        return $totals;
    }
}
