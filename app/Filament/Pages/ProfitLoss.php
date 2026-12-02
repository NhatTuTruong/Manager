<?php

namespace App\Filament\Pages;

use App\Enums\CommissionStatus;
use App\Enums\EvaluationStatus;
use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Concerns\InteractsWithPeriodFilter;
use App\Filament\Resources\StoreResource;
use App\Models\Store;
use App\Support\Money;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder as QueryBuilder;

class ProfitLoss extends Page implements HasTable
{
    use ChecksSidebarPermission;
    use InteractsWithPeriodFilter;
    use InteractsWithTable;

    protected static ?string $permissionKey = 'profit_loss';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Insights;

    protected static ?string $navigationLabel = 'Doanh thu';

    protected static ?string $title = 'Doanh thu';

    protected static ?int $navigationSort = 1;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Store::query()
                    ->withSum(['commissions as commissions_usd' => fn ($query) => $this->applyPeriodFilter(
                        $query->where('status', '!=', CommissionStatus::Rejected),
                        'occurred_on',
                    )], 'amount_usd')
                    ->withSum(['commissions as approved_usd' => fn ($query) => $this->applyPeriodFilter(
                        $query->whereIn('status', [
                            CommissionStatus::Approved,
                            CommissionStatus::Paid,
                        ]),
                        'occurred_on',
                    )], 'amount_usd')
                    ->withSum(['payments as payments_usd' => fn ($query) => $this->applyPeriodFilter($query, 'paid_on')], 'amount_usd')
                    ->withSum(['adCosts as ads_usd' => fn ($query) => $this->applyPeriodFilter($query->withoutDuplicateConnections(), 'period_date')], 'cost_usd')
            )
            ->columns([
                TextColumn::make('name')
                    ->label('Store')
                    ->searchable()
                    ->url(fn (Store $record) => StoreResource::getUrl('edit', ['record' => $record])),
                TextColumn::make('commissions_usd')->label('Hoa hồng ghi nhận')->formatStateUsing(Money::formatter())->sortable()
                    ->summarize(Sum::make()->label('Tổng')->formatStateUsing(Money::formatter())),
                TextColumn::make('approved_usd')->label('Hoa hồng đã duyệt')->formatStateUsing(Money::formatter())->sortable()
                    ->summarize(Sum::make()->label('Tổng')->formatStateUsing(Money::formatter())),
                TextColumn::make('ads_usd')->label('Chi phí Ads')->formatStateUsing(Money::formatter())->sortable()
                    ->summarize(Sum::make()->label('Tổng')->formatStateUsing(Money::formatter())),
                TextColumn::make('payments_usd')->label('Đã nhận')->formatStateUsing(Money::formatter())->sortable()
                    ->summarize(Sum::make()->label('Tổng')->formatStateUsing(Money::formatter())),
                TextColumn::make('remaining_receivable')
                    ->label('Còn phải nhận')
                    ->state(fn (Store $record): float => (float) $record->commissions_usd - (float) $record->payments_usd)
                    ->formatStateUsing(Money::formatter())
                    ->color(fn (Store $record): string => ((float) $record->commissions_usd - (float) $record->payments_usd) >= 0 ? 'warning' : 'success')
                    ->summarize($this->remainingSummary()),
                TextColumn::make('estimated_profit')
                    ->label('LN tạm tính')
                    ->state(fn (Store $record): float => (float) $record->approved_usd - (float) $record->ads_usd)
                    ->formatStateUsing(Money::formatter())
                    ->color(fn (Store $record): string => ((float) $record->approved_usd - (float) $record->ads_usd) >= 0 ? 'success' : 'danger')
                    ->summarize($this->profitSummary('approved_usd')),
                TextColumn::make('actual_profit')
                    ->label('LN thực tế')
                    ->state(fn (Store $record): float => (float) $record->payments_usd - (float) $record->ads_usd)
                    ->formatStateUsing(Money::formatter())
                    ->color(fn (Store $record): string => ((float) $record->payments_usd - (float) $record->ads_usd) >= 0 ? 'success' : 'danger')
                    ->summarize($this->profitSummary('payments_usd')),
                TextColumn::make('roi')
                    ->label('ROI')
                    ->state(function (Store $record): string {
                        $ads = (float) $record->ads_usd;
                        if ($ads <= 0) {
                            return '—';
                        }

                        $roi = (((float) $record->approved_usd - $ads) / $ads) * 100;

                        return number_format($roi, 1).'%';
                    }),
                TextColumn::make('evaluation_status')
                    ->label('Đánh giá')
                    ->badge()
                    ->state(fn (Store $record): EvaluationStatus => EvaluationStatus::fromAmounts(
                        (float) $record->commissions_usd,
                        (float) $record->ads_usd,
                    )),
            ])
            ->defaultSort('name')
            ->paginated([10, 25, 50, 100]);
    }

    private function remainingSummary(): Summarizer
    {
        return Summarizer::make('total')
            ->label('Tổng')
            ->formatStateUsing(Money::formatter())
            ->using(fn (QueryBuilder $query): float => round((float) $query->sum('commissions_usd') - (float) $query->sum('payments_usd'), 2));
    }

    private function profitSummary(string $incomeColumn): Summarizer
    {
        return Summarizer::make('total')
            ->label('Tổng')
            ->formatStateUsing(Money::formatter())
            ->using(fn (QueryBuilder $query): float => round((float) $query->sum($incomeColumn) - (float) $query->sum('ads_usd'), 2));
    }
}
