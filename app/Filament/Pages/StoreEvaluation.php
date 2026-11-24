<?php

namespace App\Filament\Pages;

use App\Enums\EvaluationStatus;
use App\Enums\NavGroup;
use App\Filament\Concerns\InteractsWithPeriodFilter;
use App\Filament\Resources\StoreResource;
use App\Models\Store;
use App\Services\StoreEvaluator;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StoreEvaluation extends Page implements HasTable
{
    use InteractsWithPeriodFilter;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Insights;

    protected static ?string $navigationLabel = 'Đánh giá Store';

    protected static ?string $title = 'Đánh giá hiệu quả Store';

    protected static ?int $navigationSort = 2;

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
        $from = $this->periodFrom()->toDateString();
        $until = $this->periodUntil()->toDateString();

        return $table
            ->query(
                Store::query()
                    ->withSum(['commissions as commissions_usd' => function ($query) use ($from, $until): void {
                        $query->where('status', '!=', 'rejected')
                            ->whereDate('occurred_on', '>=', $from)
                            ->whereDate('occurred_on', '<=', $until);
                    }], 'amount_usd')
                    ->withSum(['adCosts as ads_usd' => function ($query) use ($from, $until): void {
                        $query->whereDate('period_date', '>=', $from)
                            ->whereDate('period_date', '<=', $until);
                    }], 'cost_usd')
            )
            ->columns([
                TextColumn::make('evaluation_status')
                    ->label('Đề xuất')
                    ->badge()
                    ->formatStateUsing(fn (?EvaluationStatus $state): string => $state ? $state->icon().' '.$state->getLabel() : 'Chưa đánh giá'),
                TextColumn::make('name')->label('Store')->searchable()->url(fn (Store $record) => StoreResource::getUrl('edit', ['record' => $record])),
                TextColumn::make('ads_usd')->money('USD')->label('Chi phí Ads'),
                TextColumn::make('commissions_usd')->money('USD')->label('Hoa hồng'),
                TextColumn::make('profit')
                    ->label('Lợi nhuận')
                    ->state(fn (Store $record): float => (float) $record->commissions_usd - (float) $record->ads_usd)
                    ->money('USD')
                    ->color(fn (Store $record): string => ((float) $record->commissions_usd - (float) $record->ads_usd) >= 0 ? 'success' : 'danger'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->filters([
                SelectFilter::make('evaluation_status')->label('Đề xuất')->options(EvaluationStatus::class),
            ])
            ->defaultSort('name');
    }
}
