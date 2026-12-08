<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Models\GmailAccount;
use App\Services\PaymentReminderService;
use App\Support\Brand;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class GmailConnection extends Page
{
    use ChecksSidebarPermission;

    protected static ?string $permissionKey = 'gmail_connection';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAtSymbol;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Automation;

    protected static ?string $navigationLabel = 'Kết nối Gmail';

    protected static ?string $title = 'Kết nối Gmail';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.gmail-connection';

    public static function notifyNotConnected(): void
    {
        Notification::make()
            ->title('Chưa kết nối Gmail')
            ->body(PaymentReminderService::MISSING_CONNECTION_MESSAGE)
            ->warning()
            ->persistent()
            ->actions([
                Action::make('openGmailConnection')
                    ->label('Kết nối Gmail')
                    ->url(static::getUrl())
                    ->button(),
            ])
            ->send();
    }

    #[Unexposed]
    public function getSubheading(): string|Htmlable|null
    {
        return 'Hộp thư dùng để gửi nhắc thanh toán.';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'accounts' => GmailAccount::query()->orderByDesc('is_default')->orderByDesc('connected_at')->get(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')
                ->label('Thêm hộp thư Gmail')
                ->icon(Heroicon::OutlinedPlus)
                ->schema($this->mailboxForm())
                ->action(function (array $data): void {
                    $password = GmailAccount::normalizeAppPassword((string) $data['app_password']);

                    $account = GmailAccount::query()->updateOrCreate(
                        ['email' => $data['email']],
                        [
                            'name' => $data['name'] ?: $data['email'],
                            'app_password' => $password,
                            'is_active' => true,
                            'last_error' => null,
                            'connected_at' => now(),
                        ],
                    );

                    if ($data['is_default'] ?? true) {
                        $account->markAsDefault();
                    } elseif (! GmailAccount::query()->where('is_default', true)->exists()) {
                        $account->markAsDefault();
                    }

                    Notification::make()
                        ->title('Đã lưu hộp thư '.$account->email)
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * @return array<int, Component>
     */
    private function mailboxForm(): array
    {
        return [
            TextInput::make('email')
                ->label('Gmail')
                ->email()
                ->required()
                ->maxLength(255),
            TextInput::make('name')
                ->label('Tên hiển thị')
                ->maxLength(255)
                ->placeholder(Brand::name()),
            TextInput::make('app_password')
                ->label('Mật khẩu ứng dụng')
                ->password()
                ->revealable()
                ->required()
                ->helperText('Dán mật khẩu ứng dụng 16 ký tự của Gmail.'),
            Toggle::make('is_default')
                ->label('Dùng làm hộp thư gửi mặc định')
                ->default(true),
        ];
    }

    public function disconnect(int $accountId): void
    {
        $account = GmailAccount::query()->findOrFail($accountId);
        $account->delete();

        Notification::make()->title("Đã xóa hộp thư {$account->email}")->success()->send();
    }

    public function makeDefault(int $accountId): void
    {
        GmailAccount::query()->findOrFail($accountId)->markAsDefault();

        Notification::make()->title('Đã đặt làm hộp thư gửi mặc định.')->success()->send();
    }
}
