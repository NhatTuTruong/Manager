<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EvaluationStatus: string implements HasColor, HasLabel
{
    case S = 's';
    case A = 'a';
    case B = 'b';
    case C = 'c';
    case D = 'd';
    case N = 'n';

    public function getLabel(): string
    {
        return match ($this) {
            self::S => 'S – Chủ lực',
            self::A => 'A – Tiềm năng',
            self::B => 'B – Ổn định',
            self::C => 'C – Lợi nhuận thấp',
            self::D => 'D – Đang lỗ',
            self::N => 'N – Store mới',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::S => 'success',
            self::A => 'success',
            self::B => 'info',
            self::C => 'warning',
            self::D => 'danger',
            self::N => 'gray',
        };
    }

    public function icon(): string
    {
        return $this->name;
    }

    public static function fromAmounts(float $commissionsUsd, float $adsUsd): self
    {
        if ($adsUsd <= 0) {
            return $commissionsUsd > 0 ? self::S : self::N;
        }

        return self::fromCommissionAdsRatio($commissionsUsd / $adsUsd);
    }

    public static function fromCommissionAdsRatio(?float $ratio): self
    {
        if ($ratio === null) {
            return self::N;
        }

        return match (true) {
            $ratio >= 3.0 => self::S,
            $ratio >= 2.0 => self::A,
            $ratio >= 1.5 => self::B,
            $ratio >= 1.0 => self::C,
            default => self::D,
        };
    }
}
