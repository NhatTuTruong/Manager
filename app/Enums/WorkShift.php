<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum WorkShift: string implements HasColor, HasLabel
{
    case FullDay = 'full_day';
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case Custom = 'custom';
    case DayOff = 'day_off';

    public function getLabel(): string
    {
        return match ($this) {
            self::FullDay => 'Cả ngày',
            self::Morning => 'Ca sáng',
            self::Afternoon => 'Ca chiều',
            self::Custom => 'Tùy chọn giờ',
            self::DayOff => 'Nghỉ',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::FullDay => 'primary',
            self::Morning => 'info',
            self::Afternoon => 'warning',
            self::Custom => 'info',
            self::DayOff => 'gray',
        };
    }
}
