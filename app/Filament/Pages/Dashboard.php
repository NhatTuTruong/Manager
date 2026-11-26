<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static bool $isDiscovered = false;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Overview;

    protected static ?int $navigationSort = -2;

    #[Unexposed]
    public function persistsFiltersInSession(): bool
    {
        return false;
    }

    #[Unexposed]
    public function getFiltersFormContentComponent(): Component
    {
        return Section::make('Kỳ báo cáo')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->description('Áp dụng cho các chỉ số tài chính và biểu đồ.')
            ->compact()
            ->schema([parent::getFiltersFormContentComponent()]);
    }

    #[Unexposed]
    public function filtersForm(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'md' => 3])->components([
            Select::make('period')
                ->label('Khoảng thời gian')
                ->options([
                    'today' => 'Hôm nay',
                    'this_month' => 'Tháng này',
                    'last_month' => 'Tháng trước',
                    'all' => 'Tất cả',
                    'custom' => 'Tùy chỉnh',
                ])
                ->default('this_month')
                ->selectablePlaceholder(false),
            DatePicker::make('from')
                ->label('Từ ngày')
                ->default(fn (): string => now()->startOfMonth()->toDateString())
                ->visible(fn (Get $get): bool => $get('period') === 'custom'),
            DatePicker::make('until')
                ->label('Đến ngày')
                ->default(fn (): string => now()->endOfMonth()->toDateString())
                ->visible(fn (Get $get): bool => $get('period') === 'custom'),
        ]);
    }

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
