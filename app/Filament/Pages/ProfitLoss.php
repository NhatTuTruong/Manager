<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Filament\Concerns\InteractsWithPeriodFilter;
use App\Filament\Resources\StoreResource;
use App\Models\Store;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class ProfitLoss extends Page implements HasTable
{
    use InteractsWithPeriodFilter;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Insights;

    protected static ?string $navigationLabel = 'Lãi & lỗ';

    protected static ?string $title = 'Lãi & lỗ';

    protected static ?int $navigationSort = 1;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $from = $this->periodFrom()->toDateString();
        $until = $this->periodUntil()->toDateString();

        return $table
            ->query(
                Store::query()
                    ->with('network')
                    ->withSum(['commissions as commissions_usd' => function ($query) use ($from, $until): void {
                        $query->where('status', '!=', 'rejected')
                            ->whereDate('occurred_on', '>=', $from)
                            ->whereDate('occurred_on', '<=', $until);
                    }], 'amount_usd')
                    ->withSum(['payments as payments_usd' => function ($query) use ($from, $until): void {
                        $query->whereDate('paid_on', '>=', $from)
                            ->whereDate('paid_on', '<=', $until);
                    }], 'amount_usd')
                    ->withSum(['adCosts as ads_usd' => function ($query) use ($from, $until): void {
                        $query->whereDate('period_date', '>=', $from)
                            ->whereDate('period_date', '<=', $until);
                    }], 'cost_usd')
            )
            ->columns([
                TextColumn::make('name')
                    ->label('Store')
                    ->searchable()
                    ->url(fn (Store $record) => StoreResource::getUrl('edit', ['record' => $record])),
                TextColumn::make('network.name')->label('Mạng lưới'),
                TextColumn::make('ads_usd')->label('Chi phí Ads')->money('USD')->sortable(),
                TextColumn::make('commissions_usd')->label('Hoa hồng ghi nhận')->money('USD')->sortable(),
                TextColumn::make('payments_usd')->label('Đã nhận')->money('USD')->sortable(),
                TextColumn::make('estimated_profit')
                    ->label('LN tạm tính')
                    ->state(fn (Store $record): float => (float) $record->commissions_usd - (float) $record->ads_usd)
                    ->money('USD')
                    ->color(fn (Store $record): string => ((float) $record->commissions_usd - (float) $record->ads_usd) >= 0 ? 'success' : 'danger'),
                TextColumn::make('actual_profit')
                    ->label('LN thực tế')
                    ->state(fn (Store $record): float => (float) $record->payments_usd - (float) $record->ads_usd)
                    ->money('USD')
                    ->color(fn (Store $record): string => ((float) $record->payments_usd - (float) $record->ads_usd) >= 0 ? 'success' : 'danger'),
                TextColumn::make('roi')
                    ->label('ROI')
                    ->state(function (Store $record): string {
                        $ads = (float) $record->ads_usd;
                        if ($ads <= 0) {
                            return '—';
                        }

                        $roi = (((float) $record->commissions_usd - $ads) / $ads) * 100;

                        return number_format($roi, 1).'%';
                    }),
                TextColumn::make('evaluation_status')->badge()->label('Đánh giá'),
            ])
            ->defaultSort('name')
            ->paginated([10, 25, 50]);
    }
}
