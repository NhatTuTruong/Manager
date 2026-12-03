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

    public function isCreatable(): bool
    {
        return $this !== self::Paid;
    }

    public function canTransitionTo(self $status): bool
    {
        return ! ($this === self::Paid && $status === self::Rejected);
    }

    public function requiresConfirmationTo(self $status): bool
    {
        return $this === self::Paid && $this !== $status;
    }

    public static function tryFromMixed(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }

        if ($value === null || $value === '') {
            return null;
        }

        return self::tryFrom((string) $value);
    }

    public static function isLeavingPaid(mixed $current, mixed $next): bool
    {
        $from = self::tryFromMixed($current);
        $to = self::tryFromMixed($next);

        return $from === self::Paid && $to !== null && $to !== self::Paid;
    }
}
