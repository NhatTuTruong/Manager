<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum NavGroup: string implements HasLabel
{
    case Overview = 'Overview';
    case Affiliate = 'Affiliate';
    case Finance = 'Finance';
    case Advertising = 'Advertising';
    case Automation = 'Automation';
    case Insights = 'Insights';
    case Hr = 'Hr';
    case System = 'System';

    public function getLabel(): string
    {
        return match ($this) {
            self::Overview => 'Tổng quan',
            self::Affiliate => 'Affiliate',
            self::Finance => 'Tài chính',
            self::Advertising => 'Quảng cáo',
            self::Automation => 'Tự động hóa',
            self::Insights => 'Phân tích',
            self::Hr => 'Nhân sự',
            self::System => 'Hệ thống',
        };
    }
}
