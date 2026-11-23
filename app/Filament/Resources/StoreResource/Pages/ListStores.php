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
                        fputcsv($out, $headers);

                        Store::query()->with('network')->orderBy('name')->each(function (Store $store) use ($out): void {
                            fputcsv($out, [
                                $store->name,
                                $store->website,
                                $store->affiliate_link,
                                $store->network?->name,
                                $store->registration_email,
                                $store->login_username,
                                $store->commission_rate,
                                $store->payment_term_days,
                                $store->currency,
                                $store->status?->value,
                                optional($store->next_payment_date)?->format('Y-m-d'),
                                $store->notes,
                            ]);
                        });

                        fclose($out);
                    }, 'stores.csv');
                }),
            Action::make('import')
                ->label('Nhập CSV')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->schema([
                    FileUpload::make('file')
                        ->label('Tệp CSV')
                        ->acceptedFileTypes([
                            'text/csv',
                            'text/plain',
                            'application/vnd.ms-excel',
                        ])
                        ->disk('local')
                        ->directory('imports')
                        ->required(),
                ])
                ->action(function (array $data, StoreCsvService $csv): void {
                    $count = $csv->importUploaded($data['file']);

                    Notification::make()
                        ->title("Đã nhập {$count} Store")
                        ->success()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
