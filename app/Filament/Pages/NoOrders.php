<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Enums\StoreStatus;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Resources\StoreResource;
use App\Models\Store;
use App\Support\Money;
use App\Support\StoreNameDisplay;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NoOrders extends Page implements HasTable
{
    use ChecksSidebarPermission;
    use InteractsWithTable;

    protected static ?string $permissionKey = 'no_orders';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Insights;

    protected static ?string $navigationLabel = 'Theo dõi Store';

    protected static ?string $title = 'Theo dõi Store';

    protected static ?int $navigationSort = 3;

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
                    ->withSum(['adCosts as ads_usd' => fn ($query) => $query->withoutDuplicateConnections()], 'cost_usd')
                    ->withSum(['commissions as commissions_usd' => fn ($query) => $query->where('status', '!=', 'rejected')], 'amount_usd')
                    ->withSum(['commissions as orders_count' => fn ($query) => $query->where('status', '!=', 'rejected')], 'order_count')
            )
            ->columns([
                StoreNameDisplay::column(
                    TextColumn::make('name')
                        ->label('Store')
                        ->searchable()
                        ->url(fn (Store $record) => StoreResource::getUrl('edit', ['record' => $record]))
                        ->color(fn (Store $record): ?string => $record->does_not_pay ? 'danger' : null)
                        ->weight(fn (Store $record): ?string => $record->does_not_pay ? 'bold' : null)
                ),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('last_order_at')->label('Đơn hàng gần nhất')->date('d/m/Y')->placeholder('Chưa có đơn'),
                TextColumn::make('orders_count')
                    ->label('Số đơn')
                    ->state(fn (Store $record): int => (int) ($record->orders_count ?? 0))
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? (string) $state : '')
                    ->icon(fn (int $state): ?Heroicon => $state > 0 ? null : Heroicon::XMark)
                    ->iconColor('danger')
                    ->alignCenter(),
                TextColumn::make('ads_usd')->formatStateUsing(Money::formatter())->label('Đã chạy Ads'),
                TextColumn::make('commissions_usd')->formatStateUsing(Money::formatter())->label('Hoa hồng'),
                IconColumn::make('does_not_pay')
                    ->label('Thanh toán')
                    ->boolean()
                    ->trueIcon(Heroicon::XMark)
                    ->falseIcon(Heroicon::OutlinedMinus)
                    ->trueColor('danger')
                    ->falseColor('gray'),
            ])
            ->filters([
                SelectFilter::make('status')->options(StoreStatus::class),
                SelectFilter::make('has_order')
                    ->label('Đơn hàng')
                    ->options([
                        'yes' => 'Có đơn',
                        'no' => 'Không có đơn',
                    ])
                    ->placeholder('Tất cả')
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if ($value === 'yes') {
                            return $query->whereNotNull('last_order_at');
                        }

                        if ($value === 'no') {
                            return $query->whereNull('last_order_at');
                        }

                        return $query;
                    }),
                SelectFilter::make('does_not_pay')
                    ->label('Thanh toán')
                    ->options([
                        'yes' => 'Có thanh toán',
                        'no' => 'Không thanh toán',
                    ])
                    ->placeholder('Tất cả')
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if ($value === 'yes') {
                            return $query->where('does_not_pay', false);
                        }

                        if ($value === 'no') {
                            return $query->where('does_not_pay', true);
                        }

                        return $query;
                    }),
                SelectFilter::make('window')
                    ->label('Chưa có đơn sau')
                    ->options([
                        '7' => '7 ngày',
                        '15' => '15 ngày',
                        '30' => '30 ngày',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        if (! $value) {
                            return $query;
                        }

                        $from = now()->subDays((int) $value)->toDateString();

                        return $query->where(function (Builder $inner) use ($from): void {
                            $inner->whereNull('last_order_at')
                                ->orWhereDate('last_order_at', '<=', $from);
                        });
                    }),
            ]);
    }
}
