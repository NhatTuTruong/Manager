<?php

namespace App\Filament\Resources\StoreResource\RelationManagers;

use App\Enums\CommissionStatus;
use App\Filament\Concerns\ChecksDataManagement;
use App\Support\DisplayCurrency;
use App\Support\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CommissionsRelationManager extends RelationManager
{
    use ChecksDataManagement;

    protected static string $relationship = 'commissions';

    protected static ?string $title = 'Lịch sử hoa hồng';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('occurred_on')->label('Ngày phát sinh')->required()->native(false)->displayFormat('d/m/Y')->default(now()),
            TextInput::make('amount')->label('Số tiền')->numeric()->required()->prefix('$'),
            Select::make('currency')->label('Tiền tệ')->options(['USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP', 'CAD' => 'CAD', 'VND' => 'VND'])->default('USD'),
            Select::make('status')->label('Trạng thái')->options(CommissionStatus::class)->default(CommissionStatus::Pending)->required(),
            TextInput::make('order_count')->label('Số lượng đơn hàng')->numeric()->integer()->minValue(1),
            TagsInput::make('order_reference')
                ->label('Mã đơn')
                ->placeholder('Nhập mã rồi Enter')
                ->splitKeys([',', ';', 'Tab', 'Enter'])
                ->helperText('Có thể nhập nhiều mã đơn.'),
            Textarea::make('notes')->label('Ghi chú')->rows(2),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCumulative())
            ->columns([
                TextColumn::make('occurred_on')->label('Ngày phát sinh')->date('d/m/Y')->sortable(),
                TextColumn::make('amount')->label('Số tiền')->money(fn ($record) => $record->currency),
                TextColumn::make('amount_usd')->formatStateUsing(Money::formatter())->label(fn (): string => DisplayCurrency::current()),
                TextColumn::make('cumulative_usd')->label('HH lũy kế')->formatStateUsing(Money::formatter()),
                TextColumn::make('order_count')->label('Số đơn')->alignCenter()->toggleable(),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('order_reference')->label('Mã đơn')->badge()->separator(',')->toggleable(),
            ])
            ->defaultSort('occurred_on', 'desc')
            ->headerActions([CreateAction::make()->visible(fn (): bool => static::userCanManageData())])
            ->recordActions([
                EditAction::make()->visible(fn (): bool => static::userCanManageData()),
                DeleteAction::make()->visible(fn (): bool => static::userCanManageData()),
            ]);
    }
}
