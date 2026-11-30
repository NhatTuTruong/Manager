<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EmploymentStatus: string implements HasColor, HasLabel
{
    case Working = 'working';
    case OnLeave = 'on_leave';
    case Resigned = 'resigned';

    public function getLabel(): string
    {
        return match ($this) {
            self::Working => 'Đang làm việc',
            self::OnLeave => 'Nghỉ phép',
            self::Resigned => 'Đã nghỉ việc',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Working => 'success',
            self::OnLeave => 'warning',
            self::Resigned => 'gray',
        };
    }
}
