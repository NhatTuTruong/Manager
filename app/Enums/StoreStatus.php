<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StoreStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case Pending = 'pending';
    case Testing = 'testing';
    case Paused = 'paused';
    case Ineffective = 'ineffective';
    case Closed = 'closed';
    case Discontinued = 'discontinued';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Đang hoạt động',
            self::Pending => 'Chờ duyệt',
            self::Testing => 'Đang thử nghiệm',
            self::Paused => 'Tạm dừng',
            self::Ineffective => 'Không hiệu quả',
            self::Closed => 'Đã đóng',
            self::Discontinued => 'Đã ngừng hợp tác',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Pending => 'warning',
            self::Testing => 'info',
            self::Paused => 'gray',
            self::Ineffective => 'danger',
            self::Closed, self::Discontinued => 'gray',
        };
    }
}
