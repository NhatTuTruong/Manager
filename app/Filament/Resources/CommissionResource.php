<?php

namespace App\Filament\Resources;

use App\Enums\CommissionStatus;
use App\Enums\NavGroup;
use App\Filament\Concerns\AppliesAccountTablePageSize;
use App\Filament\Concerns\RestrictsDataManagement;
use App\Filament\Resources\CommissionResource\Pages;
use App\Models\Commission;
use App\Models\Currency;
use App\Services\FinanceMonthService;
use App\Support\DisplayCurrency;
use App\Support\Money;
use App\Support\StoreNameDisplay;
use BackedEnum;
use Closure;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
    use AppliesAccountTablePageSize;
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
                Select::make('store_id')->label('Store')->relationship('store', 'name')->searchable()->preload()->required()->live()
                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                        $set('currency', Currency::codeFromStore($state));
                    }),
                DatePicker::make('occurred_on')->label('Ngày phát sinh')->required()->native(false)->displayFormat('d/m/Y')->default(now())
                    ->rule(fn (): Closure => app(FinanceMonthService::class)->closedMonthRule()),
                TextInput::make('amount')->label('Số tiền')->numeric()->required()->prefix('$'),
                Select::make('currency')->label('Tiền tệ')->options(Currency::STORE_OPTIONS)->default('USD'),
                ...static::statusFormComponents(),
                TextInput::make('order_count')->label('Số lượng đơn hàng')->numeric()->integer()->minValue(1)->helperText('Để trống thì tính 1 đơn.'),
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
        return static::applyAccountTablePageSize($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCumulative())
            ->columns([
                StoreNameDisplay::column(TextColumn::make('store.name')->label('Store')->searchable()->sortable()),
                TextColumn::make('occurred_on')->label('Ngày phát sinh')->date('d/m/Y')->sortable(),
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
                EditAction::make()
                    ->disabled(fn (Commission $record): bool => $record->isMonthClosed())
                    ->tooltip(fn (Commission $record): ?string => $record->isMonthClosed() ? FinanceMonthService::LOCKED_MESSAGE : null),
                DeleteAction::make()
                    ->disabled(fn (Commission $record): bool => $record->isMonthClosed())
                    ->tooltip(fn (Commission $record): ?string => $record->isMonthClosed() ? FinanceMonthService::LOCKED_MESSAGE : null)
                    ->visible(fn (): bool => static::userCanManageData()),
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
                                ->required()
                                ->live()
                                ->disableOptionWhen(function (mixed $value, mixed $livewire): bool {
                                    return CommissionStatus::tryFromMixed($value) === CommissionStatus::Rejected
                                        && static::selectedCommissionsIncludePaid($livewire);
                                }),
                            Checkbox::make('confirm_leave_paid_status')
                                ->label('Xác nhận đổi trạng thái từ Đã thanh toán')
                                ->helperText('Một số hoa hồng đang Đã thanh toán. Xác nhận để chuyển sang trạng thái khác.')
                                ->visible(fn (Get $get, mixed $livewire): bool => CommissionStatus::isLeavingPaid(
                                    static::selectedCommissionsIncludePaid($livewire) ? CommissionStatus::Paid : null,
                                    $get('status'),
                                ))
                                ->accepted(fn (Get $get, mixed $livewire): bool => CommissionStatus::isLeavingPaid(
                                    static::selectedCommissionsIncludePaid($livewire) ? CommissionStatus::Paid : null,
                                    $get('status'),
                                ))
                                ->dehydrated(false),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $target = CommissionStatus::tryFromMixed($data['status'] ?? null);

                            if ($target === null) {
                                return;
                            }

                            $blocked = 0;

                            $records->each(function (Commission $record) use ($target, &$blocked): void {
                                if (! $record->status->canTransitionTo($target)) {
                                    $blocked++;

                                    return;
                                }

                                $record->update(['status' => $target]);
                            });

                            if ($blocked > 0) {
                                Notification::make()
                                    ->title('Không thể chuyển hoa hồng Đã thanh toán sang Bị từ chối')
                                    ->body($blocked === 1
                                        ? '1 hoa hồng giữ nguyên trạng thái Đã thanh toán.'
                                        : $blocked.' hoa hồng giữ nguyên trạng thái Đã thanh toán.')
                                    ->warning()
                                    ->send();
                            }
                        })
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn (): bool => static::userCanManageData()),
                    DeleteBulkAction::make()->visible(fn (): bool => static::userCanManageData()),
                ]),
            ]);
    }

    /**
     * @return list<Field>
     */
    public static function statusFormComponents(): array
    {
        return [
            Select::make('status')
                ->label('Trạng thái')
                ->options(function (string $operation): array {
                    return collect(CommissionStatus::cases())
                        ->filter(fn (CommissionStatus $status): bool => $operation !== 'create' || $status->isCreatable())
                        ->mapWithKeys(fn (CommissionStatus $status): array => [$status->value => $status->getLabel()])
                        ->all();
                })
                ->default(CommissionStatus::Pending)
                ->required()
                ->live()
                ->disableOptionWhen(function (mixed $value, ?Commission $record): bool {
                    return $record?->status === CommissionStatus::Paid
                        && CommissionStatus::tryFromMixed($value) === CommissionStatus::Rejected;
                })
                ->helperText(fn (?Commission $record): ?string => $record?->status === CommissionStatus::Paid
                    ? 'Không thể chuyển sang Bị từ chối. Đổi sang trạng thái khác cần xác nhận.'
                    : null)
                ->rule(function (string $operation, ?Commission $record): Closure {
                    return function (string $attribute, mixed $value, Closure $fail) use ($operation, $record): void {
                        $status = CommissionStatus::tryFromMixed($value);

                        if ($status === null) {
                            return;
                        }

                        if ($operation === 'create' && ! $status->isCreatable()) {
                            $fail('Không thể tạo hoa hồng với trạng thái Đã thanh toán.');

                            return;
                        }

                        if ($record?->status instanceof CommissionStatus && ! $record->status->canTransitionTo($status)) {
                            $fail('Không thể chuyển hoa hồng Đã thanh toán sang Bị từ chối.');
                        }
                    };
                }),
            Checkbox::make('confirm_leave_paid_status')
                ->label('Xác nhận đổi trạng thái từ Đã thanh toán')
                ->helperText('Hoa hồng đang ở trạng thái Đã thanh toán. Xác nhận để lưu trạng thái mới.')
                ->columnSpanFull()
                ->dehydrated(false)
                ->visible(fn (Get $get, ?Commission $record): bool => CommissionStatus::isLeavingPaid($record?->status, $get('status')))
                ->accepted(fn (Get $get, ?Commission $record): bool => CommissionStatus::isLeavingPaid($record?->status, $get('status'))),
        ];
    }

    public static function selectedCommissionsIncludePaid(mixed $livewire): bool
    {
        if (! is_object($livewire) || ! method_exists($livewire, 'getSelectedTableRecords')) {
            return false;
        }

        return $livewire->getSelectedTableRecords()->contains(
            fn (mixed $record): bool => $record instanceof Commission && $record->status === CommissionStatus::Paid,
        );
    }

    public static function canCreate(): bool
    {
        return static::allowsEmployeeCreate('employees_can_create_commissions');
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
