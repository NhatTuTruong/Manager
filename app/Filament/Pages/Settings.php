<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Models\AppSetting;
use App\Models\Currency;
use App\Models\User;
use App\Services\CurrencyConverter;
use App\Support\TableUserDisplay;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * @property-read Schema $form
 */
class Settings extends Page
{
    use ChecksSidebarPermission;

    protected static ?string $permissionKey = 'settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::System;

    protected static ?string $navigationLabel = 'Cài đặt';

    protected static ?string $title = 'Cài đặt hệ thống';

    protected static ?int $navigationSort = 99;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $settings = AppSetting::current()->only([
            'loss_warning_usd',
            'loss_stop_usd',
            'roi_scale_up_percent',
            'no_order_warning_days',
            'base_currency',
            'usd_vnd_rate',
            'reminder_days',
            'auto_reminders_enabled',
            'show_table_avatars',
            'employees_can_create_stores',
        ]);

        $this->form->fill([
            ...$settings,
            'usd_reference_rate' => 1,
            'currency_usd_rates' => Currency::query()
                ->whereIn('code', Currency::configurableUsdRateCodes())
                ->pluck('usd_rate', 'code')
                ->all(),
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Cài đặt')
                ->contained(false)
                ->tabs([
                    Tab::make('Đánh giá')->schema([
                        Section::make('Ngưỡng đánh giá Store')->columns(2)->schema([
                            TextInput::make('loss_warning_usd')->numeric()->prefix('$')->label('Cảnh báo khi lỗ trên'),
                            TextInput::make('loss_stop_usd')->numeric()->prefix('$')->label('Đề xuất dừng khi lỗ trên'),
                            TextInput::make('roi_scale_up_percent')->numeric()->suffix('%')->label('Đẩy mạnh khi ROI trên'),
                            TextInput::make('no_order_warning_days')->numeric()->suffix('ngày')->label('Cảnh báo chưa có đơn sau'),
                        ]),
                    ]),
                    Tab::make('Thanh toán & tiền tệ')->schema([
                        Section::make('Nhắc thanh toán & tiền tệ')->columns(2)->schema([
                            TextInput::make('base_currency')->label('Tiền tệ gốc')->default('USD')->maxLength(8),
                            TagsInput::make('reminder_days')->label('Ngày nhắc hằng tháng')->placeholder('15, 30'),
                            Toggle::make('auto_reminders_enabled')
                                ->label('Bật tự động gửi email nhắc theo lịch')
                                ->columnSpanFull(),
                        ]),
                        Section::make('Tỷ giá quy đổi')->columns(2)->schema([
                            TextInput::make('usd_reference_rate')
                                ->label('USD (mốc quy đổi)')
                                ->prefix('1 USD =')
                                ->suffix('USD')
                                ->disabled()
                                ->dehydrated(false),
                            TextInput::make('usd_vnd_rate')
                                ->label('Tỷ giá USD / VNĐ')
                                ->numeric()
                                ->required()
                                ->minValue(1)
                                ->maxValue(9999999999.99)
                                ->prefix('1 USD =')
                                ->suffix('₫')
                                ->helperText('Dùng khi hiển thị bằng VNĐ và khi quy đổi khoản VND sang USD.'),
                            ...array_map(
                                fn (string $code): TextInput => TextInput::make('currency_usd_rates.'.$code)
                                    ->label('Tỷ giá '.$code.' / USD')
                                    ->numeric()
                                    ->minValue(0.00000001)
                                    ->maxValue(9999999999)
                                    ->prefix('1 '.$code.' =')
                                    ->suffix('USD')
                                    ->placeholder('Chưa cài đặt'),
                                Currency::configurableUsdRateCodes(),
                            ),
                        ]),
                    ]),
                    Tab::make('Hiển thị')->schema([
                        Section::make('Cột Người tạo & Nhân viên')->schema([
                            Toggle::make('show_table_avatars')
                                ->label('Hiển thị ảnh đại diện')
                                ->helperText('Bật: hiện ảnh đại diện (hover để xem tên). Tắt: chỉ hiện tên tài khoản. Áp dụng riêng cho tài khoản đang đăng nhập.')
                                ->default(true),
                        ]),
                    ]),
                    Tab::make('Nhân viên')->schema([
                        Section::make('Quyền tạo dữ liệu')->schema([
                            Toggle::make('employees_can_create_stores')
                                ->label('Cho phép nhân viên tạo Store')
                                ->helperText('Bật: tài khoản Nhân viên (Quản lý) được tạo Store mới. Tắt: chỉ Quản trị viên được tạo Store.')
                                ->default(true),
                        ]),
                    ])->visible(fn (): bool => auth()->user()?->isAdmin() ?? false),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Lưu cài đặt')
                            ->submit('save'),
                    ])->alignment(Alignment::Start),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $data['reminder_days'] = collect($data['reminder_days'] ?? [])
            ->map(fn ($day) => (int) $day)
            ->filter()
            ->values()
            ->all();

        $rates = $data['currency_usd_rates'] ?? [];
        unset($data['currency_usd_rates']);

        $user = auth()->user();

        if (! $user instanceof User || ! $user->isAdmin()) {
            unset($data['employees_can_create_stores']);
        }

        DB::transaction(function () use ($data, $rates): void {
            AppSetting::current()->update($data);

            if (array_key_exists('employees_can_create_stores', $data)) {
                AppSetting::withoutGlobalScopes()->update([
                    'employees_can_create_stores' => (bool) $data['employees_can_create_stores'],
                ]);
            }

            foreach (Currency::configurableUsdRateCodes() as $code) {
                $rate = $rates[$code] ?? null;

                if (blank($rate)) {
                    continue;
                }

                Currency::query()
                    ->firstOrNew(['code' => $code], ['name' => $code])
                    ->fill(['usd_rate' => $rate])
                    ->save();
            }
        });

        Cache::forget(CurrencyConverter::ratesCacheKey());
        TableUserDisplay::flush();
        $this->mount();

        Notification::make()->title('Đã lưu cài đặt')->success()->send();
    }
}
