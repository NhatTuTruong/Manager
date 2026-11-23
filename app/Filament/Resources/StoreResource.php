<?php

namespace App\Filament\Resources;

use App\Enums\EvaluationStatus;
use App\Enums\NavGroup;
use App\Enums\PaymentMethod;
use App\Enums\StoreStatus;
use App\Filament\Resources\StoreResource\Pages;
use App\Filament\Resources\StoreResource\RelationManagers;
use App\Models\Store;
use App\Services\PaymentReminderService;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class StoreResource extends Resource
{
    protected static ?string $model = Store::class;

    protected static ?string $navigationLabel = 'Store';

    protected static ?string $modelLabel = 'Store';

    protected static ?string $pluralModelLabel = 'Store';

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Affiliate;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Store')
                ->columnSpanFull()
                ->tabs([
                    Tab::make('Hồ sơ')->schema([
                        Section::make()->columns(2)->schema([
                            TextInput::make('name')->label('Tên Store')->required()->maxLength(255),
                            TextInput::make('website')->label('Website')->url()->maxLength(255),
                            Textarea::make('affiliate_link')->label('Affiliate Link')->rows(2)->columnSpanFull(),
                            Select::make('affiliate_network_id')
                                ->label('Mạng lưới Affiliate')
                                ->relationship('network', 'name')
                                ->searchable()
                                ->preload()
                                ->createOptionForm([
                                    TextInput::make('name')->label('Tên')->required(),
                                    TextInput::make('website')->label('Website')->url(),
                                ]),
                            Select::make('status')
                                ->label('Trạng thái')
                                ->options(StoreStatus::class)
                                ->default(StoreStatus::Active)
                                ->required(),
                            Select::make('currency')
                                ->label('Tiền tệ')
                                ->options([
                                    'USD' => 'USD',
                                    'EUR' => 'EUR',
                                    'GBP' => 'GBP',
                                    'CAD' => 'CAD',
                                    'VND' => 'VND',
                                ])
                                ->default('USD')
                                ->required(),
                            TextInput::make('commission_rate')
                                ->label('Tỷ lệ hoa hồng')
                                ->numeric()
                                ->suffix('%')
                                ->minValue(0)
                                ->maxValue(100),
                            TextInput::make('payment_term_days')
                                ->label('Thời gian thanh toán')
                                ->numeric()
                                ->suffix('ngày')
                                ->helperText('Net 15 / 30 / 60'),
                            Select::make('payment_method')->label('Phương thức thanh toán')->options(PaymentMethod::class),
                            DatePicker::make('next_payment_date')->label('Ngày thanh toán dự kiến')->native(false)->displayFormat('d/m/Y'),
                            DatePicker::make('last_payment_date')->label('Ngày thanh toán gần nhất')->native(false)->displayFormat('d/m/Y'),
                            DatePicker::make('first_order_at')->label('Đơn đầu tiên')->native(false)->displayFormat('d/m/Y'),
                            DatePicker::make('last_order_at')->label('Đơn gần nhất')->native(false)->displayFormat('d/m/Y'),
                            Toggle::make('has_running_ads')->label('Đang chạy Ads'),
                            Toggle::make('account_locked')->label('Tài khoản bị khóa'),
                            Toggle::make('affiliate_link_changed')->label('Affiliate Link đã đổi'),
                            Textarea::make('notes')->label('Ghi chú')->rows(3)->columnSpanFull(),
                        ]),
                    ]),
                    Tab::make('Tài khoản')->schema([
                        Section::make('Đăng nhập Affiliate')
                            ->description('Mật khẩu được mã hóa trong cơ sở dữ liệu.')
                            ->columns(2)
                            ->schema([
                                TextInput::make('registration_email')->label('Gmail đăng ký')->email(),
                                TextInput::make('login_username')->label('Tài khoản đăng nhập'),
                                TextInput::make('login_password')
                                    ->label('Mật khẩu')
                                    ->password()
                                    ->revealable()
                                    ->dehydrated(fn (?string $state): bool => filled($state))
                                    ->columnSpanFull(),
                            ]),
                    ]),
                    Tab::make('Nhắc thanh toán')->schema([
                        Section::make()->columns(2)->schema([
                            Toggle::make('auto_reminder_enabled')
                                ->label('Tự động gửi email nhắc')
                                ->columnSpanFull(),
                            TextInput::make('reminder_day_1')->label('Ngày nhắc lần 1')->numeric()->minValue(1)->maxValue(31)->helperText('Ví dụ: 15'),
                            TextInput::make('reminder_day_2')->label('Ngày nhắc lần 2')->numeric()->minValue(1)->maxValue(31)->helperText('Ví dụ: 30'),
                        ]),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Tên Store')->searchable()->sortable()->weight('medium'),
                TextColumn::make('network.name')->label('Mạng lưới')->badge()->placeholder('—'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('evaluation_status')
                    ->label('Đánh giá')
                    ->badge()
                    ->formatStateUsing(fn (?EvaluationStatus $state): string => $state ? $state->icon().' '.$state->getLabel() : '—'),
                TextColumn::make('commission_rate')->label('Tỷ lệ hoa hồng')->suffix('%')->placeholder('—'),
                TextColumn::make('payment_term_days')->label('Net')->placeholder('—'),
                TextColumn::make('next_payment_date')->label('Ngày thanh toán dự kiến')->date('d/m/Y')->sortable(),
                IconColumn::make('has_running_ads')->boolean()->label('Ads'),
                TextColumn::make('currency')->label('Tiền tệ')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('registration_email')->label('Gmail đăng ký')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('affiliate_network_id')
                    ->relationship('network', 'name')
                    ->label('Mạng lưới Affiliate'),
                SelectFilter::make('status')->label('Trạng thái')->options(StoreStatus::class),
                SelectFilter::make('evaluation_status')->label('Đánh giá')->options(EvaluationStatus::class),
                TernaryFilter::make('has_running_ads')->label('Đang chạy Ads'),
            ])
            ->recordActions([
                static::remindAction(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }

    public static function remindAction(): Action
    {
        return Action::make('remind')
            ->label('Nhắc thanh toán')
            ->icon(Heroicon::OutlinedEnvelope)
            ->fillForm(function (Store $record): array {
                $draft = app(PaymentReminderService::class)->draft($record);

                return [
                    'to' => $draft['to'],
                    'subject' => $draft['subject'],
                    'body' => $draft['body'],
                    'unpaid' => Money::usd(app(\App\Services\StoreMetricsService::class)->forStore($record)['unpaid_usd']),
                ];
            })
            ->schema([
                TextInput::make('unpaid')->disabled()->label('Hoa hồng chưa thanh toán'),
                TextInput::make('to')->email()->required()->label('Gửi tới'),
                TextInput::make('subject')->label('Tiêu đề')->required(),
                Textarea::make('body')->label('Nội dung')->rows(12)->required(),
            ])
            ->action(function (Store $record, array $data): void {
                app(PaymentReminderService::class)->send(
                    $record,
                    $data['to'],
                    $data['subject'],
                    $data['body'],
                );

                Notification::make()
                    ->title('Đã gửi email nhắc thanh toán')
                    ->success()
                    ->send();
            });
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ContactsRelationManager::class,
            RelationManagers\CommissionsRelationManager::class,
            RelationManagers\PaymentsRelationManager::class,
            RelationManagers\AdCostsRelationManager::class,
            RelationManagers\EmailLogsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStores::route('/'),
            'create' => Pages\CreateStore::route('/create'),
            'edit' => Pages\EditStore::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'website', 'registration_email', 'login_username'];
    }
}
