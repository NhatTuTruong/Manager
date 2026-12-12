<?php

namespace App\Filament\Actions;

use App\Filament\Resources\AdCostResource;
use App\Models\GoogleAdsAccount;
use App\Services\DataImportService;
use App\Services\GoogleAdsCsvService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;

class ImportGoogleAdsCsvAction
{
    public static function make(): Action
    {
        return Action::make('importGoogleAdsCsv')
            ->label('Nhập Excel Google Ads')
            ->visible(fn (): bool => AdCostResource::canCreate())
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->schema([
                View::make('filament.forms.csv-sample-download')
                    ->viewData([
                        'url' => null,
                        'hint' => 'Xuất Báo cáo chiến dịch từ Google Ads (xlsx): Chiến dịch, Chi phí, Số lượt hiển thị, Lượt nhấp, CPC, CTR, Mã đơn vị tiền tệ.',
                    ]),
                FileUpload::make('file')
                    ->label('Tệp Excel (.xlsx)')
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

                $note = "Campaign mới: {$stats['campaigns']} · Chi phí: {$stats['costs']}";

                if ($stats['skipped_unmapped'] > 0) {
                    $note .= " · Chưa gắn Store: {$stats['skipped_unmapped']} (đã lưu, gắn Store để đưa vào báo cáo)";
                }

                if (($stats['missing_rate'] ?? 0) > 0) {
                    $note .= " · Thiếu tỷ giá: {$stats['missing_rate']} (chi phí đã lưu, chưa quy USD)";
                }

                DataImportService::notifyResult(
                    'dòng Google Ads',
                    $stats,
                    $history->filename($file),
                    $history->fileSize($file),
                    $note,
                );
            });
    }
}
