<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Enums\StoreStatus;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Filament\Resources\StoreResource;
use App\Models\AppSetting;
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

    protected static ?string $navigationLabel = 'Chưa có đơn';

    protected static ?string $title = 'Store chưa có đơn';

    protected static ?int $navigationSort = 3;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $days = (int) AppSetting::current()->no_order_warning_days;
        $cutoff = now()->subDays($days)->toDateString();

        return $table
            ->query(
                Store::query()
                    ->withSum(['adCosts as ads_usd' => fn ($query) => $query->withoutDuplicateConnections()], 'cost_usd')
                    ->withSum(['commissions as commissions_usd' => fn ($query) => $query->where('status', '!=', 'rejected')], 'amount_usd')
                    ->where(function (Builder $query) use ($cutoff): void {
                        $query->whereNull('last_order_at')
                            ->orWhereDate('last_order_at', '<=', $cutoff)
                            ->orWhere('account_locked', true)
                            ->orWhere('affiliate_link_changed', true);
                    })
            )
            ->columns([
                StoreNameDisplay::column(TextColumn::make('name')->label('Store')->searchable()->url(fn (Store $record) => StoreResource::getUrl('edit', ['record' => $record]))),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('last_order_at')->date('d/m/Y')->placeholder('Chưa có đơn'),
                TextColumn::make('days_without')
                    ->label('Số ngày')
                    ->state(fn (Store $record): int => (int) ($record->daysWithoutOrder() ?? 0)),
                TextColumn::make('ads_usd')->formatStateUsing(Money::formatter())->label('Đã chạy Ads'),
                TextColumn::make('commissions_usd')->formatStateUsing(Money::formatter())->label('Hoa hồng'),
                IconColumn::make('account_locked')->boolean()->label('Bị khóa'),
                IconColumn::make('affiliate_link_changed')->boolean()->label('Đổi link'),
            ])
            ->filters([
                SelectFilter::make('status')->options(StoreStatus::class),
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
