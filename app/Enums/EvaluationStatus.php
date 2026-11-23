<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EvaluationStatus: string implements HasColor, HasLabel
{
    case ScaleUp = 'scale_up';
    case Maintain = 'maintain';
    case Stop = 'stop';

    public function getLabel(): string
    {
        return match ($this) {
            self::ScaleUp => 'Đẩy mạnh',
            self::Maintain => 'Duy trì',
            self::Stop => 'Ngừng chạy',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::ScaleUp => 'success',
            self::Maintain => 'warning',
            self::Stop => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::ScaleUp => '🟢',
            self::Maintain => '🟡',
            self::Stop => '🔴',
        };
    }
}
