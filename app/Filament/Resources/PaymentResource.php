<?php

namespace App\Filament\Resources;

use App\Enums\NavGroup;
use App\Enums\PaymentMethod;
use App\Filament\Concerns\RestrictsDataManagement;
use App\Filament\Resources\PaymentResource\Pages;
use App\Models\Currency;
use App\Models\Payment;
use App\Models\PaymentPeriod;
use App\Services\FinanceMonthService;
use App\Support\DisplayCurrency;
use App\Support\Money;
use App\Support\PaymentCommissionBalance;
use App\Support\StoreNameDisplay;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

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
        return $schema
            ->columns(['default' => 1, 'lg' => 2])
            ->components([
                Section::make('Thông tin thanh toán')->columns(2)->schema([
                    Select::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload()->required()->live()
                        ->afterStateUpdated(function (mixed $state, Set $set, mixed $livewire): void {
                            $set('currency', Currency::codeFromStore($state));

                            if (is_object($livewire) && method_exists($livewire, 'refreshPaymentCommissionSelection')) {
                                $livewire->refreshPaymentCommissionSelection(storeChanged: true);
                            }
                        }),
                    DatePicker::make('paid_on')->label('Ngày nhận')->required()->native(false)->displayFormat('d/m/Y')->default(now())
                        ->rule(fn (): Closure => app(FinanceMonthService::class)->closedMonthRule()),
                    Select::make('currency')->label('Tiền tệ')->options(Currency::STORE_OPTIONS)->default('USD')->live()
                        ->afterStateUpdated(function (mixed $livewire): void {
                            if (is_object($livewire) && method_exists($livewire, 'refreshPaymentCommissionSelection')) {
                                $livewire->refreshPaymentCommissionSelection();
                            }
                        }),
                    Select::make('method')->label('Phương thức')->options(PaymentMethod::class),
                    TextInput::make('reference')->label('Mã tham chiếu'),
                    static::periodsRepeater()->columnSpanFull(),
                    FileUpload::make('receipt_path')->label('Chứng từ')->directory('receipts')->downloadable()->columnSpanFull(),
                    Textarea::make('notes')->label('Ghi chú')->columnSpanFull(),
                ]),
                Section::make('Hoa hồng đã duyệt')
                    ->description('Chọn hoa hồng của tháng thanh toán. Số tiền tháng bằng tổng các hoa hồng được chọn. Khi lưu, các hoa hồng đó chuyển sang Đã thanh toán.')
                    ->extraAttributes(['class' => 'aff-pay-comm-section'])
                    ->schema([
                        View::make('filament.forms.payment-commission-picker')
                            ->viewData(function (mixed $livewire): array {
                                if (! is_object($livewire) || ! method_exists($livewire, 'paymentCommissionPickerViewData')) {
                                    return [
                                        'ready' => false,
                                        'reason' => 'store',
                                        'commissions' => collect(),
                                        'selectedIds' => [],
                                        'selectedCount' => 0,
                                        'payableCount' => 0,
                                        'selectedTotal' => '$0.00',
                                        'page' => 1,
                                        'lastPage' => 1,
                                    ];
                                }

                                return $livewire->paymentCommissionPickerViewData();
                            }),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                StoreNameDisplay::column(TextColumn::make('store.name')->label('Store')->searchable()->sortable()),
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
                EditAction::make()
                    ->disabled(fn (Payment $record): bool => $record->isMonthClosed())
                    ->tooltip(fn (Payment $record): ?string => $record->isMonthClosed() ? FinanceMonthService::LOCKED_MESSAGE : null),
                DeleteAction::make()
                    ->disabled(fn (Payment $record): bool => $record->isMonthClosed())
                    ->tooltip(fn (Payment $record): ?string => $record->isMonthClosed() ? FinanceMonthService::LOCKED_MESSAGE : null)
                    ->visible(fn (): bool => static::userCanManageData()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()->visible(fn (): bool => static::userCanManageData())]),
            ]);
    }

    public static function canCreate(): bool
    {
        return static::allowsEmployeeCreate('employees_can_create_payments');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayments::route('/'),
            'create' => Pages\CreatePayment::route('/create'),
            'edit' => Pages\EditPayment::route('/{record}/edit'),
        ];
    }

    public static function periodsRepeater(?Closure $storeId = null, ?Closure $exceptPaymentId = null): Repeater
    {
        $defaultMonth = now()->subMonth()->startOfMonth()->toDateString();

        return Repeater::make('periods')
            ->label('Kỳ thanh toán')
            ->itemLabel(function (Get $get, mixed $livewire) use ($storeId, $exceptPaymentId): string {
                return PaymentCommissionBalance::periodHeaderText(
                    static::resolvedStoreId($get, $storeId, $livewire),
                    static::resolvedExceptPaymentId($livewire, $exceptPaymentId),
                );
            })
            ->truncateItemLabel(false)
            ->schema([
                Select::make('period_month')
                    ->label('Tháng')
                    ->options(static::monthOptions())
                    ->default($defaultMonth)
                    ->required()
                    ->rule(fn (): Closure => app(FinanceMonthService::class)->closedMonthRule())
                    ->live()
                    ->native(false)
                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                    ->distinct()
                    ->afterStateUpdated(function (mixed $livewire): void {
                        if (is_object($livewire) && method_exists($livewire, 'refreshPaymentCommissionSelection')) {
                            $livewire->refreshPaymentCommissionSelection();
                        }
                    }),
                TextInput::make('amount')
                    ->label('Số tiền tháng')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->prefix('$')
                    ->readOnly(fn (mixed $livewire): bool => is_object($livewire)
                        && isset($livewire->selectedCommissionIds)
                        && $livewire->selectedCommissionIds !== [])
                    ->helperText(function (Get $get, mixed $livewire) use ($storeId, $exceptPaymentId): ?string {
                        $text = PaymentCommissionBalance::monthHelperText(
                            static::resolvedStoreId($get, $storeId, $livewire),
                            $get('period_month'),
                            static::resolvedExceptPaymentId($livewire, $exceptPaymentId),
                        );

                        if ($text === null) {
                            return null;
                        }

                        return $text.' Chọn hoa hồng bên phải để điền đúng tổng đó.';
                    }),
            ])
            ->columns(2)
            ->default([
                [
                    'period_month' => $defaultMonth,
                    'amount' => null,
                ],
            ])
            ->defaultItems(1)
            ->minItems(1)
            ->reorderable(false)
            ->addActionLabel('+')
            ->live()
            ->afterStateUpdated(function (mixed $livewire): void {
                if (is_object($livewire) && method_exists($livewire, 'refreshPaymentCommissionSelection')) {
                    $livewire->refreshPaymentCommissionSelection();
                }
            })
            ->helperText('Chia khoản thanh toán cho từng tháng. Mặc định là tháng trước. Chọn hoa hồng bên phải để điền số tiền đúng bằng tổng đã chọn. Bấm + để thêm tháng.');
    }

    public static function resolvedStoreId(Get $get, ?Closure $storeId = null, mixed $livewire = null): ?int
    {
        if ($storeId !== null) {
            $resolved = (int) $storeId($get);

            return $resolved > 0 ? $resolved : null;
        }

        foreach (['store_id', '../store_id', '../../store_id'] as $path) {
            $resolved = (int) ($get($path) ?? 0);

            if ($resolved > 0) {
                return $resolved;
            }
        }

        if (is_object($livewire)) {
            foreach ([
                data_get($livewire, 'data.store_id'),
                data_get($livewire, 'mountedTableActionsData.0.store_id'),
            ] as $candidate) {
                $resolved = (int) ($candidate ?? 0);

                if ($resolved > 0) {
                    return $resolved;
                }
            }
        }

        return null;
    }

    public static function resolvedExceptPaymentId(mixed $livewire, ?Closure $exceptPaymentId = null): ?int
    {
        if ($exceptPaymentId !== null) {
            $id = (int) $exceptPaymentId();

            return $id > 0 ? $id : null;
        }

        if (! is_object($livewire) || ! method_exists($livewire, 'getRecord')) {
            return null;
        }

        $record = $livewire->getRecord();

        return $record instanceof Payment ? (int) $record->getKey() : null;
    }

    /**
     * @return array<string, string>
     */
    public static function monthOptions(): array
    {
        $options = [];
        $cursor = now()->startOfMonth()->addMonth();

        for ($i = 0; $i < 36; $i++) {
            $month = $cursor->copy()->subMonths($i);
            $options[$month->toDateString()] = $month->format('m/Y');
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    public static function splitPeriodFormData(array $data): array
    {
        $periods = array_values($data['periods'] ?? []);
        unset($data['periods']);
        $data['amount'] = static::sumPeriodAmounts($periods);

        return [$data, $periods];
    }

    /**
     * @param  list<array<string, mixed>>  $periods
     */
    public static function sumPeriodAmounts(array $periods): float
    {
        return round(collect($periods)->sum(fn (mixed $row): float => (float) (is_array($row) ? ($row['amount'] ?? 0) : 0)), 2);
    }

    /**
     * @return list<array{period_month: string, amount: mixed}>
     */
    public static function periodFormState(Payment $payment): array
    {
        $rows = $payment->periods
            ->map(fn (PaymentPeriod $period): array => [
                'period_month' => $period->period_month->copy()->startOfMonth()->toDateString(),
                'amount' => $period->amount,
            ])
            ->all();

        if ($rows === []) {
            return [
                [
                    'period_month' => now()->subMonth()->startOfMonth()->toDateString(),
                    'amount' => $payment->amount,
                ],
            ];
        }

        return $rows;
    }
}
