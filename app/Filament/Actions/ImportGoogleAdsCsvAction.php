<?php

namespace App\Filament\Actions;

use App\Models\GoogleAdsAccount;
use App\Models\User;
use App\Services\DataImportService;
use App\Services\GoogleAdsCsvService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class ImportGoogleAdsCsvAction
{
    public static function make(): Action
    {
        return Action::make('importGoogleAdsCsv')
            ->label('Nhập Excel Google Ads')
            ->visible(fn (): bool => (Filament::auth()->user() instanceof User)
                && Filament::auth()->user()->canManageData())
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->schema([
                FileUpload::make('file')
                    ->label('Tệp Excel (.xlsx)')
                    ->helperText('Xuất Báo cáo chiến dịch từ Google Ads (xlsx): Chiến dịch, Chi phí, Số lượt hiển thị, Lượt nhấp, CPC, CTR, Mã đơn vị tiền tệ.')
                    ->acceptedFileTypes([
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'application/vnd.ms-excel',
                        'application/octet-stream',
                        'text/csv',
                        'text/plain',
                    ])
                    ->storeFiles(false)
                    ->required(),
                Select::make('google_ads_account_id')
                    ->label('Tài khoản Google Ads')
                    ->options(fn (): array => GoogleAdsAccount::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->placeholder('Tự nhận từ Customer ID nếu có trong file')
                    ->searchable(),
                Toggle::make('auto_match_store')
                    ->label('Tự gắn Store khi tên Campaign chứa tên Store')
                    ->default(true),
            ])
            ->action(function (array $data, GoogleAdsCsvService $csv, DataImportService $history): void {
                $file = $data['file'];
                $stats = $history->run('google_ads', $history->filename($file), fn (): array => $csv->importUploaded(
                    $file,
                    filled($data['google_ads_account_id'] ?? null) ? (int) $data['google_ads_account_id'] : null,
                    (bool) ($data['auto_match_store'] ?? true),
                ));

                $body = "Campaign mới: {$stats['campaigns']} · Chi phí: {$stats['costs']}";

                if ($stats['skipped_unmapped'] > 0) {
                    $body .= " · Chưa gắn Store: {$stats['skipped_unmapped']} (đã lưu, gắn Store để đưa vào báo cáo)";
                }

                if (($stats['missing_rate'] ?? 0) > 0) {
                    $body .= " · Thiếu tỷ giá: {$stats['missing_rate']} (chi phí đã lưu, chưa quy USD)";
                }

                $errorCount = count($stats['errors'] ?? []);

                if ($errorCount > 0) {
                    $body .= " · {$errorCount} dòng lỗi. Xem danh sách tại tab Nhập dữ liệu.";
                }

                Notification::make()
                    ->title('Đã nhập Excel Google Ads')
                    ->body($body)
                    ->success()
                    ->send();
            });
    }
}
