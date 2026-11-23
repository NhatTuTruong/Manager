<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ContactType: string implements HasLabel
{
    case AffiliateManager = 'affiliate_manager';
    case PaymentSupport = 'payment_support';
    case Accounting = 'accounting';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::AffiliateManager => 'Affiliate Manager',
            self::PaymentSupport => 'Hỗ trợ thanh toán',
            self::Accounting => 'Kế toán',
            self::Other => 'Khác',
        };
    }
}
