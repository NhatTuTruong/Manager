<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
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
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PaymentCalendar extends Page implements HasTable
{
    use ChecksSidebarPermission;
    use InteractsWithTable;

    protected static ?string $permissionKey = 'payment_calendar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?string $navigationLabel = 'Lịch thanh toán';

    protected static ?string $title = 'Lịch thanh toán';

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
                    ->whereNotNull('next_payment_date')
                    ->withSum(['commissions as commissions_usd' => fn ($query) => $query->where('status', '!=', 'rejected')], 'amount_usd')
                    ->withSum('payments as payments_usd', 'amount_usd')
            )
            ->columns([
                TextColumn::make('next_payment_date')->date('d/m/Y')->sortable()->label('Ngày dự kiến'),
                StoreNameDisplay::column(TextColumn::make('name')->label('Store')->searchable()->url(fn (Store $record) => StoreResource::getUrl('edit', ['record' => $record]))),
                TextColumn::make('payment_term_days')->label('Net'),
                TextColumn::make('outstanding')
                    ->label('Còn lại')
                    ->state(fn (Store $record): float => (float) $record->commissions_usd - (float) $record->payments_usd)
                    ->formatStateUsing(Money::formatter()),
                TextColumn::make('state')
                    ->label('Tình trạng')
                    ->badge()
                    ->state(function (Store $record): string {
                        if ($record->next_payment_date?->isPast()) {
                            return 'Quá hạn';
                        }
                        if ($record->next_payment_date?->lte(now()->addDays(7))) {
                            return 'Sắp đến';
                        }

                        return 'Sắp tới';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Quá hạn' => 'danger',
                        'Sắp đến' => 'warning',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('when')->label('Khoảng thời gian')
                    ->options([
                        'overdue' => 'Quá hạn',
                        'week' => '7 ngày tới',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'overdue' => $query->whereDate('next_payment_date', '<', now()),
                            'week' => $query->whereBetween('next_payment_date', [now()->toDateString(), now()->addDays(7)->toDateString()]),
                            default => $query,
                        };
                    }),
            ])
            ->defaultSort('next_payment_date');
    }
}
