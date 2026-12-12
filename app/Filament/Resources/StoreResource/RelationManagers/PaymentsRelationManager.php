<?php

namespace App\Filament\Resources\StoreResource\RelationManagers;

use App\Enums\PaymentMethod;
use App\Filament\Concerns\ChecksDataManagement;
use App\Filament\Resources\PaymentResource;
use App\Models\Currency;
use App\Models\Payment;
use App\Services\FinanceMonthService;
use App\Support\DisplayCurrency;
use App\Support\Money;
use App\Support\PaymentCommissionBalance;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    use ChecksDataManagement;

    protected static string $relationship = 'payments';

    protected static ?string $title = 'Lịch sử thanh toán';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('paid_on')->label('Ngày nhận')->required()->native(false)->displayFormat('d/m/Y')->default(now())
                ->rule(fn (): Closure => app(FinanceMonthService::class)->closedMonthRule()),
            Select::make('currency')->label('Tiền tệ')->options(Currency::STORE_OPTIONS)->default(fn (): string => Currency::codeFromStore($this->getOwnerRecord()))->live(),
            Select::make('method')->label('Phương thức')->options(PaymentMethod::class),
            TextInput::make('reference')->label('Mã tham chiếu'),
            PaymentResource::periodsRepeater(
                fn (): int => (int) $this->getOwnerRecord()->getKey(),
                function (): ?int {
                    $record = $this->getMountedTableActionRecord();

                    return $record instanceof Payment ? (int) $record->getKey() : null;
                },
            ),
            FileUpload::make('receipt_path')->label('Chứng từ')->directory('receipts')->downloadable(),
            Textarea::make('notes')->label('Ghi chú')->rows(2),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('paid_on')->label('Ngày nhận')->date('d/m/Y')->sortable(),
                TextColumn::make('amount')->label('Số tiền')->money(fn ($record) => $record->currency),
                TextColumn::make('amount_usd')->formatStateUsing(Money::formatter())->label(fn (): string => DisplayCurrency::current()),
                TextColumn::make('method')->label('Phương thức')->badge(),
                TextColumn::make('reference')->label('Mã tham chiếu'),
            ])
            ->defaultSort('paid_on', 'desc')
            ->headerActions([
                CreateAction::make()
                    ->visible(fn (): bool => PaymentResource::canCreate())
                    ->using(function (array $data): Payment {
                        [$data, $periods] = PaymentResource::splitPeriodFormData($data);
                        PaymentCommissionBalance::notifyIfExceeded($data, storeId: (int) $this->getOwnerRecord()->getKey());
                        $payment = $this->getOwnerRecord()->payments()->create($data);
                        $payment->syncPeriods($periods);

                        return $payment;
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (): bool => static::userCanManageData())
                    ->disabled(fn (Payment $record): bool => $record->isMonthClosed())
                    ->tooltip(fn (Payment $record): ?string => $record->isMonthClosed() ? FinanceMonthService::LOCKED_MESSAGE : null)
                    ->mutateRecordDataUsing(function (array $data, Payment $record): array {
                        $data['periods'] = PaymentResource::periodFormState($record);

                        return $data;
                    })
                    ->using(function (Payment $record, array $data): Payment {
                        [$data, $periods] = PaymentResource::splitPeriodFormData($data);
                        PaymentCommissionBalance::notifyIfExceeded(
                            $data,
                            $record->getKey(),
                            (int) $this->getOwnerRecord()->getKey(),
                        );
                        $record->update($data);
                        $record->syncPeriods($periods);

                        return $record;
                    }),
                DeleteAction::make()
                    ->visible(fn (): bool => static::userCanManageData())
                    ->disabled(fn (Payment $record): bool => $record->isMonthClosed())
                    ->tooltip(fn (Payment $record): ?string => $record->isMonthClosed() ? FinanceMonthService::LOCKED_MESSAGE : null),
            ]);
    }
}
