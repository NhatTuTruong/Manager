<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StoreStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case NoAds = 'no_ads';
    case Testing = 'testing';
    case Active = 'active';
    case Scaling = 'scaling';
    case Paused = 'paused';
    case Inactive = 'inactive';
    case Locked = 'locked';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Chờ duyệt',
            self::Approved => 'Đã duyệt',
            self::NoAds => 'Chưa chạy Ads',
            self::Testing => 'Thử nghiệm',
            self::Active => 'Đang hoạt động',
            self::Scaling => 'Đang đẩy mạnh',
            self::Paused => 'Tạm dừng',
            self::Inactive => 'Ngừng hoạt động',
            self::Locked => 'Bị khóa',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'info',
            self::NoAds => 'gray',
            self::Testing => 'info',
            self::Active => 'success',
            self::Scaling => 'success',
            self::Paused => 'gray',
            self::Inactive => 'danger',
            self::Locked => 'danger',
        };
    }
}
