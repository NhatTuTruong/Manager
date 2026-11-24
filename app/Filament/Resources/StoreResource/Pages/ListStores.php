<?php

namespace App\Filament\Resources\StoreResource\Pages;

use App\Filament\Resources\StoreResource;
use App\Models\Store;
use App\Services\StoreCsvService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;

class ListStores extends ListRecords
{
    protected static string $resource = StoreResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Xuất CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(function (StoreCsvService $csv) {
                    $headers = $csv->headers();

                    return response()->streamDownload(function () use ($headers): void {
                        $out = fopen('php://output', 'w');
                        fwrite($out, "\xEF\xBB\xBF");
                        fputcsv($out, $headers);

                        Store::query()->with('network')->orderBy('name')->each(function (Store $store) use ($out): void {
                            fputcsv($out, [
                                $store->name,
                                $store->website,
                                $store->affiliate_link,
                                $store->network?->name,
                                $store->login_url,
                                $store->login_email,
                                $store->login_username,
                                '',
                                $store->registration_email,
                                $store->commission_rate,
                                $store->payment_term_days,
                                $store->currency,
                                $store->payment_method?->getLabel(),
                                $store->payment_email,
                                $store->status?->value,
                                optional($store->next_payment_date)?->format('d/m/Y'),
                                $store->notes,
                            ]);
                        });

                        fclose($out);
                    }, 'stores.csv');
                }),
            Action::make('import')
                ->label('Nhập CSV')
                ->modalHeading('Nhập CSV')
                ->modalSubmitActionLabel('Nhập')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->schema([
                    View::make('filament.forms.csv-sample-download')
                        ->viewData([
                            'url' => route('samples.stores'),
                            'hint' => 'Cột tiếng Việt theo file mẫu: thông tin Store, link/email/mật khẩu đăng nhập sàn, hoa hồng, phương thức thanh toán. PayPal / Wise / Payoneer điền Email thanh toán. Ngày dùng dd/mm/yyyy.',
                        ]),
                    FileUpload::make('file')
                        ->label('Tệp CSV / Excel')
                        ->acceptedFileTypes([
                            'text/csv',
                            'text/plain',
                            'application/vnd.ms-excel',
                            'application/csv',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/octet-stream',
                        ])
                        ->disk('local')
                        ->directory('imports')
                        ->required(),
                ])
                ->action(function (array $data, StoreCsvService $csv): void {
                    $count = $csv->importUploaded($data['file'] ?? null);

                    if ($count === 0) {
                        Notification::make()
                            ->title('Không nhập được Store nào')
                            ->body('Kiểm tra cột Tên Store trên file mẫu.')
                            ->warning()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title("Đã nhập {$count} Store")
                        ->success()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
