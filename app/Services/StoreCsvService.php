<?php

namespace App\Services;

use App\Enums\ContactType;
use App\Enums\PaymentMethod;
use App\Enums\StoreStatus;
use App\Models\AffiliateNetwork;
use App\Models\Store;
use App\Models\StoreAssignment;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StoreCsvService
{
    /**
     * @return array<int, string>
     */
    public function headers(): array
    {
        return [
            'Tên Store',
            'Website chính thức',
            'Website coupon',
            'URL coupon',
            'Affiliate Link',
            'Mạng lưới Affiliate',
            'Link đăng nhập',
            'Email đăng nhập',
            'Email đối tác',
            'Ngày đăng ký',
            'Ngày chạy Ads',
            'Tài khoản đăng nhập',
            'Mật khẩu',
            'Tỷ lệ hoa hồng',
            'Số ngày thanh toán',
            'Tiền tệ',
            'Phương thức thanh toán',
            'Email thanh toán',
            'Trạng thái',
            'Ngày thanh toán dự kiến',
            'Ghi chú',
        ];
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
                'https://Project Demo.example',
                'https://coupon.Project Demo.example',
                'https://Project Demo.example/coupon/AFF',
                'https://go.example/Project Demo',
                'Amazon Associates',
                'https://app.example/login',
                'login@example.com',
                'partner@example.com, finance@example.com',
                now()->subMonths(6)->format('d/m/Y'),
                now()->subMonths(5)->format('d/m/Y'),
                'Project Demo',
                '',
                '8',
                '30',
                'USD',
                'PayPal',
                'paypal@example.com',
                'Đang hoạt động',
                now()->addDays(30)->format('d/m/Y'),
                'Dòng mẫu Store',
            ]);
            fclose($out);
        }, 'mau-store.csv');
    }

    /**
     * @return array{imported: int, errors: list<array{line: int, message: string}>, rows: int, valid: int, invalid: int, duplicates: int}
     */
    public function importFromPath(string $absolutePath): array
    {
        $rows = app(TabularImport::class)->read($absolutePath);
        $header = array_shift($rows) ?: [];
        $map = $this->mapHeaders($header);

        if (! isset($map['name'])) {
            throw new \RuntimeException('File Store cần cột Tên Store. Tải file mẫu để xem định dạng.');
        }

        $imported = 0;
        $duplicates = 0;
        $rowCount = 0;
        $errors = [];
        $seenNames = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;

            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $rowCount++;

            $name = $this->cell($row, $map, 'name');

            if ($name === '') {
                $errors[] = ['line' => $line, 'message' => 'Thiếu Tên Store.'];

                continue;
            }

            $folded = mb_strtolower($name);

            if (isset($seenNames[$folded]) || Store::nameIsTaken($name)) {
                $duplicates++;

                continue;
            }

            $website = $this->nullable($this->cell($row, $map, 'website'));
            $couponWebsite = $this->nullable($this->cell($row, $map, 'coupon_website'));
            $couponUrl = $this->nullable($this->cell($row, $map, 'coupon_url'));
            $affiliateLink = $this->nullable($this->cell($row, $map, 'affiliate_link'));
            $loginUrl = $this->nullable($this->cell($row, $map, 'login_url'));
            $loginEmail = $this->nullable($this->cell($row, $map, 'login_email'));
            $registrationEmail = $this->nullable($this->cell($row, $map, 'registration_email'));
            $paymentEmail = $this->nullable($this->cell($row, $map, 'payment_email'));

            $urlError = $this->firstInvalidUrl([
                'Website chính thức' => $website,
                'Website coupon' => $couponWebsite,
                'URL coupon' => $couponUrl,
                'Affiliate Link' => $affiliateLink,
                'Link đăng nhập' => $loginUrl,
            ]);

            if ($urlError !== null) {
                $errors[] = ['line' => $line, 'message' => $urlError];

                continue;
            }

            $partnerEmails = $this->partnerEmails($registrationEmail);
            $emailError = $this->firstInvalidEmail([
                'Email đăng nhập' => $loginEmail,
                'Email thanh toán' => $paymentEmail,
            ]);

            foreach ($partnerEmails as $partnerEmail) {
                if (filter_var($partnerEmail, FILTER_VALIDATE_EMAIL) === false) {
                    $emailError = 'Email đối tác không hợp lệ.';

                    break;
                }
            }

            if ($emailError !== null) {
                $errors[] = ['line' => $line, 'message' => $emailError];

                continue;
            }

            $dateError = $this->firstInvalidDate($row, $map, [
                'registered_at' => 'Ngày đăng ký',
                'ads_started_at' => 'Ngày chạy Ads',
                'next_payment_date' => 'Ngày thanh toán dự kiến',
            ]);

            if ($dateError !== null) {
                $errors[] = ['line' => $line, 'message' => $dateError];

                continue;
            }

            $networkName = $this->cell($row, $map, 'network');
            $networkId = null;

            if ($networkName !== '') {
                $networkId = AffiliateNetwork::query()->firstOrCreate(
                    ['name' => $networkName],
                    ['is_active' => true],
                )->id;
            }

            $rate = $this->cell($row, $map, 'commission_rate');
            $term = $this->cell($row, $map, 'payment_term_days');
            $password = $this->cell($row, $map, 'login_password');
            $method = $this->parsePaymentMethod($this->cell($row, $map, 'payment_method'));
            $tabular = app(TabularImport::class);

            $attributes = [
                'website' => $website,
                'coupon_website' => $couponWebsite,
                'coupon_url' => $couponUrl,
                'affiliate_link' => $affiliateLink,
                'login_url' => $loginUrl,
                'affiliate_network_id' => $networkId,
                'registration_email' => $partnerEmails[0] ?? null,
                'registered_at' => $tabular->parseDate($this->cell($row, $map, 'registered_at'))?->toDateString(),
                'ads_started_at' => $tabular->parseDate($this->cell($row, $map, 'ads_started_at'))?->toDateString(),
                'login_email' => $loginEmail,
                'login_username' => $this->nullable($this->cell($row, $map, 'login_username')),
                'commission_rate' => $rate !== '' ? $rate : null,
                'payment_term_days' => $term !== '' ? $term : null,
                'currency' => strtoupper($this->cell($row, $map, 'currency') ?: 'USD'),
                'payment_method' => $method,
                'payment_email' => $method?->usesPayoutEmail() ? $paymentEmail : null,
                'status' => $this->parseStatus($this->cell($row, $map, 'status')),
                'next_payment_date' => $tabular->parseDate($this->cell($row, $map, 'next_payment_date'))?->toDateString(),
                'notes' => $this->nullable($this->cell($row, $map, 'notes')),
            ];

            if ($password !== '') {
                $attributes['login_password'] = $password;
            }

            $store = Store::query()->create([
                'name' => $name,
                ...$attributes,
            ]);

            $seenNames[$folded] = true;

            StoreAssignment::assignToCurrentUser($store);

            foreach ($partnerEmails as $partnerEmail) {
                $store->contacts()->create([
                    'type' => ContactType::PaymentSupport,
                    'name' => $store->name.' Support',
                    'email' => $partnerEmail,
                ]);
            }

            $imported++;
        }

        return [
            'imported' => $imported,
            'errors' => $errors,
            'rows' => $rowCount,
            'valid' => $imported,
            'invalid' => count($errors),
            'duplicates' => $duplicates,
        ];
    }

    /**
     * @return array{imported: int, errors: list<array{line: int, message: string}>, rows: int, valid: int, invalid: int, duplicates: int}
     */
    public function importUploaded(mixed $file): array
    {
        return $this->importFromPath(app(TabularImport::class)->resolvePath($file));
    }

    /**
     * @param  list<string|null>  $header
     * @return array<string, int>
     */
    private function mapHeaders(array $header): array
    {
        $aliases = [
            'name' => 'name',
            'ten store' => 'name',
            'store' => 'name',
            'website' => 'website',
            'website chinh thuc' => 'website',
            'dia chi website' => 'website',
            'coupon website' => 'coupon_website',
            'website coupon' => 'coupon_website',
            'coupon url' => 'coupon_url',
            'url coupon' => 'coupon_url',
            'link coupon' => 'coupon_url',
            'affiliate link' => 'affiliate_link',
            'link affiliate' => 'affiliate_link',
            'network' => 'network',
            'mang luoi' => 'network',
            'mang luoi affiliate' => 'network',
            'login url' => 'login_url',
            'link dang nhap' => 'login_url',
            'link dang nhap vao san' => 'login_url',
            'registration email' => 'registration_email',
            'gmail dang ky' => 'registration_email',
            'email doi tac' => 'registration_email',
            'registered at' => 'registered_at',
            'ngay dang ky' => 'registered_at',
            'ads started at' => 'ads_started_at',
            'ngay chay ads' => 'ads_started_at',
            'login email' => 'login_email',
            'email dang nhap' => 'login_email',
            'login username' => 'login_username',
            'tai khoan dang nhap' => 'login_username',
            'login password' => 'login_password',
            'mat khau' => 'login_password',
            'password' => 'login_password',
            'commission rate' => 'commission_rate',
            'ty le hoa hong' => 'commission_rate',
            'payment term days' => 'payment_term_days',
            'so ngay thanh toan' => 'payment_term_days',
            'currency' => 'currency',
            'tien te' => 'currency',
            'payment method' => 'payment_method',
            'phuong thuc thanh toan' => 'payment_method',
            'payment email' => 'payment_email',
            'email thanh toan' => 'payment_email',
            'email nhan thanh toan' => 'payment_email',
            'status' => 'status',
            'trang thai' => 'status',
            'next payment date' => 'next_payment_date',
            'ngay thanh toan du kien' => 'next_payment_date',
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
     * @param  array<string, string|null>  $values
     */
    private function firstInvalidUrl(array $values): ?string
    {
        foreach ($values as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if (filter_var($value, FILTER_VALIDATE_URL) === false) {
                return "{$label} không hợp lệ.";
            }
        }

        return null;
    }

    /**
     * @param  array<string, string|null>  $values
     */
    /**
     * @return list<string>
     */
    private function partnerEmails(?string $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $emails = [];

        foreach (preg_split('/\s*,\s*/', $value) ?: [] as $part) {
            $part = trim($part);

            if ($part === '' || in_array($part, $emails, true)) {
                continue;
            }

            $emails[] = $part;
        }

        return $emails;
    }

    private function firstInvalidEmail(array $values): ?string
    {
        foreach ($values as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                return "{$label} không hợp lệ.";
            }
        }

        return null;
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $map
     * @param  array<string, string>  $fields
     */
    private function firstInvalidDate(array $row, array $map, array $fields): ?string
    {
        $tabular = app(TabularImport::class);

        foreach ($fields as $key => $label) {
            $raw = $this->cell($row, $map, $key);

            if ($raw === '') {
                continue;
            }

            if ($tabular->parseDate($raw) === null) {
                return "{$label} không hợp lệ.";
            }
        }

        return null;
    }

    private function parseStatus(string $value): StoreStatus
    {
        $folded = $this->fold($value);

        if ($folded === '') {
            return StoreStatus::Active;
        }

        foreach (StoreStatus::cases() as $status) {
            if ($folded === $this->fold($status->value) || $folded === $this->fold($status->getLabel())) {
                return $status;
            }
        }

        return match ($folded) {
            'dang thu nghiem' => StoreStatus::Testing,
            'chua chay ads', 'chua ads' => StoreStatus::NoAds,
            'dang day manh', 'day manh' => StoreStatus::Scaling,
            'khong hieu qua', 'da dong', 'da ngung hop tac', 'ngung' => StoreStatus::Inactive,
            'bi khoa', 'khoa' => StoreStatus::Locked,
            default => StoreStatus::tryFrom(str_replace(' ', '_', $folded)) ?? StoreStatus::Active,
        };
    }

    private function parsePaymentMethod(string $value): ?PaymentMethod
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
