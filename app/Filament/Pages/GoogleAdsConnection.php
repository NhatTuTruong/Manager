<?php

namespace App\Filament\Pages;

use App\Enums\NavGroup;
use App\Filament\Concerns\ChecksSidebarPermission;
use App\Models\AppSetting;
use App\Support\GoogleAdsScript;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

/**
 * Shows the endpoint, secret key and ready-to-paste Google Ads Script that pushes campaign costs here.
 *
 * @property-read Schema $form
 */
class GoogleAdsConnection extends Page
{
    use ChecksSidebarPermission;

    protected static ?string $permissionKey = 'google_ads_connection';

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
        return 'Dán Google Ads Script bên dưới vào tài khoản Google Ads (hoặc MCC). Script tự gửi chi phí theo Campaign và CPC trung bình của từng từ khóa về web mỗi giờ.';
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin nhận dữ liệu')
                ->columns(2)
                ->schema([
                    TextInput::make('endpoint')
                        ->label('Endpoint')
                        ->readOnly()
                        ->dehydrated(false)
                        ->copyable(copyMessage: 'Đã sao chép'),
                    TextInput::make('secret')
                        ->label('Khóa bí mật (X-Api-Secret)')
                        ->readOnly()
                        ->dehydrated(false)
                        ->password()
                        ->revealable()
                        ->copyable(copyMessage: 'Đã sao chép')
                        ->helperText('Đổi khóa bằng nút “Tạo khóa mới”, sau đó dán lại script vào Google Ads.'),
                ]),
            Section::make('Cách cài đặt')
                ->schema([
                    Text::make('1. Trong Google Ads (tài khoản MCC hoặc tài khoản thường): Công cụ → Thao tác hàng loạt → Tập lệnh → dấu “+”.'),
                    Text::make('2. Xóa nội dung mẫu, dán toàn bộ script bên dưới, bấm “Ủy quyền” để cấp quyền.'),
                    Text::make('3. Chạy thử một lần để tài khoản xuất hiện trên web. Vào Tài khoản Google Ads, bật “Nhận dữ liệu từ Script”, rồi chạy lại. Nếu Nhật ký có “ignored_disabled”:true thì tài khoản chưa bật nhận dữ liệu.'),
                    Text::make('4. Lưu, rồi đặt Tần suất “Hằng giờ”. Script lấy '.GoogleAdsScript::SYNC_DAYS.' ngày gần nhất mỗi lần chạy, gồm chi phí Campaign và CPC trung bình của từng từ khóa. Nếu vừa cập nhật script, hãy sao chép lại và chạy một lần.'),
                    Text::make('Campaign được gán Store khi tên Campaign chứa tên Store. Campaign chưa khớp Store sẽ được lưu nhưng chưa tính chi phí.'),
                ]),
            Section::make('Google Ads Script')
                ->schema([
                    Textarea::make('script')
                        ->hiddenLabel()
                        ->readOnly()
                        ->dehydrated(false)
                        ->rows(24)
                        ->extraInputAttributes(['class' => 'font-mono text-xs', 'spellcheck' => 'false'])
                        ->hintAction(
                            Action::make('copyScript')
                                ->label('Sao chép script')
                                ->icon(Heroicon::OutlinedClipboardDocument)
                                ->alpineClickHandler("window.navigator.clipboard.writeText(\$wire.data.script).then(() => \$tooltip('Đã sao chép', { theme: \$store.theme, timeout: 2000 }))"),
                        ),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('regenerateSecret')
                ->label('Tạo khóa mới')
                ->icon(Heroicon::OutlinedKey)
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('Script đang chạy với khóa cũ sẽ bị từ chối. Bạn cần dán lại script mới vào Google Ads.')
                ->action(function (): void {
                    AppSetting::current()->update(['google_ads_script_secret' => Str::random(40)]);
                    $this->fillForm();

                    Notification::make()->title('Đã tạo khóa mới, hãy dán lại script vào Google Ads')->success()->send();
                }),
        ];
    }

    private function fillForm(): void
    {
        $settings = AppSetting::current();

        if (blank($settings->google_ads_script_secret)) {
            $settings->update(['google_ads_script_secret' => Str::random(40)]);
        }

        $endpoint = route('api.ads.ingest');
        $secret = (string) $settings->google_ads_script_secret;

        $this->form->fill([
            'endpoint' => $endpoint,
            'secret' => $secret,
            'script' => GoogleAdsScript::render($endpoint, $secret),
        ]);
    }
}
