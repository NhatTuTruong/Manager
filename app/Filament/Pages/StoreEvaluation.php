<?php

namespace App\Filament\Pages;

use App\Enums\EvaluationStatus;
use App\Enums\NavGroup;
use App\Filament\Concerns\InteractsWithPeriodFilter;
use App\Filament\Resources\StoreResource;
use App\Models\Store;
use App\Services\StoreEvaluator;
use App\Support\Money;
use App\Support\StoreNameDisplay;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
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
use Illuminate\Database\Query\Builder as QueryBuilder;

class StoreEvaluation extends Page implements HasTable
{
    use InteractsWithPeriodFilter;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Insights;

    protected static ?string $navigationLabel = 'Đánh giá Store';

    protected static ?string $title = 'Đánh giá hiệu quả Store';

    protected static ?int $navigationSort = 2;

    /** Temporarily hidden from the sidebar; the page stays reachable by URL. */
    protected static bool $shouldRegisterNavigation = false;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Tính lại đánh giá')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (): void {
                    $count = app(StoreEvaluator::class)->refreshAll();
                    Notification::make()->title("Đã đánh giá {$count} Store")->success()->send();
                    $this->resetTable();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Store::query()
                    ->withSum(['commissions as commissions_usd' => fn ($query) => $this->applyPeriodFilter(
                        $query->where('status', '!=', 'rejected'),
                        'occurred_on',
                    )], 'amount_usd')
                    ->withSum(['adCosts as ads_usd' => fn ($query) => $this->applyPeriodFilter($query->withoutDuplicateConnections(), 'period_date')], 'cost_usd')
            )
            ->columns([
                TextColumn::make('evaluation_status')
                    ->label('Đánh giá')
                    ->badge()
                    ->state(fn (Store $record): EvaluationStatus => EvaluationStatus::fromAmounts(
                        (float) $record->commissions_usd,
                        (float) $record->ads_usd,
                    )),
                StoreNameDisplay::column(TextColumn::make('name')->label('Store')->searchable()->url(fn (Store $record) => StoreResource::getUrl('edit', ['record' => $record]))),
                TextColumn::make('commission_ads_ratio')
                    ->label('Hoa hồng / Ads')
                    ->state(function (Store $record): ?float {
                        $ads = (float) $record->ads_usd;
                        $commissions = (float) $record->commissions_usd;

                        if ($ads <= 0) {
                            return $commissions > 0 ? INF : null;
                        }

                        return round($commissions / $ads, 2);
                    })
                    ->formatStateUsing(function (?float $state): string {
                        if ($state === null) {
                            return 'Chưa đủ dữ liệu';
                        }

                        if (is_infinite($state)) {
                            return '≥ 3 lần';
                        }

                        return rtrim(rtrim(number_format($state, 2, ',', '.'), '0'), ',').' lần';
                    }),
                TextColumn::make('ads_usd')->formatStateUsing(Money::formatter())->label('Chi phí Ads')
                    ->summarize(Sum::make()->label('Tổng')->formatStateUsing(Money::formatter())),
                TextColumn::make('commissions_usd')->formatStateUsing(Money::formatter())->label('Hoa hồng')
                    ->summarize(Sum::make()->label('Tổng')->formatStateUsing(Money::formatter())),
                TextColumn::make('profit')
                    ->label('Lợi nhuận')
                    ->state(fn (Store $record): float => (float) $record->commissions_usd - (float) $record->ads_usd)
                    ->formatStateUsing(Money::formatter())
                    ->color(fn (Store $record): string => ((float) $record->commissions_usd - (float) $record->ads_usd) >= 0 ? 'success' : 'danger')
                    ->summarize(Summarizer::make('total')
                        ->label('Tổng')
                        ->formatStateUsing(Money::formatter())
                        ->using(fn (QueryBuilder $query): float => round((float) $query->sum('commissions_usd') - (float) $query->sum('ads_usd'), 2))),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->filters([
                SelectFilter::make('evaluation_status')->label('Đánh giá')->options(EvaluationStatus::class),
            ])
            ->defaultSort('name');
    }
}
