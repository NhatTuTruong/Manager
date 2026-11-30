<?php

namespace App\Filament\Resources;

use App\Enums\CommissionStatus;
use App\Enums\NavGroup;
use App\Filament\Concerns\RestrictsDataManagement;
use App\Filament\Resources\CommissionResource\Pages;
use App\Models\Commission;
use App\Support\DisplayCurrency;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CommissionResource extends Resource
{
    use RestrictsDataManagement;

    protected static ?string $model = Commission::class;

    protected static ?string $permissionKey = 'commissions';

    protected static ?string $navigationLabel = 'Hoa hồng';

    protected static ?string $modelLabel = 'hoa hồng';

    protected static ?string $pluralModelLabel = 'hoa hồng';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload()->required(),
                DatePicker::make('occurred_on')->label('Ngày phát sinh')->required()->native(false)->displayFormat('d/m/Y')->default(now()),
                TextInput::make('amount')->label('Số tiền')->numeric()->required()->prefix('$'),
                Select::make('currency')->label('Tiền tệ')->options(['USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP', 'CAD' => 'CAD', 'VND' => 'VND'])->default('USD'),
                Select::make('status')->label('Trạng thái')->options(CommissionStatus::class)->default(CommissionStatus::Pending)->required(),
                TextInput::make('order_count')->label('Số lượng đơn hàng')->numeric()->integer()->minValue(1)->helperText('Để trống sẽ lấy theo số mã đơn đã nhập.'),
                TagsInput::make('order_reference')
                    ->label('Mã đơn')
                    ->placeholder('Nhập mã rồi Enter')
                    ->splitKeys([',', ';', 'Tab', 'Enter'])
                    ->helperText('Có thể nhập nhiều mã đơn. Nhấn Enter, Tab hoặc dấu phẩy để thêm mã.')
                    ->columnSpanFull(),
                Textarea::make('notes')->label('Ghi chú')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCumulative())
            ->columns([
                TextColumn::make('store.name')->label('Store')->searchable()->sortable(),
                TextColumn::make('occurred_on')->label('Ngày phát sinh')->date('d/m/Y')->sortable(),
                TextColumn::make('period_month')->label('Tháng'),
                TextColumn::make('amount')->label('Số tiền')->money(fn ($record) => $record->currency),
                TextColumn::make('amount_usd')->formatStateUsing(Money::formatter())->sortable()->label(fn (): string => DisplayCurrency::current())
                    ->summarize(Sum::make()->label('Tổng')->formatStateUsing(Money::formatter())),
                TextColumn::make('cumulative_usd')->label('HH lũy kế')->formatStateUsing(Money::formatter())->sortable(),
                TextColumn::make('order_count')->label('Số đơn')->alignCenter()->toggleable(),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('order_reference')->label('Mã đơn')->badge()->separator(',')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload(),
                SelectFilter::make('status')->label('Trạng thái')->options(CommissionStatus::class),
            ])
            ->defaultSort('occurred_on', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (): bool => static::userCanManageData()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('changeStatus')
                        ->label('Đổi trạng thái')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->modalHeading('Đổi trạng thái hoa hồng')
                        ->schema([
                            Select::make('status')
                                ->label('Trạng thái mới')
                                ->options(CommissionStatus::class)
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $records->each->update(['status' => $data['status']]);
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::userCanManageData()),
                    DeleteBulkAction::make()->visible(fn (): bool => static::userCanManageData()),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCommissions::route('/'),
            'create' => Pages\CreateCommission::route('/create'),
            'edit' => Pages\EditCommission::route('/{record}/edit'),
        ];
    }
}
