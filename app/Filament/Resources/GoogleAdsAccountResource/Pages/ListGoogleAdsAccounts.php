<?php

namespace App\Filament\Resources\GoogleAdsAccountResource\Pages;

use App\Filament\Actions\ImportGoogleAdsCsvAction;
use App\Filament\Resources\GoogleAdsAccountResource;
use App\Models\GoogleAdsAccount;
use App\Services\GoogleAdsAutoSyncService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListGoogleAdsAccounts extends ListRecords
{
    protected static string $resource = GoogleAdsAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncNow')
                ->label('Đồng bộ ngay')
                ->icon(Heroicon::OutlinedArrowPath)
                ->schema([
                    CheckboxList::make('account_ids')
                        ->label('Tài khoản Ads cần lấy dữ liệu')
                        ->options(fn (): array => GoogleAdsAccount::query()
                            ->where('is_active', true)
                            ->whereNotNull('customer_id')
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (GoogleAdsAccount $account): array => [
                                $account->id => $account->name.' ('.$account->customer_id.')',
                            ])
                            ->all())
                        ->default(fn (): array => GoogleAdsAccount::query()
                            ->where('auto_sync_enabled', true)
                            ->pluck('id')
                            ->all())
                        ->required()
                        ->bulkToggleable(),
                ])
                ->action(function (array $data, GoogleAdsAutoSyncService $sync): void {
                    $ids = array_map('intval', $data['account_ids'] ?? []);
                    $result = $sync->sync($ids);
                    $ok = $result['files'] > 0
                        || str_starts_with($result['message'], 'Không có')
                        || str_starts_with($result['message'], 'Đã nhập')
                        || str_starts_with($result['message'], 'Đã đồng bộ');

                    Notification::make()
                        ->title($result['message'])
                        ->{$ok ? 'success' : 'danger'}()
                        ->send();
                }),
            ImportGoogleAdsCsvAction::make(),
            CreateAction::make()->label('Thêm tài khoản Google Ads'),
        ];
    }
}
