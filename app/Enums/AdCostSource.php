<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AdCostSource: string implements HasLabel
{
    case Manual = 'manual';
    case GoogleAds = 'google_ads';

    public function getLabel(): string
    {
        return match ($this) {
            self::Manual => 'Thủ công',
            self::GoogleAds => 'Google Ads API',
        };
    }
}
