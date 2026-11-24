<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum EmailTrigger: string implements HasLabel
{
    case Manual = 'manual';
    case Schedule = 'schedule';

    public function getLabel(): string
    {
        return match ($this) {
            self::Manual => 'Gửi tay',
            self::Schedule => 'Lịch tự động',
        };
    }
}
