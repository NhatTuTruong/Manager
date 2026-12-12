<?php

namespace App\Services;

use App\Enums\CommissionStatus;
use App\Models\Commission;
use App\Support\StoreLookup;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CommissionCsvService
{
    /**
     * @return list<string>
     */
    public function headers(): array
    {
        return ['Store', 'Ngày phát sinh', 'Số tiền', 'Tiền tệ', 'Trạng thái', 'Mã đơn', 'Số lượng đơn', 'Ghi chú'];
    }

    public function downloadSample(): StreamedResponse
    {
        $headers = $this->headers();

        return response()->streamDownload(function () use ($headers): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            fputcsv($out, [
                'Store Demo',
                now()->format('d/m/Y'),
                '90.00',
                'USD',
                'Đã duyệt',
                'DEMO-SAMPLE-001, DEMO-SAMPLE-002',
                '2',
                'Dòng mẫu hoa hồng',
            ]);
            fclose($out);
        }, 'mau-hoa-hong.csv');
    }

    /**
     * @return array{imported: int, skipped: int, errors: list<array{line: int, message: string}>, rows: int, valid: int, invalid: int, duplicates: int}
     */
    public function importUploaded(mixed $file): array
    {
        return $this->importFromPath(app(TabularImport::class)->resolvePath($file));
    }

    /**
     * @return array{imported: int, skipped: int, errors: list<array{line: int, message: string}>, rows: int, valid: int, invalid: int, duplicates: int, blocked?: bool, note?: string}
     */
    public function importFromPath(string $path): array
    {
        $rows = app(TabularImport::class)->read($path);
        $header = array_shift($rows) ?: [];
        $map = $this->mapHeaders($header);

        if (! isset($map['store']) || ! isset($map['amount'])) {
            throw new \RuntimeException('File hoa hồng cần cột Store và Số tiền. Tải file mẫu để xem định dạng.');
        }

        $imported = 0;
        $skipped = 0;
        $duplicates = 0;
        $rowCount = 0;
        $errors = [];
        $blocked = false;
        $pending = [];
        $months = app(FinanceMonthService::class);

        foreach ($rows as $index => $row) {
            $line = $index + 2;

            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $rowCount++;

            $storeName = $this->cell($row, $map, 'store');
            $amount = $this->parseNumber($this->cell($row, $map, 'amount'));
            $occurredRaw = $this->cell($row, $map, 'occurred_on');
            $date = $occurredRaw === '' ? now()->startOfDay() : app(TabularImport::class)->parseDate($occurredRaw);

            if ($storeName === '') {
                $skipped++;
                $errors[] = ['line' => $line, 'message' => 'Thiếu tên Store.'];

                continue;
            }

            if ($amount <= 0) {
                $skipped++;
                $errors[] = ['line' => $line, 'message' => 'Số tiền không hợp lệ.'];

                continue;
            }

            if ($occurredRaw !== '' && $date === null) {
                $skipped++;
                $errors[] = ['line' => $line, 'message' => 'Ngày phát sinh không hợp lệ. Dùng định dạng ngày/tháng/năm (vd: 03/12/2026).'];

                continue;
            }

            $closedMonth = $months->firstClosed([$date->format('Y-m')]);

            if ($closedMonth !== null) {
                $skipped++;
                $errors[] = ['line' => $line, 'message' => $months->importClosedMessage($closedMonth)];
                $blocked = true;

                continue;
            }

            $store = StoreLookup::find($storeName);

            if (! $store) {
                $skipped++;
                $errors[] = ['line' => $line, 'message' => 'Không tìm thấy Store "'.$storeName.'".'];

                continue;
            }

            $status = $this->parseStatus($this->cell($row, $map, 'status'));

            if (is_string($status)) {
                $skipped++;
                $errors[] = ['line' => $line, 'message' => $status];

                continue;
            }

            $codes = Commission::normalizeOrderReferences($this->cell($row, $map, 'order_reference'));
            $orderCount = $this->parseInteger($this->cell($row, $map, 'order_count'));
            $attributes = [
                'occurred_on' => $date->toDateString(),
                'amount' => $amount,
                'currency' => $this->parseCurrency($this->cell($row, $map, 'currency')),
                'status' => $status,
                'order_count' => $orderCount ?? ($codes === [] ? null : count($codes)),
                'notes' => $this->nullable($this->cell($row, $map, 'notes')),
            ];

            $existing = $this->findExisting($store->id, $codes);
            $lockedExisting = $months->firstClosed($this->existingCommissionMonths($existing));

            if ($lockedExisting !== null) {
                $skipped++;
                $errors[] = ['line' => $line, 'message' => $months->importClosedMessage($lockedExisting)];
                $blocked = true;

                continue;
            }

            $pending[] = [
                'existing' => $existing,
                'store_id' => $store->id,
                'codes' => $codes,
                'attributes' => $attributes,
            ];
        }

        if ($blocked) {
            return $months->blockedImportResult($rowCount, $errors);
        }

        foreach ($pending as $item) {
            $existing = $item['existing'] ?? $this->findExisting($item['store_id'], $item['codes']);

            if ($existing) {
                $duplicates++;
                $existing->fill($item['attributes'])->save();
            } else {
                Commission::query()->create([
                    'store_id' => $item['store_id'],
                    'order_reference' => $item['codes'] === [] ? null : $item['codes'],
                    ...$item['attributes'],
                ]);
            }

            $imported++;
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
            'rows' => $rowCount,
            'valid' => $imported - $duplicates,
            'invalid' => count($errors),
            'duplicates' => $duplicates,
        ];
    }

    /**
     * @param  list<string|null>  $header
     * @return array<string, int>
     */
    private function mapHeaders(array $header): array
    {
        $aliases = [
            'store' => 'store',
            'ten store' => 'store',
            'store name' => 'store',
            'ma don hang' => 'order_reference',
            'occurred_on' => 'occurred_on',
            'occurred on' => 'occurred_on',
            'ngay phat sinh' => 'occurred_on',
            'ngay' => 'occurred_on',
            'date' => 'occurred_on',
            'amount' => 'amount',
            'so tien' => 'amount',
            'currency' => 'currency',
            'tien te' => 'currency',
            'status' => 'status',
            'trang thai' => 'status',
            'order_reference' => 'order_reference',
            'order reference' => 'order_reference',
            'ma don' => 'order_reference',
            'order_count' => 'order_count',
            'order count' => 'order_count',
            'so luong don' => 'order_count',
            'so luong don hang' => 'order_count',
            'so don' => 'order_count',
            'notes' => 'notes',
            'ghi chu' => 'notes',
        ];

        $map = [];

        foreach ($header as $index => $label) {
            $folded = $this->fold((string) $label);

            if (isset($aliases[$folded]) && ! isset($map[$aliases[$folded]])) {
                $map[$aliases[$folded]] = $index;
            }
        }

        return $map;
    }

    /**
     * @return CommissionStatus|string Error message when invalid
     */
    private function parseStatus(string $value): CommissionStatus|string
    {
        $folded = $this->fold($value);

        if ($folded === '') {
            return CommissionStatus::Pending;
        }

        if (in_array($folded, ['paid', 'da thanh toan'], true)) {
            return 'Không thể nhập hoa hồng với trạng thái Đã thanh toán.';
        }

        $aliases = [
            'pending' => CommissionStatus::Pending,
            'cho duyet' => CommissionStatus::Pending,
            'approved' => CommissionStatus::Approved,
            'da duyet' => CommissionStatus::Approved,
            'processing' => CommissionStatus::Processing,
            'dang xu ly' => CommissionStatus::Processing,
            'rejected' => CommissionStatus::Rejected,
            'tu choi' => CommissionStatus::Rejected,
            'bi tu choi' => CommissionStatus::Rejected,
        ];

        if (isset($aliases[$folded])) {
            return $aliases[$folded];
        }

        $fromValue = CommissionStatus::tryFrom(strtolower(trim($value)));

        if ($fromValue instanceof CommissionStatus) {
            return $fromValue === CommissionStatus::Paid
                ? 'Không thể nhập hoa hồng với trạng thái Đã thanh toán.'
                : $fromValue;
        }

        return 'Trạng thái "'.$value.'" không hợp lệ. Dùng: Chờ duyệt, Đã duyệt, Đang xử lý, Bị từ chối.';
    }

    private function parseCurrency(string $value): string
    {
        $currency = strtoupper(trim($value));

        return $currency === '' ? 'USD' : $currency;
    }

    /**
     * @return list<string>
     */
    private function existingCommissionMonths(?Commission $existing): array
    {
        if (! $existing) {
            return [];
        }

        $months = [];

        if ($existing->occurred_on) {
            $months[] = $existing->occurred_on->format('Y-m');
        }

        if (filled($existing->period_month)) {
            $months[] = substr((string) $existing->period_month, 0, 7);
        }

        return $months;
    }

    /**
     * @param  list<string>  $codes
     */
    private function findExisting(int $storeId, array $codes): ?Commission
    {
        if ($codes === []) {
            return null;
        }

        $encoded = json_encode(array_values($codes));

        $match = Commission::query()
            ->where('store_id', $storeId)
            ->where('order_reference', $encoded)
            ->first();

        if ($match || count($codes) !== 1) {
            return $match;
        }

        return Commission::query()
            ->where('store_id', $storeId)
            ->whereOrderReference($codes[0])
            ->first();
    }

    private function parseInteger(string $value): ?int
    {
        $value = trim(str_replace([' ', ','], '', $value));

        if ($value === '' || ! ctype_digit($value)) {
            return null;
        }

        return (int) $value;
    }

    private function parseNumber(string $value): float
    {
        $value = trim(str_replace(['$', '€', '£', '₫', ' '], '', $value));

        if ($value === '' || $value === '--') {
            return 0;
        }

        if (preg_match('/^\d{1,3}(\.\d{3})+,\d+$/', $value)) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } else {
            $value = str_replace(',', '', $value);
        }

        return (float) $value;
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
     * @param  array<string, int>  $map
     */
    private function cell(array $row, array $map, string $key): string
    {
        if (! isset($map[$key])) {
            return '';
        }

        return trim(str_replace("\u{00A0}", ' ', (string) ($row[$map[$key]] ?? '')));
    }

    private function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function fold(string $value): string
    {
        $value = mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value));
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

        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtr($value, $map)) ?? $value);
    }
}
