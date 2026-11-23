<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Models\AppSetting;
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
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;

/**
 * @property-read Schema $form
 */
class Settings extends Page
{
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
        $this->form->fill(AppSetting::current()->only([
            'loss_warning_usd',
            'loss_stop_usd',
            'roi_scale_up_percent',
            'no_order_warning_days',
            'base_currency',
            'reminder_days',
            'auto_reminders_enabled',
        ]));
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ngưỡng đánh giá Store')->columns(2)->schema([
                TextInput::make('loss_warning_usd')->numeric()->prefix('$')->label('Cảnh báo khi lỗ trên'),
                TextInput::make('loss_stop_usd')->numeric()->prefix('$')->label('Đề xuất dừng khi lỗ trên'),
                TextInput::make('roi_scale_up_percent')->numeric()->suffix('%')->label('Đẩy mạnh khi ROI trên'),
                TextInput::make('no_order_warning_days')->numeric()->suffix('ngày')->label('Cảnh báo chưa có đơn sau'),
            ]),
            Section::make('Nhắc thanh toán & tiền tệ')->columns(2)->schema([
                TextInput::make('base_currency')->label('Tiền tệ gốc')->default('USD')->maxLength(8),
                TagsInput::make('reminder_days')->label('Ngày nhắc hằng tháng')->placeholder('15, 30'),
                Toggle::make('auto_reminders_enabled')
                    ->label('Bật tự động gửi email nhắc theo lịch')
                    ->columnSpanFull(),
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

        AppSetting::current()->update($data);

        Notification::make()->title('Đã lưu cài đặt')->success()->send();
    }
}
