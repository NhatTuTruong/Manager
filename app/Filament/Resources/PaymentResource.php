<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Enums\PaymentMethod;
use App\Filament\Concerns\RestrictsDataManagement;
use App\Filament\Resources\PaymentResource\Pages;
use App\Models\Payment;
use App\Support\DisplayCurrency;
use App\Support\Money;
use App\Support\PaymentCommissionBalance;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PaymentResource extends Resource
{
    use RestrictsDataManagement;

    protected static ?string $model = Payment::class;

    protected static ?string $permissionKey = 'payments';

    protected static ?string $navigationLabel = 'Thanh toán';

    protected static ?string $modelLabel = 'thanh toán';

    protected static ?string $pluralModelLabel = 'thanh toán';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Finance;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload()->required()->live(),
                DatePicker::make('paid_on')->label('Ngày nhận')->required()->native(false)->displayFormat('d/m/Y')->default(now()),
                static::amountInput(),
                Select::make('currency')->label('Tiền tệ')->options(['USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP', 'CAD' => 'CAD', 'VND' => 'VND'])->default('USD')->live(),
                Select::make('method')->label('Phương thức')->options(PaymentMethod::class),
                TextInput::make('reference')->label('Mã tham chiếu'),
                FileUpload::make('receipt_path')->label('Chứng từ')->directory('receipts')->downloadable()->columnSpanFull(),
                Textarea::make('notes')->label('Ghi chú')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('store.name')->label('Store')->searchable()->sortable(),
                TextColumn::make('paid_on')->label('Ngày nhận')->date('d/m/Y')->sortable(),
                TextColumn::make('amount')->label('Số tiền')->money(fn ($record) => $record->currency),
                TextColumn::make('amount_usd')->formatStateUsing(Money::formatter())->label(fn (): string => DisplayCurrency::current())->sortable()
                    ->summarize(Sum::make()->label('Tổng')->formatStateUsing(Money::formatter())),
                TextColumn::make('method')->label('Phương thức')->badge(),
                TextColumn::make('reference')->label('Mã tham chiếu'),
            ])
            ->filters([
                SelectFilter::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload(),
                SelectFilter::make('method')->label('Phương thức')->options(PaymentMethod::class),
            ])
            ->defaultSort('paid_on', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (): bool => static::userCanManageData()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()->visible(fn (): bool => static::userCanManageData())]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayments::route('/'),
            'create' => Pages\CreatePayment::route('/create'),
            'edit' => Pages\EditPayment::route('/{record}/edit'),
        ];
    }

    public static function amountInput(?Closure $storeId = null): TextInput
    {
        return TextInput::make('amount')
            ->label('Số tiền')
            ->numeric()
            ->required()
            ->prefix('$')
            ->live(onBlur: true)
            ->helperText(function (Get $get, ?Model $record) use ($storeId): ?string {
                $resolved = $storeId !== null
                    ? (int) $storeId($get, $record)
                    : (int) ($get('store_id') ?? 0);

                return PaymentCommissionBalance::helperText(
                    $resolved > 0 ? $resolved : null,
                    $get('amount'),
                    $get('currency'),
                    $record instanceof Payment ? $record->getKey() : null,
                );
            });
    }
}
