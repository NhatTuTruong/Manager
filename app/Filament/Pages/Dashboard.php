<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    protected static bool $isDiscovered = false;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Overview;

    protected static ?int $navigationSort = -2;

    #[Unexposed]
    public function getHeading(): string|Htmlable|null
    {
        return 'Tổng quan';
    }

    #[Unexposed]
    public function getSubheading(): string|Htmlable|null
    {
        return 'Store, hoa hồng, Ads và các điểm cần xử lý ngay.';
    }

    /**
     * @return int | array<string, ?int>
     */
    #[Unexposed]
    public function getColumns(): int|array
    {
        return [
            'default' => 1,
            'md' => 2,
            'xl' => 4,
        ];
    }
}
