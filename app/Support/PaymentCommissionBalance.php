<?php

namespace App\Support;

use App\Enums\CommissionStatus;
use App\Models\Commission;
use App\Models\Currency;
use App\Models\Payment;
use App\Services\CurrencyConverter;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PaymentCommissionBalance
{
    public static function remainingUsd(int $storeId, ?int $exceptPaymentId = null): float
    {
        $payments = Payment::query()->where('store_id', $storeId);

        if ($exceptPaymentId !== null) {
            $payments->whereKeyNot($exceptPaymentId);
        }

        return round(self::cumulativeUsd($storeId) - (float) $payments->sum('amount_usd'), 2);
    }

    public static function cumulativeUsd(int $storeId): float
    {
        return round((float) Commission::query()
            ->where('store_id', $storeId)
            ->where('status', '!=', CommissionStatus::Rejected)
            ->sum('amount_usd'), 2);
    }

    public static function periodHeaderText(?int $storeId, ?int $exceptPaymentId = null): string
    {
        if ($storeId === null || $storeId < 1) {
            return 'Chọn Store để xem hoa hồng lũy kế và còn phải nhận.';
        }

        $currency = Currency::codeFromStore($storeId);

        return 'Hoa hồng lũy kế: '.self::formatAmount(self::cumulativeInCurrency($storeId, $currency), $currency)
            .' · Tổng hoa hồng còn phải nhận: '.self::formatAmount(self::remainingInCurrency($storeId, $currency, $exceptPaymentId), $currency);
    }

    public static function exceeds(int $storeId, float $amount, string $currency = 'USD', ?int $exceptPaymentId = null): bool
    {
        $usd = app(CurrencyConverter::class)->toUsd($amount, $currency);

        return $usd > self::remainingUsd($storeId, $exceptPaymentId);
    }

    public static function approvedUsdForMonth(int $storeId, mixed $month, ?int $includePaymentId = null): float
    {
        if ($storeId < 1 || blank($month)) {
            return 0.0;
        }

        $start = Carbon::parse((string) $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return round((float) Commission::query()
            ->where('store_id', $storeId)
            ->where(function ($query) use ($includePaymentId): void {
                $query->where('status', CommissionStatus::Approved);

                if ($includePaymentId !== null) {
                    $query->orWhere(function ($query) use ($includePaymentId): void {
                        $query->where('payment_id', $includePaymentId)
                            ->where('status', CommissionStatus::Paid);
                    });
                }
            })
            ->whereDate('occurred_on', '>=', $start)
            ->whereDate('occurred_on', '<=', $end)
            ->sum('amount_usd'), 2);
    }

    public static function monthHelperText(?int $storeId, mixed $month, ?int $includePaymentId = null): ?string
    {
        if ($storeId === null || $storeId < 1) {
            return 'Chọn Store để xem hoa hồng đã duyệt của tháng.';
        }

        if (blank($month)) {
            return 'Chọn tháng để xem hoa hồng đã duyệt.';
        }

        $start = Carbon::parse((string) $month)->startOfMonth();
        $currency = Currency::codeFromStore($storeId);

        return 'Hoa hồng đã duyệt tháng '.$start->format('m/Y').': '.self::formatAmount(self::approvedInCurrency($storeId, $month, $currency, $includePaymentId), $currency);
    }

    public static function cumulativeInCurrency(int $storeId, string $currency): float
    {
        return self::sumCommissionAmounts(
            Commission::query()
                ->where('store_id', $storeId)
                ->where('status', '!=', CommissionStatus::Rejected),
            $currency,
        );
    }

    public static function remainingInCurrency(int $storeId, string $currency, ?int $exceptPaymentId = null): float
    {
        $payments = Payment::query()->where('store_id', $storeId);

        if ($exceptPaymentId !== null) {
            $payments->whereKeyNot($exceptPaymentId);
        }

        return round(self::cumulativeInCurrency($storeId, $currency) - self::sumPaymentAmounts($payments, $currency), 2);
    }

    public static function approvedInCurrency(int $storeId, mixed $month, string $currency, ?int $includePaymentId = null): float
    {
        if ($storeId < 1 || blank($month)) {
            return 0.0;
        }

        $start = Carbon::parse((string) $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return self::sumCommissionAmounts(
            Commission::query()
                ->where('store_id', $storeId)
                ->where(function ($query) use ($includePaymentId): void {
                    $query->where('status', CommissionStatus::Approved);

                    if ($includePaymentId !== null) {
                        $query->orWhere(function ($query) use ($includePaymentId): void {
                            $query->where('payment_id', $includePaymentId)
                                ->where('status', CommissionStatus::Paid);
                        });
                    }
                })
                ->whereDate('occurred_on', '>=', $start)
                ->whereDate('occurred_on', '<=', $end),
            $currency,
        );
    }

    public static function formatAmount(float $amount, string $currency): string
    {
        $code = strtoupper($currency);
        $formatted = $code === 'VND'
            ? number_format($amount, 0, ',', '.')
            : number_format($amount, in_array($code, ['JPY'], true) ? 0 : 2);

        $symbol = match ($code) {
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            'JPY', 'CNY' => '¥',
            'VND' => '₫',
            default => null,
        };

        if ($symbol === null) {
            return $formatted.' '.$code;
        }

        if ($code === 'VND') {
            return $formatted.' '.$symbol;
        }

        return $symbol.$formatted;
    }

    /**
     * @param  Builder<Commission>  $query
     */
    private static function sumCommissionAmounts(Builder $query, string $currency): float
    {
        $converter = app(CurrencyConverter::class);

        return round((float) $query->get(['amount', 'currency'])->sum(
            fn (Commission $commission): float => $converter->convert(
                (float) $commission->amount,
                (string) ($commission->currency ?: 'USD'),
                $currency,
            ),
        ), 2);
    }

    /**
     * @param  Builder<Payment>  $query
     */
    private static function sumPaymentAmounts(Builder $query, string $currency): float
    {
        $converter = app(CurrencyConverter::class);

        return round((float) $query->get(['amount', 'currency'])->sum(
            fn (Payment $payment): float => $converter->convert(
                (float) $payment->amount,
                (string) ($payment->currency ?: 'USD'),
                $currency,
            ),
        ), 2);
    }

    public static function helperText(?int $storeId, mixed $amount, ?string $currency, ?int $exceptPaymentId = null): ?string
    {
        if ($storeId === null || $storeId < 1) {
            return null;
        }

        $remaining = self::remainingUsd($storeId, $exceptPaymentId);
        $text = 'Hoa hồng còn lại: '.Money::usd($remaining).'.';

        if ($amount === null || $amount === '') {
            return $text;
        }

        if (self::exceeds($storeId, (float) $amount, $currency ?? 'USD', $exceptPaymentId)) {
            return $text.' Số tiền thanh toán lớn hơn hoa hồng còn lại — vẫn có thể lưu.';
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function notifyIfExceeded(array $data, ?int $exceptPaymentId = null, ?int $storeId = null): void
    {
        $storeId ??= (int) ($data['store_id'] ?? 0);
        $amount = $data['amount'] ?? null;

        if (($amount === null || $amount === '') && isset($data['periods']) && is_array($data['periods'])) {
            $amount = collect($data['periods'])->sum(fn (mixed $row): float => (float) (is_array($row) ? ($row['amount'] ?? 0) : 0));
        }

        if ($storeId < 1 || $amount === null || $amount === '') {
            return;
        }

        $currency = (string) ($data['currency'] ?? 'USD');

        if (! self::exceeds($storeId, (float) $amount, $currency, $exceptPaymentId)) {
            return;
        }

        $remaining = self::remainingUsd($storeId, $exceptPaymentId);

        Notification::make()
            ->title('Số tiền thanh toán lớn hơn hoa hồng còn lại')
            ->body('Hoa hồng còn lại: '.Money::usd($remaining).'. Bạn vẫn có thể lưu khoản này.')
            ->warning()
            ->send();
    }
}
