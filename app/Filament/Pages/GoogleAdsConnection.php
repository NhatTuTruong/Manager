<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Models\AppSetting;
use App\Services\GoogleAdsAutoSyncService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Cache;

/**
 * @property-read Schema $form
 */
class GoogleAdsConnection extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::Advertising;

    protected static ?string $navigationLabel = 'Kết nối Google Ads';

    protected static ?string $title = 'Kết nối Google Ads';

    protected static ?int $navigationSort = 0;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    #[Unexposed]
    public function getSubheading(): string|Htmlable|null
    {
        return 'Kéo Campaign, chi phí, CTR, CPC thật từ đúng một hoặc nhiều tài khoản Google Ads đã chọn. Số liệu hôm nay trên Google Ads có thể trễ vài giờ.';
    }

    public function mount(): void
    {
        $settings = AppSetting::current();

        $this->form->fill([
            'google_ads_developer_token' => $settings->google_ads_developer_token,
            'google_ads_client_id' => $settings->google_ads_client_id,
            'google_ads_login_customer_id' => $settings->google_ads_login_customer_id,
            'redirect_uri' => url('/google-ads/oauth/callback'),
        ]);

        if (session('success')) {
            Notification::make()->title((string) session('success'))->success()->send();
        }

        if (session('error')) {
            Notification::make()->title((string) session('error'))->danger()->send();
        }
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin API')
                ->description('Cần Developer token (Google Ads API Center) và OAuth client. Redirect URI bên dưới dán vào Google Cloud OAuth.')
                ->columns(2)
                ->schema([
                    TextInput::make('google_ads_developer_token')
                        ->label('Developer token')
                        ->password()
                        ->revealable(),
                    TextInput::make('google_ads_client_id')->label('OAuth Client ID'),
                    TextInput::make('google_ads_client_secret')
                        ->label('OAuth Client secret')
                        ->password()
                        ->revealable()
                        ->helperText('Để trống nếu đã lưu và không muốn đổi.'),
                    TextInput::make('google_ads_login_customer_id')
                        ->label('MCC / Login Customer ID')
                        ->helperText('Tài khoản manager (nếu có). Để trống nếu đăng nhập thẳng tài khoản Ads.'),
                    TextInput::make('redirect_uri')
                        ->label('Redirect URI')
                        ->disabled()
                        ->dehydrated(false)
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
                            ->label('Lưu thông tin API')
                            ->submit('save'),
                    ])->alignment(Alignment::Start),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $settings = AppSetting::current();
        $payload = [
            'google_ads_developer_token' => $data['google_ads_developer_token'] ?? $settings->google_ads_developer_token,
            'google_ads_client_id' => $data['google_ads_client_id'] ?? null,
            'google_ads_login_customer_id' => preg_replace('/\D+/', '', (string) ($data['google_ads_login_customer_id'] ?? '')) ?: null,
        ];

        if (filled($data['google_ads_client_secret'] ?? null)) {
            $payload['google_ads_client_secret'] = $data['google_ads_client_secret'];
        }

        $settings->update($payload);

        Notification::make()->title('Đã lưu thông tin Google Ads API')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        $connected = AppSetting::current()->googleAdsApiReady();

        return [
            Action::make('connect')
                ->label($connected ? 'Kết nối lại Google' : 'Kết nối tài khoản Google Ads')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->url(url('/google-ads/oauth/redirect')),
            Action::make('syncNow')
                ->label('Đồng bộ ngay')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible($connected)
                ->action(function (GoogleAdsAutoSyncService $sync): void {
                    $result = $sync->sync();
                    $ok = str_starts_with($result['message'], 'Đã đồng bộ') || str_starts_with($result['message'], 'Đã nhập');

                    Notification::make()
                        ->title($result['message'])
                        ->{$ok ? 'success' : 'danger'}()
                        ->send();
                }),
            Action::make('disconnect')
                ->label('Ngắt kết nối API')
                ->color('danger')
                ->visible($connected)
                ->requiresConfirmation()
                ->action(function (): void {
                    $settings = AppSetting::current();
                    Cache::forget('google-ads-access-token:'.sha1((string) $settings->google_ads_refresh_token));
                    $settings->forceFill([
                        'google_ads_refresh_token' => null,
                        'google_ads_connected_email' => null,
                        'google_ads_connected_at' => null,
                    ])->save();

                    Notification::make()->title('Đã ngắt kết nối Google Ads API')->success()->send();
                }),
        ];
    }
}
