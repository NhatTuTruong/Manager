<?php

namespace App\Support;

use App\Enums\CommissionStatus;
use App\Models\Commission;
use App\Models\Payment;
use App\Services\CurrencyConverter;
use Filament\Notifications\Notification;

class PaymentCommissionBalance
{
    public static function remainingUsd(int $storeId, ?int $exceptPaymentId = null): float
    {
        $commissions = (float) Commission::query()
            ->where('store_id', $storeId)
            ->where('status', '!=', CommissionStatus::Rejected)
            ->sum('amount_usd');

        $payments = Payment::query()->where('store_id', $storeId);

        if ($exceptPaymentId !== null) {
            $payments->whereKeyNot($exceptPaymentId);
        }

        return round($commissions - (float) $payments->sum('amount_usd'), 2);
    }

    public static function exceeds(int $storeId, float $amount, string $currency = 'USD', ?int $exceptPaymentId = null): bool
    {
        $usd = app(CurrencyConverter::class)->toUsd($amount, $currency);

        return $usd > self::remainingUsd($storeId, $exceptPaymentId);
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
