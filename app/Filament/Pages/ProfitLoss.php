<?php

namespace App\Filament\Pages;

use App\Enums\CommissionStatus;
use App\Enums\EvaluationStatus;
use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Concerns\ClosesFinanceMonths;
use App\Filament\Concerns\InteractsWithPeriodFilter;
use App\Filament\Resources\StoreResource;
use App\Models\Store;
use App\Support\CsvDownload;
use App\Support\Money;
use App\Support\StoreNameDisplay;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfitLoss extends Page implements HasTable
{
    use ChecksSidebarPermission;
    use ClosesFinanceMonths;
    use InteractsWithPeriodFilter;
    use InteractsWithTable;

    protected static ?string $permissionKey = 'profit_loss';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Insights;

    protected static ?string $navigationLabel = 'Doanh thu';

    protected static ?string $title = 'Doanh thu';

    protected static ?int $navigationSort = 1;

    public function mount(): void
    {
        if (blank($this->tableSort)) {
            $this->tableSort = 'actual_profit:desc';
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            ...$this->financeMonthActions(),
            Action::make('export')
                ->label('Xuất CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn () => $this->downloadCsv()),
        ];
    }

    private function downloadCsv(): StreamedResponse
    {
        $rows = [];
        $totals = [
            'commissions' => 0.0,
            'approved' => 0.0,
            'paid_commissions' => 0.0,
            'ads' => 0.0,
            'payments' => 0.0,
        ];

        foreach ($this->getFilteredSortedTableQuery()?->get() ?? [] as $record) {
            $evaluation = EvaluationStatus::fromAmounts(
                (float) $record->commissions_usd,
                (float) $record->ads_usd,
            );

            $totals['commissions'] += (float) $record->commissions_usd;
            $totals['approved'] += (float) $record->approved_usd;
            $totals['paid_commissions'] += (float) $record->paid_commissions_usd;
            $totals['ads'] += (float) $record->ads_usd;
            $totals['payments'] += (float) $record->payments_usd;

            $rows[] = [
                $record->name,
                Money::usd((float) $record->commissions_usd),
                Money::usd((float) $record->approved_usd),
                Money::usd((float) $record->ads_usd),
                Money::usd((float) $record->payments_usd),
                Money::usd((float) $record->commissions_usd - (float) $record->payments_usd),
                Money::usd($this->estimatedProfit($record)),
                Money::usd((float) $record->payments_usd - (float) $record->ads_usd),
                $this->roiLabel($record),
                $evaluation->getLabel(),
            ];
        }

        $estimated = round($totals['approved'] + $totals['paid_commissions'] - $totals['ads'], 2);
        $rows[] = [
            'Tổng',
            Money::usd($totals['commissions']),
            Money::usd($totals['approved']),
            Money::usd($totals['ads']),
            Money::usd($totals['payments']),
            Money::usd($totals['commissions'] - $totals['payments']),
            Money::usd($estimated),
            Money::usd($totals['payments'] - $totals['ads']),
            $totals['ads'] > 0 ? number_format(($estimated / $totals['ads']) * 100, 1).'%' : '—',
            '',
        ];

        return CsvDownload::stream('doanh-thu.csv', [
            'Store',
            'Hoa hồng ghi nhận',
            'Hoa hồng đã duyệt',
            'Chi phí Ads',
            'Đã nhận',
            'Còn phải nhận',
            'LN tạm tính',
            'LN thực tế',
            'ROI',
            'Đánh giá',
        ], $rows);
    }

    private function roiLabel(Store $record): string
    {
        $ads = (float) $record->ads_usd;

        if ($ads <= 0) {
            return '—';
        }

        return number_format(($this->estimatedProfit($record) / $ads) * 100, 1).'%';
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
                        $query->where('status', CommissionStatus::Approved),
                        'occurred_on',
                    )], 'amount_usd')
                    ->withSum(['commissions as paid_commissions_usd' => fn ($query) => $this->applyPeriodFilter(
                        $query->where('status', CommissionStatus::Paid),
                        'occurred_on',
                    )], 'amount_usd')
                    ->withSum(['paymentPeriods as payments_usd' => fn ($query) => $this->applyAllocatedMonthFilter($query, 'payment_periods.period_month')], 'amount_usd')
                    ->withSum(['adCosts as ads_usd' => fn ($query) => $this->applyPeriodFilter($query->withoutDuplicateConnections(), 'period_date')], 'cost_usd')
            )
            ->columns([
                StoreNameDisplay::column(
                    TextColumn::make('name')
                        ->label('Store')
                        ->searchable()
                        ->url(fn (Store $record) => StoreResource::getUrl('edit', ['record' => $record])),
                ),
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
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $this->sortBySql($query, 'COALESCE(commissions_usd, 0) - COALESCE(payments_usd, 0)', $direction))
                    ->color(fn (Store $record): string => ((float) $record->commissions_usd - (float) $record->payments_usd) >= 0 ? 'warning' : 'success')
                    ->summarize($this->remainingSummary()),
                TextColumn::make('estimated_profit')
                    ->label('LN tạm tính')
                    ->state(fn (Store $record): float => $this->estimatedProfit($record))
                    ->formatStateUsing(Money::formatter())
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $this->sortBySql($query, 'COALESCE(approved_usd, 0) + COALESCE(paid_commissions_usd, 0) - COALESCE(ads_usd, 0)', $direction))
                    ->color(fn (Store $record): string => $this->estimatedProfit($record) >= 0 ? 'success' : 'danger')
                    ->summarize($this->estimatedProfitSummary()),
                TextColumn::make('actual_profit')
                    ->label('LN thực tế')
                    ->state(fn (Store $record): float => (float) $record->payments_usd - (float) $record->ads_usd)
                    ->formatStateUsing(Money::formatter())
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $this->sortBySql($query, 'COALESCE(payments_usd, 0) - COALESCE(ads_usd, 0)', $direction))
                    ->color(fn (Store $record): string => ((float) $record->payments_usd - (float) $record->ads_usd) >= 0 ? 'success' : 'danger')
                    ->summarize($this->profitSummary('payments_usd')),
                TextColumn::make('roi')
                    ->label('ROI')
                    ->state(function (Store $record): string {
                        $ads = (float) $record->ads_usd;
                        if ($ads <= 0) {
                            return '—';
                        }

                        $roi = (($this->estimatedProfit($record)) / $ads) * 100;

                        return number_format($roi, 1).'%';
                    })
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $direction = $direction === 'desc' ? 'desc' : 'asc';

                        return $query
                            ->orderByRaw('CASE WHEN COALESCE(ads_usd, 0) > 0 THEN 0 ELSE 1 END asc')
                            ->orderByRaw('CASE WHEN COALESCE(ads_usd, 0) > 0 THEN (COALESCE(approved_usd, 0) + COALESCE(paid_commissions_usd, 0) - COALESCE(ads_usd, 0)) / ads_usd END '.$direction);
                    }),
                TextColumn::make('evaluation_status')
                    ->label('Đánh giá')
                    ->badge()
                    ->state(fn (Store $record): EvaluationStatus => EvaluationStatus::fromAmounts(
                        (float) $record->commissions_usd,
                        (float) $record->ads_usd,
                    ))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $this->sortBySql($query, <<<'SQL'
                        CASE
                            WHEN COALESCE(ads_usd, 0) <= 0 AND COALESCE(commissions_usd, 0) > 0 THEN 6
                            WHEN COALESCE(ads_usd, 0) <= 0 THEN 1
                            WHEN COALESCE(commissions_usd, 0) / ads_usd >= 3 THEN 6
                            WHEN COALESCE(commissions_usd, 0) / ads_usd >= 2 THEN 5
                            WHEN COALESCE(commissions_usd, 0) / ads_usd >= 1.5 THEN 4
                            WHEN COALESCE(commissions_usd, 0) / ads_usd >= 1 THEN 3
                            ELSE 2
                        END
                        SQL, $direction)),
            ])
            ->filters([
                SelectFilter::make('store')
                    ->label('Store')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => Store::query()
                        ->where('name', 'like', "%{$search}%")
                        ->orderBy('name')
                        ->limit(50)
                        ->pluck('name', 'id')
                        ->all())
                    ->getOptionLabelUsing(fn (mixed $value): ?string => Store::query()->whereKey($value)->value('name'))
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query): Builder => $query->whereKey($data['value']),
                    )),
                SelectFilter::make('affiliate_network_id')
                    ->label('Network')
                    ->relationship('network', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->defaultSort('actual_profit', 'desc')
            ->paginated([10, 25, 50, 100]);
    }

    private function remainingSummary(): Summarizer
    {
        return Summarizer::make('total')
            ->label('Tổng')
            ->formatStateUsing(Money::formatter())
            ->using(fn (QueryBuilder $query): float => round((float) $query->sum('commissions_usd') - (float) $query->sum('payments_usd'), 2));
    }

    private function estimatedProfitSummary(): Summarizer
    {
        return Summarizer::make('total')
            ->label('Tổng')
            ->formatStateUsing(Money::formatter())
            ->using(fn (QueryBuilder $query): float => round(
                (float) $query->sum('approved_usd') + (float) $query->sum('paid_commissions_usd') - (float) $query->sum('ads_usd'),
                2,
            ));
    }

    private function profitSummary(string $incomeColumn): Summarizer
    {
        return Summarizer::make('total')
            ->label('Tổng')
            ->formatStateUsing(Money::formatter())
            ->using(fn (QueryBuilder $query): float => round((float) $query->sum($incomeColumn) - (float) $query->sum('ads_usd'), 2));
    }

    private function estimatedProfit(Store $record): float
    {
        return round((float) $record->approved_usd + (float) $record->paid_commissions_usd - (float) $record->ads_usd, 2);
    }

    private function sortBySql(Builder $query, string $expression, string $direction): Builder
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        return $query->orderByRaw($expression.' '.$direction);
    }
}
