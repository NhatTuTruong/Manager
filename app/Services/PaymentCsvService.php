<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Support\StoreLookup;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentCsvService
{
    /**
     * @return list<string>
     */
    public function headers(): array
    {
        return ['Store', 'Ngày nhận', 'Số tiền', 'Tiền tệ', 'Phương thức', 'Mã giao dịch', 'Ghi chú'];
    }

    public function downloadSample(): StreamedResponse
    {
        $headers = $this->headers();

        return response()->streamDownload(function () use ($headers): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            fputcsv($out, [
                'Project Demo',
                now()->format('d/m/Y'),
                '150.00',
                'USD',
                'PayPal',
                'PAY-SAMPLE-001',
                'Dòng mẫu thanh toán',
            ]);
            fclose($out);
        }, 'mau-thanh-toan.csv');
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
            throw new \RuntimeException('File thanh toán cần cột Store và Số tiền. Tải file mẫu để xem định dạng.');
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
            $paidRaw = $this->cell($row, $map, 'paid_on');
            $date = $paidRaw === '' ? now()->startOfDay() : app(TabularImport::class)->parseDate($paidRaw);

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

            if ($paidRaw !== '' && $date === null) {
                $skipped++;
                $errors[] = ['line' => $line, 'message' => 'Ngày nhận không hợp lệ.'];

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
                $errors[] = ['line' => $line, 'message' => "Không tìm thấy Store \"{$storeName}\"."];

                continue;
            }

            $reference = $this->cell($row, $map, 'reference');
            $attributes = [
                'paid_on' => $date->toDateString(),
                'amount' => $amount,
                'currency' => strtoupper($this->cell($row, $map, 'currency') ?: 'USD'),
                'method' => $this->parseMethod($this->cell($row, $map, 'method')),
                'notes' => $this->nullable($this->cell($row, $map, 'notes')),
            ];
            $existing = $reference !== ''
                ? Payment::query()->where('store_id', $store->id)->where('reference', $reference)->first()
                : null;
            $lockedExisting = $months->firstClosed($this->existingPaymentMonths($existing));

            if ($lockedExisting !== null) {
                $skipped++;
                $errors[] = ['line' => $line, 'message' => $months->importClosedMessage($lockedExisting)];
                $blocked = true;

                continue;
            }

            $pending[] = [
                'existing' => $existing,
                'store_id' => $store->id,
                'reference' => $reference,
                'attributes' => $attributes,
            ];
        }

        if ($blocked) {
            return $months->blockedImportResult($rowCount, $errors);
        }

        $seenReferences = [];

        foreach ($pending as $item) {
            if ($item['reference'] !== '') {
                $key = $item['store_id']."\0".$item['reference'];

                if ($item['existing'] !== null || isset($seenReferences[$key])) {
                    $duplicates++;
                }

                $seenReferences[$key] = true;
                Payment::query()->updateOrCreate(
                    ['store_id' => $item['store_id'], 'reference' => $item['reference']],
                    $item['attributes'],
                );
            } else {
                Payment::query()->create([
                    'store_id' => $item['store_id'],
                    'reference' => null,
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
            'paid_on' => 'paid_on',
            'paid on' => 'paid_on',
            'ngay nhan' => 'paid_on',
            'ngay' => 'paid_on',
            'date' => 'paid_on',
            'amount' => 'amount',
            'so tien' => 'amount',
            'currency' => 'currency',
            'tien te' => 'currency',
            'method' => 'method',
            'phuong thuc' => 'method',
            'reference' => 'reference',
            'ma giao dich' => 'reference',
            'ma tham chieu' => 'reference',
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
     * @return list<string>
     */
    private function existingPaymentMonths(?Payment $existing): array
    {
        if (! $existing) {
            return [];
        }

        $months = [];

        if ($existing->paid_on) {
            $months[] = $existing->paid_on->format('Y-m');
        }

        foreach ($existing->periods()->pluck('period_month') as $month) {
            if (filled($month)) {
                $months[] = substr((string) $month, 0, 7);
            }
        }

        return $months;
    }

    private function parseMethod(string $value): ?PaymentMethod
    {
        $folded = $this->fold($value);

        if ($folded === '') {
            return null;
        }

        return match (true) {
            str_contains($folded, 'paypal') => PaymentMethod::Paypal,
            str_contains($folded, 'wise') => PaymentMethod::Wise,
            str_contains($folded, 'payoneer') => PaymentMethod::Payoneer,
            str_contains($folded, 'bank'), str_contains($folded, 'ngan hang'), str_contains($folded, 'chuyen khoan') => PaymentMethod::Bank,
            default => PaymentMethod::tryFrom(strtolower(trim($value))) ?? PaymentMethod::Other,
        };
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
