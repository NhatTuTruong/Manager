<?php

namespace App\Services;

use App\Enums\AdCostSource;
use App\Models\AdCost;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Store;
use Carbon\Carbon;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class GoogleAdsCsvService
{
    /** @var list<int>|null */
    private ?array $allowedAccountIds = null;

    private bool $createMissingAccounts = true;

    public function __construct(private AdCostArchiveService $archive) {}

    /**
     * @return array{accounts: int, campaigns: int, costs: int, skipped_unmapped: int, skipped_invalid: int, skipped_other_account: int, missing_rate: int, errors: list<array{line: int, message: string}>}
     */
    public function importUploaded(mixed $file, ?int $accountId = null, bool $autoMatchStore = true, string $defaultCurrency = 'USD'): array
    {
        return $this->importFromPath(app(TabularImport::class)->resolvePath($file), $accountId, $autoMatchStore, $defaultCurrency);
    }

    /**
     * @param  list<int>|null  $allowedAccountIds
     * @return array{accounts: int, campaigns: int, costs: int, skipped_unmapped: int, skipped_invalid: int, skipped_other_account: int, missing_rate: int, errors: list<array{line: int, message: string}>}
     */
    public function importFromPath(
        string $path,
        ?int $accountId = null,
        bool $autoMatchStore = true,
        string $defaultCurrency = 'USD',
        ?array $allowedAccountIds = null,
        bool $createMissingAccounts = true,
    ): array {
        $this->allowedAccountIds = $allowedAccountIds;
        $this->createMissingAccounts = $createMissingAccounts;

        $headerMap = null;
        $reportDate = null;
        $stats = [
            'accounts' => 0,
            'campaigns' => 0,
            'costs' => 0,
            'skipped_unmapped' => 0,
            'skipped_invalid' => 0,
            'skipped_other_account' => 0,
            'missing_rate' => 0,
            'errors' => [],
            'rows' => 0,
            'valid' => 0,
            'invalid' => 0,
            'duplicates' => 0,
        ];
        $stores = $autoMatchStore
            ? Store::query()->orderByDesc('name')->get(['id', 'name'])
            : collect();
        $preferredAccount = $accountId
            ? GoogleAdsAccount::query()->find($accountId)
            : null;
        $touchedAccounts = [];
        $accountErrors = [];

        foreach ($this->readRows($path) as $index => $row) {
            $line = is_int($index) ? $index + 1 : $index;

            if ($this->rowIsEmpty($row)) {
                continue;
            }

            if ($headerMap === null) {
                $reportDate ??= $this->parseReportPeriod($row);
                $mapped = $this->mapHeaders($row);

                if (isset($mapped['campaign']) && (isset($mapped['date']) || isset($mapped['cost']))) {
                    $headerMap = $mapped;
                }

                continue;
            }

            $record = $this->rowToRecord($headerMap, $row);

            if ($this->isSummaryRow($record['campaign'] ?? '') || $this->isSummaryRow((string) ($row[0] ?? ''))) {
                continue;
            }

            $stats['rows']++;

            if (blank($record['campaign']) || ($record['campaign'] ?? '') === '--') {
                $stats['skipped_invalid']++;
                $stats['invalid']++;
                $stats['errors'][] = ['line' => $line, 'message' => 'Thiếu tên chiến dịch.'];

                continue;
            }

            $account = $this->resolveAccount($record, $preferredAccount, $stats);

            if (! $account) {
                $stats['skipped_other_account']++;
                $stats['invalid']++;
                $stats['errors'][] = ['line' => $line, 'message' => 'Không khớp tài khoản Google Ads.'];

                continue;
            }

            $campaign = $this->upsertCampaign($account, $record, $stores, $autoMatchStore, $stats);
            $touchedAccounts[$account->id] = $account;

            $dateValue = (string) ($record['date'] ?? '');
            $date = $dateValue !== '' ? $this->parseDate($dateValue) : $reportDate;

            if (! $date) {
                $stats['skipped_invalid']++;
                $stats['invalid']++;
                $stats['errors'][] = ['line' => $line, 'message' => 'Ngày báo cáo không hợp lệ.'];

                continue;
            }

            $currency = strtoupper(trim((string) ($record['currency'] ?? '')) ?: $defaultCurrency);

            if (! app(CurrencyConverter::class)->hasRate($currency)) {
                $stats['missing_rate']++;
                $stats['errors'][] = ['line' => $line, 'message' => "Chưa có tỷ giá {$currency}."];
                $accountErrors[$account->id] = "Chưa có tỷ giá {$currency}.";
            }

            $existed = AdCost::withTrashed()
                ->where('google_ads_campaign_id', $campaign->id)
                ->whereDate('period_date', $date->toDateString())
                ->exists();
            $outcome = $this->upsertCost($campaign, $record, $date, $defaultCurrency);

            if ($outcome === 'saved') {
                $stats['costs']++;

                if ($existed) {
                    $stats['duplicates']++;
                } else {
                    $stats['valid']++;
                }

                if (! $campaign->store_id) {
                    $stats['skipped_unmapped']++;
                }
            } else {
                $stats['invalid']++;
                $stats['errors'][] = [
                    'line' => $line,
                    'message' => $outcome === 'closed' ? 'Tháng chi phí đã chốt.' : 'Bỏ qua chi phí bằng 0.',
                ];
            }
        }

        if ($headerMap === null) {
            throw new \RuntimeException('Không tìm thấy cột Chiến dịch trong file. Dùng báo cáo chiến dịch Google Ads (.xlsx).');
        }

        foreach ($touchedAccounts as $account) {
            $account->forceFill([
                'last_synced_at' => now(),
                'last_sync_error' => $accountErrors[$account->id] ?? null,
            ])->save();
        }

        return $stats;
    }

    /**
     * @param  array<string, int>  $headerMap
     * @param  list<string|null>  $row
     * @return array<string, string>
     */
    private function rowToRecord(array $headerMap, array $row): array
    {
        $record = [];

        foreach ($headerMap as $field => $index) {
            $record[$field] = trim((string) ($row[$index] ?? ''));
        }

        return $record;
    }

    /**
     * @param  array<string, string>  $record
     * @param  array{accounts: int, campaigns: int, costs: int, skipped_unmapped: int, skipped_invalid: int, skipped_other_account: int}  $stats
     */
    private function resolveAccount(array $record, ?GoogleAdsAccount $preferred, array &$stats): ?GoogleAdsAccount
    {
        $customerId = $this->formatCustomerId($record['customer_id'] ?? '');

        if ($preferred && $this->allowedAccountIds === null) {
            if ($customerId && blank($preferred->customer_id)) {
                $preferred->forceFill(['customer_id' => $customerId])->save();
            }

            return $preferred;
        }

        if ($customerId) {
            $digits = preg_replace('/\D+/', '', $customerId) ?: '';
            $existing = GoogleAdsAccount::query()
                ->whereRaw("replace(coalesce(customer_id, ''), '-', '') = ?", [$digits])
                ->first();

            if ($existing && $this->isAllowed($existing)) {
                return $existing;
            }

            if ($existing && ! $this->isAllowed($existing)) {
                return null;
            }

            if (! $this->createMissingAccounts || $this->allowedAccountIds !== null) {
                return null;
            }

            $stats['accounts']++;

            return GoogleAdsAccount::query()->create([
                'name' => ($record['account_name'] ?? '') !== ''
                    ? $record['account_name']
                    : 'Google Ads '.$customerId,
                'customer_id' => $customerId,
                'is_active' => true,
            ]);
        }

        if ($preferred && $this->isAllowed($preferred)) {
            return $preferred;
        }

        if ($this->allowedAccountIds !== null) {
            if (count($this->allowedAccountIds) === 1) {
                return GoogleAdsAccount::query()->find($this->allowedAccountIds[0]);
            }

            return null;
        }

        if (! $this->createMissingAccounts) {
            return null;
        }

        $fallback = GoogleAdsAccount::query()->where('is_active', true)->orderBy('id')->first()
            ?? GoogleAdsAccount::query()->orderBy('id')->first();

        if ($fallback) {
            return $fallback;
        }

        $stats['accounts']++;

        return GoogleAdsAccount::query()->create([
            'name' => ($record['account_name'] ?? '') !== '' ? $record['account_name'] : 'Google Ads',
            'is_active' => true,
        ]);
    }

    private function isAllowed(GoogleAdsAccount $account): bool
    {
        return $this->allowedAccountIds === null
            || in_array($account->id, $this->allowedAccountIds, true);
    }

    /**
     * @param  Collection<int, Store>  $stores
     * @param  array<string, string>  $record
     * @param  array{accounts: int, campaigns: int, costs: int, skipped_unmapped: int, skipped_invalid: int}  $stats
     */
    private function upsertCampaign(
        GoogleAdsAccount $account,
        array $record,
        $stores,
        bool $autoMatchStore,
        array &$stats,
    ): GoogleAdsCampaign {
        $externalId = trim((string) ($record['campaign_id'] ?? ''));
        $name = trim((string) $record['campaign']);
        $status = $this->normalizeStatus((string) ($record['status'] ?? 'enabled'));

        $query = GoogleAdsCampaign::query()->where('google_ads_account_id', $account->id);

        if ($externalId !== '') {
            $campaign = (clone $query)->where('external_campaign_id', $externalId)->first();
        } else {
            $campaign = (clone $query)->where('name', $name)->whereNull('external_campaign_id')->first();
        }

        if (! $campaign) {
            $campaign = new GoogleAdsCampaign([
                'google_ads_account_id' => $account->id,
                'allocation_percent' => 100,
            ]);
            $stats['campaigns']++;
        }

        $storeId = $campaign->store_id;

        if (! $storeId && $autoMatchStore) {
            $storeId = $this->matchStore($name, $stores)?->id;
        }

        $currency = strtoupper(trim((string) ($record['currency'] ?? '')) ?: 'USD');

        $campaign->fill([
            'external_campaign_id' => $externalId !== '' ? $externalId : $campaign->external_campaign_id,
            'name' => $name,
            'status' => $status,
            'store_id' => $storeId,
        ]);
        app(GoogleAdsCampaignWriter::class)->fillBudget(
            $campaign,
            app(GoogleAdsCampaignWriter::class)->budgetAmountFromPayload($record),
            $currency,
        );
        $campaign->save();

        return $campaign;
    }

    /**
     * @param  array<string, string>  $record
     */
    private function upsertCost(GoogleAdsCampaign $campaign, array $record, Carbon $date, string $defaultCurrency): string
    {
        $cost = $this->parseNumber($record['cost'] ?? '0');
        $impressions = (int) round($this->parseNumber($record['impressions'] ?? '0'));
        $clicks = (int) round($this->parseNumber($record['clicks'] ?? '0'));
        $conversions = (int) round($this->parseNumber($record['conversions'] ?? '0'));
        $conversionValue = $this->parseNumber($record['conversion_value'] ?? '0');
        $currency = strtoupper(trim((string) ($record['currency'] ?? '')) ?: $defaultCurrency);
        $excelCpc = $this->optionalNumber($record['avg_cpc'] ?? null);

        $attributes = [
            'store_id' => $campaign->store_id,
            'source' => AdCostSource::GoogleAds,
            'cost' => $cost,
            'currency' => $currency,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'conversions' => $conversions,
            'conversion_value' => $conversionValue,
            'avg_cpc' => $excelCpc,
        ];

        return $this->archive->importCost($campaign->id, $date->toDateString(), $attributes);
    }

    /**
     * @param  Collection<int, Store>  $stores
     */
    private function matchStore(string $campaignName, $stores): ?Store
    {
        $haystack = mb_strtolower($campaignName);
        $best = null;
        $bestLength = 0;

        foreach ($stores as $store) {
            $needle = mb_strtolower($store->name);

            if (mb_strlen($needle) < 3) {
                continue;
            }

            if (str_contains($haystack, $needle) && mb_strlen($store->name) > $bestLength) {
                $best = $store;
                $bestLength = mb_strlen($store->name);
            }
        }

        return $best;
    }

    /**
     * @param  list<string|null>  $row
     * @return array<string, int>
     */
    private function mapHeaders(array $row): array
    {
        $aliases = [
            'campaign' => 'campaign',
            'campaign name' => 'campaign',
            'chien dich' => 'campaign',
            'ten chien dich' => 'campaign',
            'campaign id' => 'campaign_id',
            'ma chien dich' => 'campaign_id',
            'day' => 'date',
            'date' => 'date',
            'ngay' => 'date',
            'cost' => 'cost',
            'chi phi' => 'cost',
            'impressions' => 'impressions',
            'impr.' => 'impressions',
            'impr' => 'impressions',
            'so lan hien thi' => 'impressions',
            'so luot hien thi' => 'impressions',
            'clicks' => 'clicks',
            'so lan nhap' => 'clicks',
            'luot nhap' => 'clicks',
            'cpc tr.binh' => 'avg_cpc',
            'cpc tr binh' => 'avg_cpc',
            'cpc trung binh' => 'avg_cpc',
            'avg. cpc' => 'avg_cpc',
            'avg cpc' => 'avg_cpc',
            'average cpc' => 'avg_cpc',
            'ctr' => 'ctr',
            'ma don vi tien te' => 'currency',
            'trang thai chien dich' => 'status',
            'conversions' => 'conversions',
            'conv.' => 'conversions',
            'conv' => 'conversions',
            'so luot chuyen doi' => 'conversions',
            'conv. value' => 'conversion_value',
            'conversion value' => 'conversion_value',
            'gia tri chuyen doi' => 'conversion_value',
            'currency code' => 'currency',
            'currency' => 'currency',
            'tien te' => 'currency',
            'customer id' => 'customer_id',
            'account' => 'account_name',
            'account name' => 'account_name',
            'campaign status' => 'status',
            'campaign state' => 'status',
            'trang thai' => 'status',
            'budget' => 'budget',
            'ngan sach' => 'budget',
            'ngan sach ngay' => 'budget',
            'daily budget' => 'budget',
            'budget (daily)' => 'budget',
        ];

        $map = [];

        foreach ($row as $index => $header) {
            if ($index === 0) {
                $header = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header) ?? $header;
            }

            $folded = $this->fold((string) $header);

            if ($folded === '' || ! isset($aliases[$folded])) {
                continue;
            }

            $field = $aliases[$folded];

            if (! isset($map[$field])) {
                $map[$field] = $index;
            }
        }

        return $map;
    }

    /**
     * @return list<list<string>>
     */
    private function readRows(string $path): array
    {
        if ($this->isSpreadsheet($path)) {
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = [];

            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $this->spreadsheetRow($sheet, $row->getRowIndex());
            }

            $spreadsheet->disconnectWorksheets();

            return $rows;
        }

        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new \RuntimeException('Không đọc được tệp báo cáo Google Ads.');
        }

        $delimiter = $this->detectDelimiter($path);
        $rows = [];

        try {
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                if ($row === [null] || $row === false) {
                    continue;
                }

                $rows[] = array_map(fn ($value) => trim((string) $value), $row);
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function spreadsheetRow(Worksheet $sheet, int $rowIndex): array
    {
        $highest = max(1, Coordinate::columnIndexFromString($sheet->getHighestDataColumn($rowIndex)));
        $values = [];

        for ($col = 1; $col <= $highest; $col++) {
            $cell = $sheet->getCell([$col, $rowIndex]);

            if (ExcelDate::isDateTime($cell) && is_numeric($cell->getValue())) {
                $values[] = ExcelDate::excelToDateTimeObject((float) $cell->getValue())->format('d/m/Y');

                continue;
            }

            $value = $cell->getCalculatedValue();
            $values[] = is_numeric($value) ? (string) $value : trim((string) $value);
        }

        return $values;
    }

    private function isSpreadsheet(string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (in_array($extension, ['xlsx', 'xls', 'ods'], true)) {
            return true;
        }

        $header = (string) file_get_contents($path, false, null, 0, 4);

        return in_array($header, ["PK\x03\x04", "\xD0\xCF\x11\xE0"], true);
    }

    /**
     * @param  list<string|null>  $row
     */
    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string|null>  $row
     */
    private function parseReportPeriod(array $row): ?Carbon
    {
        $text = trim(implode(' ', array_map(fn ($value) => (string) $value, $row)));

        if (preg_match('/(\d{1,2})\s*tháng\s*(\d{1,2}),?\s*(\d{4})/u', $text, $matches)) {
            return Carbon::createFromDate((int) $matches[3], (int) $matches[2], (int) $matches[1])?->startOfDay();
        }

        if (preg_match('/(\d{4}-\d{2}-\d{2})/', $text, $matches)) {
            return $this->parseDate($matches[1]);
        }

        $first = explode(' - ', $text)[0] ?? $text;

        return $this->parseDate(trim($first));
    }

    private function detectDelimiter(string $path): string
    {
        $sample = (string) file_get_contents($path, false, null, 0, 4096);
        $firstLine = strtok($sample, "\n") ?: $sample;

        return substr_count($firstLine, "\t") > substr_count($firstLine, ',') ? "\t" : ',';
    }

    private function fold(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = str_replace(['*', '"'], '', $value);
        $map = [
            'á' => 'a', 'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a',
            'ă' => 'a', 'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
            'â' => 'a', 'ấ' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
            'é' => 'e', 'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
            'ê' => 'e', 'ế' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
            'í' => 'i', 'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o',
            'ô' => 'o', 'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
            'ơ' => 'o', 'ớ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
            'ư' => 'u', 'ứ' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
            'ý' => 'y', 'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
            'đ' => 'd',
        ];
        $value = strtr($value, $map);
        $value = preg_replace('/[^a-z0-9.]+/', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }

    private function optionalNumber(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || $trimmed === '--' || $trimmed === '-') {
            return null;
        }

        return $this->parseNumber($trimmed);
    }

    private function parseNumber(string $value): float
    {
        $value = trim($value);

        if ($value === '' || $value === '--' || $value === '-') {
            return 0;
        }

        $value = str_replace(['$', '€', '£', '₫', ' '], '', $value);

        if (preg_match('/^\d{1,3}(\.\d{3})+,\d+$/', $value)) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } else {
            $value = str_replace(',', '', $value);
        }

        return (float) $value;
    }

    private function parseDate(string $value): ?Carbon
    {
        $value = trim($value);

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'Y/m/d', 'j/n/Y', 'M j, Y', 'j M Y'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $value);

            if ($parsed instanceof DateTimeImmutable) {
                $errors = DateTimeImmutable::getLastErrors();

                if ($errors === false || (($errors['warning_count'] ?? 0) === 0 && ($errors['error_count'] ?? 0) === 0)) {
                    return Carbon::parse($parsed->format('Y-m-d'))->startOfDay();
                }
            }
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatCustomerId(string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', $value) ?: '';

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 10) {
            return substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6);
        }

        return $digits;
    }

    private function normalizeStatus(string $value): string
    {
        $folded = $this->fold($value);

        return match (true) {
            str_contains($folded, 'pause'), str_contains($folded, 'tam dung') => 'paused',
            str_contains($folded, 'remove'), str_contains($folded, 'xoa') => 'removed',
            str_contains($folded, 'dang bat'), str_contains($folded, 'enabled') => 'enabled',
            default => 'enabled',
        };
    }

    private function isSummaryRow(string $campaign): bool
    {
        $folded = $this->fold($campaign);

        return $folded === ''
            || $folded === '--'
            || str_starts_with($folded, 'total')
            || str_starts_with($folded, 'tong');
    }
}
