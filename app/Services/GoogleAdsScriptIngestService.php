<?php

namespace App\Services;

use App\Models\GoogleAdsAccount;

/**
 * Receives campaign performance pushed by the Google Ads Script.
 */
class GoogleAdsScriptIngestService
{
    public function __construct(private GoogleAdsCampaignWriter $writer) {}

    /**
     * @param  array{customer_id: string, account_name?: string|null, currency?: string|null, campaigns?: list<array<string, mixed>>, rows: list<array<string, mixed>>}  $payload
     * @return array{account: string, campaigns_received: int, campaigns_total: int, saved: int, skipped_unmapped: int, skipped_invalid: int, skipped_closed: int, skipped_zero_cost: int, ignored_inactive: bool, ignored_disabled: bool}
     */
    public function ingest(array $payload): array
    {
        $account = $this->resolveAccount($payload['customer_id'], $payload['account_name'] ?? null);
        $result = [
            'account' => (string) $account->customer_id,
            'campaigns_received' => 0,
            'campaigns_total' => 0,
            'saved' => 0,
            'skipped_unmapped' => 0,
            'skipped_invalid' => 0,
            'skipped_closed' => 0,
            'skipped_zero_cost' => 0,
            'ignored_inactive' => ! $account->is_active,
            'ignored_disabled' => ! $account->auto_sync_enabled,
        ];

        if ($result['ignored_inactive'] || $result['ignored_disabled']) {
            return $result;
        }

        if (filled($payload['account_name'] ?? null) && (blank($account->name) || $account->name === 'Google Ads '.$account->customer_id)) {
            $account->name = $payload['account_name'];
        }

        $currency = strtoupper((string) ($payload['currency'] ?? '')) ?: 'USD';
        $stores = $this->writer->stores();

        foreach ($payload['campaigns'] ?? [] as $campaign) {
            $externalId = (string) ($campaign['id'] ?? '');
            $name = (string) ($campaign['name'] ?? '');

            if ($externalId !== '' && $name !== '') {
                $this->writer->upsertCampaign(
                    $account,
                    $externalId,
                    $name,
                    (string) ($campaign['status'] ?? 'ENABLED'),
                    $stores,
                    $this->writer->budgetAmountFromPayload($campaign),
                    $currency,
                );
                $result['campaigns_received']++;
            }
        }

        foreach ($payload['rows'] as $row) {
            $outcome = $this->writer->writeRow($account, $row, $currency, $stores);

            if ($outcome === 'saved_unmapped') {
                $result['saved']++;
                $result['skipped_unmapped']++;

                continue;
            }

            $result[match ($outcome) {
                'saved' => 'saved',
                'closed' => 'skipped_closed',
                'zero_cost' => 'skipped_zero_cost',
                default => 'skipped_invalid',
            }]++;
        }

        $account->forceFill([
            'last_synced_at' => now(),
            'last_sync_error' => app(CurrencyConverter::class)->hasRate($currency)
                ? null
                : "Chưa có tỷ giá {$currency}.",
        ])->save();

        $result['campaigns_total'] = $account->campaigns()->count();

        return $result;
    }

    private function resolveAccount(string $customerId, ?string $accountName): GoogleAdsAccount
    {
        $digits = preg_replace('/\D+/', '', $customerId) ?: '';

        $account = GoogleAdsAccount::withoutGlobalScopes()
            ->whereNotNull('customer_id')
            ->get()
            ->first(fn (GoogleAdsAccount $account): bool => $account->customerIdDigits() === $digits);

        if ($account) {
            if ($account->trashed()) {
                $account->restore();
            }

            return $account;
        }

        $formatted = strlen($digits) === 10
            ? substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6)
            : $digits;

        return GoogleAdsAccount::query()->create([
            'customer_id' => $formatted,
            'name' => filled($accountName) ? $accountName : 'Google Ads '.$formatted,
            'is_active' => true,
            'auto_sync_enabled' => false,
        ]);
    }
}
