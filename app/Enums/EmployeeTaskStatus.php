<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EmployeeTaskStatus: string implements HasColor, HasLabel
{
    case Todo = 'todo';
    case Doing = 'doing';
    case Done = 'done';

    public function getLabel(): string
    {
        return match ($this) {
            self::Todo => 'Chưa làm',
            self::Doing => 'Đang làm',
            self::Done => 'Hoàn thành',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Todo => 'gray',
            self::Doing => 'warning',
            self::Done => 'success',
        };
    }
}
