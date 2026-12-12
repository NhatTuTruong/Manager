<?php

namespace App\Filament\Resources;

use App\Enums\EmailLogStatus;
use App\Enums\EmailTrigger;
use App\Enums\EvaluationStatus;
use App\Enums\NavGroup;
use App\Enums\PaymentMethod;
use App\Enums\StoreStatus;
use App\Filament\Concerns\AppliesAccountTablePageSize;
use App\Filament\Concerns\RestrictsDataManagement;
use App\Filament\Pages\GmailConnection;
use App\Filament\Resources\StoreResource\Pages;
use App\Filament\Resources\StoreResource\RelationManagers;
use App\Models\Currency;
use App\Models\EmailTemplate;
use App\Models\Store;
use App\Services\PaymentReminderService;
use App\Services\StoreMetricsService;
use App\Support\Money;
use App\Support\StoreNameDisplay;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class StoreResource extends Resource
{
    use AppliesAccountTablePageSize;
    use RestrictsDataManagement;

    protected static ?string $model = Store::class;

    protected static ?string $permissionKey = 'stores';

    protected static ?string $navigationLabel = 'Store';

    protected static ?string $modelLabel = 'Store';

    protected static ?string $pluralModelLabel = 'Store';

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Affiliate;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        $sections = [
            'store' => Section::make('Thông tin Store')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Tên Store')
                        ->required()
                        ->maxLength(255)
                        ->rules([
                            fn (TextInput $component): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($component): void {
                                if (! is_string($value) || trim($value) === '') {
                                    return;
                                }

                                $record = $component->getRecord();
                                $ignoreId = $record instanceof Store ? $record->getKey() : null;

                                if (Store::nameIsTaken($value, $ignoreId)) {
                                    $fail('Tên Store đã tồn tại.');
                                }
                            },
                        ]),
                    Select::make('status')
                        ->label('Trạng thái')
                        ->options(StoreStatus::class)
                        ->default(StoreStatus::Pending)
                        ->required(),
                    TextInput::make('website')->label('Website chính thức')->url()->maxLength(255),
                    TextInput::make('coupon_website')->label('Website coupon')->url()->maxLength(255),
                    TextInput::make('coupon_url')->label('URL coupon')->url()->maxLength(2048)->columnSpanFull(),
                    Select::make('affiliate_network_id')
                        ->label('Mạng lưới Affiliate')
                        ->relationship('network', 'name')
                        ->searchable()
                        ->preload()
                        ->createOptionForm([
                            TextInput::make('name')->label('Tên')->required(),
                            TextInput::make('website')->label('Website')->url(),
                        ]),
                    Textarea::make('affiliate_link')->label('Affiliate Link')->rows(2)->columnSpanFull(),
                    DatePicker::make('registered_at')->label('Ngày đăng ký'),
                ]),
            'login' => Section::make('Đăng nhập sàn')
                ->description('Link, email và mật khẩu đăng nhập mạng lưới Affiliate. Mật khẩu được mã hóa.')
                ->columns(2)
                ->schema([
                    TextInput::make('login_url')
                        ->label('Link đăng nhập vào sàn')
                        ->url()
                        ->maxLength(255)
                        ->columnSpanFull(),
                    TextInput::make('login_email')->label('Email đăng nhập')->email(),
                    TextInput::make('login_username')->label('Tài khoản đăng nhập'),
                    TextInput::make('login_password')
                        ->label('Mật khẩu')
                        ->password()
                        ->revealable()
                        ->hiddenOn('view')
                        ->dehydrated(fn (?string $state): bool => filled($state)),
                ]),
            'payment' => Section::make('Hoa hồng & thanh toán')
                ->columns(2)
                ->schema([
                    Select::make('currency')
                        ->label('Tiền tệ')
                        ->options(Currency::STORE_OPTIONS)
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
                    Select::make('payment_method')
                        ->label('Phương thức thanh toán')
                        ->options(PaymentMethod::class)
                        ->live(),
                    TextInput::make('payment_email')
                        ->label('Email nhận thanh toán')
                        ->email()
                        ->helperText('Dùng cho PayPal, Wise, Payoneer')
                        ->visible(fn (Get $get): bool => static::paymentMethodUsesEmail($get('payment_method')))
                        ->required(fn (Get $get): bool => static::paymentMethodUsesEmail($get('payment_method'))),
                    DatePicker::make('next_payment_date')->label('Ngày thanh toán dự kiến'),
                    DatePicker::make('last_payment_date')->label('Ngày thanh toán gần nhất'),
                    Toggle::make('does_not_pay')
                        ->label('Không thanh toán')
                        ->helperText('Bật nếu Store không thanh toán hoa hồng. Trang Theo dõi Store sẽ hiện dấu X đỏ.')
                        ->columnSpanFull(),
                ]),
            'orders' => Section::make('Đơn hàng')
                ->columns(2)
                ->schema([
                    DatePicker::make('first_order_at')->label('Đơn đầu tiên'),
                    DatePicker::make('last_order_at')->label('Đơn gần nhất'),
                ]),
            'operations' => Section::make('Ads & vận hành')
                ->columns(2)
                ->schema([
                    DatePicker::make('ads_started_at')->label('Ngày chạy Ads'),
                    Toggle::make('has_running_ads')->label('Đang chạy Ads'),
                    Toggle::make('account_locked')->label('Tài khoản bị khóa'),
                    Toggle::make('affiliate_link_changed')->label('Affiliate Link đã đổi'),
                ]),
            'reminders' => Section::make('Nhắc thanh toán')
                ->columns(2)
                ->schema([
                    Text::make(PaymentReminderService::AUTOMATIC_REMINDERS_PAUSED_MESSAGE)
                        ->visible(fn (?Store $record): bool => $record instanceof Store
                            && app(PaymentReminderService::class)->shouldPauseAutomaticReminders($record))
                        ->columnSpanFull(),
                    Toggle::make('auto_reminder_enabled')
                        ->label('Tự động gửi email nhắc')
                        ->default(true)
                        ->helperText('Bật sẵn khi tạo Store. Gửi đúng ngày nhắc mỗi tháng, tới email đối tác. Thiếu email đối tác hoặc chưa có ngày nhắc thì không gửi.')
                        ->columnSpanFull(),
                    TextInput::make('reminder_day_1')
                        ->label('Ngày nhắc lần 1')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(31)
                        ->helperText('Ngày trong tháng (1–31). Ví dụ: 5'),
                    TextInput::make('reminder_day_2')
                        ->label('Ngày nhắc lần 2')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(31)
                        ->helperText('Ví dụ: 15'),
                    TextInput::make('reminder_day_3')
                        ->label('Ngày nhắc lần 3')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(31)
                        ->helperText('Ví dụ: 25'),
                ]),
            'notes' => Section::make('Ghi chú')
                ->schema([
                    Textarea::make('notes')->label('Ghi chú nội bộ')->rows(3)->columnSpanFull(),
                ]),
        ];

        return $schema
            ->columns(['default' => 1, 'lg' => 2])
            ->components([
                Group::make([$sections['store'], $sections['login'], $sections['orders']]),
                Group::make([$sections['payment'], $sections['reminders'], $sections['operations']]),
                $sections['notes']->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return static::applyAccountTablePageSize($table)
            ->columns([
                StoreNameDisplay::column(TextColumn::make('name')->label('Tên Store')->searchable()->sortable()->weight('medium')),
                TextColumn::make('network.name')->label('Mạng lưới')->badge()->placeholder('—'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('evaluation_status')
                    ->label('Đánh giá')
                    ->badge()
                    ->formatStateUsing(fn (?EvaluationStatus $state): string => $state?->getLabel() ?? '—'),
                TextColumn::make('commission_rate')->label('Tỷ lệ hoa hồng')->suffix('%')->placeholder('—'),
                TextColumn::make('payment_term_days')->label('Net')->placeholder('—'),
                TextColumn::make('next_payment_date')->label('Ngày thanh toán dự kiến')->date('d/m/Y')->sortable(),
                IconColumn::make('has_running_ads')->boolean()->label('Ads'),
                TextColumn::make('currency')->label('Tiền tệ')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('login_email')->label('Email đăng nhập')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('payment_method')->label('Thanh toán')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('coupon_website')->label('Website coupon')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('registered_at')->label('Ngày đăng ký')->date('d/m/Y')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ads_started_at')->label('Ngày chạy Ads')->date('d/m/Y')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Ngày tạo')->date('d/m/Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('registration_email')->label('Email đối tác')->toggleable(isToggledHiddenByDefault: true),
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
                ViewAction::make()
                    ->label('Xem chi tiết')
                    ->modalHeading(fn (Store $record): string => 'Chi tiết Store: '.$record->name)
                    ->modalWidth(Width::FiveExtraLarge)
                    ->mutateRecordDataUsing(fn (array $data): array => Arr::except($data, ['login_password'])),
                static::remindAction()->visible(fn (): bool => static::userCanManageData()),
                EditAction::make(),
                DeleteAction::make()->visible(fn (): bool => static::userCanManageData()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->visible(fn (): bool => static::userCanManageData()),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function remindAction(): Action
    {
        return Action::make('remind')
            ->label('Nhắc thanh toán')
            ->icon(Heroicon::OutlinedEnvelope)
            ->requiresConfirmation(fn (Store $record): bool => app(PaymentReminderService::class)->shouldPauseAutomaticReminders($record))
            ->modalHeading('Nhắc thanh toán')
            ->modalDescription(fn (Store $record): ?string => app(PaymentReminderService::class)->shouldPauseAutomaticReminders($record)
                ? PaymentReminderService::AUTOMATIC_REMINDERS_PAUSED_MESSAGE.' Bạn vẫn có thể gửi thủ công.'
                : null)
            ->modalSubmitActionLabel(fn (Store $record): string => app(PaymentReminderService::class)->shouldPauseAutomaticReminders($record)
                ? 'Vẫn gửi'
                : 'Gửi')
            ->fillForm(function (Store $record): array {
                $draft = app(PaymentReminderService::class)->draft($record);

                return [
                    'email_template_id' => $draft['template']?->id,
                    'to' => $draft['to'],
                    'subject' => $draft['subject'],
                    'body' => $draft['body'],
                    'unpaid' => Money::usd(app(StoreMetricsService::class)->forStore($record)['unpaid_usd']),
                    'when' => 'now',
                ];
            })
            ->schema([
                TextInput::make('unpaid')->disabled()->label('Hoa hồng chưa thanh toán'),
                Select::make('email_template_id')
                    ->label('Mẫu email')
                    ->options(fn (): array => app(PaymentReminderService::class)->templateOptions())
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(function (mixed $state, Set $set, Store $record): void {
                        $template = filled($state) ? EmailTemplate::query()->find($state) : null;
                        $draft = app(PaymentReminderService::class)->draft($record, $template);

                        $set('subject', $draft['subject']);
                        $set('body', $draft['body']);
                    }),
                TagsInput::make('to')
                    ->label('Gửi tới')
                    ->placeholder('email@brand.com')
                    ->splitKeys([',', 'Tab', 'Enter'])
                    ->nestedRecursiveRules(['required', 'email'])
                    ->required()
                    ->helperText('Mỗi email là một thẻ. Nhập thêm rồi nhấn Tab, Enter hoặc dấu phẩy.'),
                TextInput::make('subject')->label('Tiêu đề')->required(),
                Textarea::make('body')->label('Nội dung')->rows(12)->required(),
                Select::make('when')
                    ->label('Thời điểm gửi')
                    ->options([
                        'now' => 'Gửi ngay',
                        'later' => 'Lên lịch',
                    ])
                    ->default('now')
                    ->live()
                    ->required(),
                DateTimePicker::make('scheduled_for')
                    ->label('Gửi lúc')
                    ->native(false)
                    ->seconds(false)
                    ->displayFormat('d/m/Y H:i')
                    ->minDate(now())
                    ->visible(fn (Get $get): bool => $get('when') === 'later')
                    ->required(fn (Get $get): bool => $get('when') === 'later'),
            ])
            ->action(function (Store $record, array $data): void {
                $scheduledFor = ($data['when'] ?? 'now') === 'later'
                    ? Carbon::parse($data['scheduled_for'])
                    : null;

                try {
                    $log = app(PaymentReminderService::class)->send(
                        $record,
                        $data['to'],
                        $data['subject'],
                        $data['body'],
                        filled($data['email_template_id'] ?? null)
                            ? EmailTemplate::query()->find($data['email_template_id'])
                            : null,
                        trigger: $scheduledFor ? EmailTrigger::Schedule : EmailTrigger::Manual,
                        scheduledFor: $scheduledFor,
                    );
                } catch (\Throwable $exception) {
                    if ($exception->getMessage() === PaymentReminderService::MISSING_CONNECTION_MESSAGE) {
                        GmailConnection::notifyNotConnected();

                        return;
                    }

                    Notification::make()
                        ->title('Không gửi được email')
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title($log->status === EmailLogStatus::Scheduled
                        ? 'Đã lên lịch gửi email nhắc thanh toán'
                        : 'Đã gửi email nhắc thanh toán')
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

    public static function canCreate(): bool
    {
        return static::allowsEmployeeCreate('employees_can_create_stores');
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
        return ['name', 'website', 'coupon_website', 'coupon_url', 'registration_email', 'login_email', 'login_username'];
    }

    private static function paymentMethodUsesEmail(mixed $method): bool
    {
        if ($method instanceof PaymentMethod) {
            return $method->usesPayoutEmail();
        }

        return PaymentMethod::tryFrom((string) $method)?->usesPayoutEmail() ?? false;
    }
}
