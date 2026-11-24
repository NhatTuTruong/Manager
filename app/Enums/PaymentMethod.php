<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentMethod: string implements HasLabel
{
    case Paypal = 'paypal';
    case Bank = 'bank';
    case Wise = 'wise';
    case Payoneer = 'payoneer';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Paypal => 'PayPal',
            self::Bank => 'Chuyển khoản ngân hàng',
            self::Wise => 'Wise',
            self::Payoneer => 'Payoneer',
            self::Other => 'Khác',
        };
    }

    public function usesPayoutEmail(): bool
    {
        return match ($this) {
            self::Paypal, self::Wise, self::Payoneer => true,
            default => false,
        };
    }
}
