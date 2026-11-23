<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CommissionStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Processing = 'processing';
    case Paid = 'paid';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Chờ duyệt',
            self::Approved => 'Đã duyệt',
            self::Processing => 'Đang xử lý',
            self::Paid => 'Đã thanh toán',
            self::Rejected => 'Bị từ chối',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'info',
            self::Processing => 'primary',
            self::Paid => 'success',
            self::Rejected => 'danger',
        };
    }

    public function countsTowardEarnings(): bool
    {
        return $this !== self::Rejected;
    }
}
