<?php

namespace App\Filament\Actions;

use App\Services\CommissionCsvService;
use App\Services\PaymentCsvService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;

class ImportFinanceCsvAction
{
    public static function commissions(): Action
    {
        return self::make(
            name: 'importCommissionsCsv',
            label: 'Nhập CSV',
            hint: 'Cột: Store, Ngày phát sinh (dd/mm/yyyy), Số tiền, Tiền tệ, Trạng thái, Mã đơn, Ghi chú. Tên Store phải trùng Store đã có. Nhận CSV hoặc Excel (.xlsx).',
            sampleUrl: route('samples.commissions'),
            importer: fn (mixed $file): array => app(CommissionCsvService::class)->importUploaded($file),
            noun: 'hoa hồng',
        );
    }

    public static function payments(): Action
    {
        return self::make(
            name: 'importPaymentsCsv',
            label: 'Nhập CSV',
            hint: 'Cột: Store, Ngày nhận (dd/mm/yyyy), Số tiền, Tiền tệ, Phương thức, Mã giao dịch, Ghi chú. Tên Store phải trùng Store đã có. Nhận CSV hoặc Excel (.xlsx).',
            sampleUrl: route('samples.payments'),
            importer: fn (mixed $file): array => app(PaymentCsvService::class)->importUploaded($file),
            noun: 'thanh toán',
        );
    }

    /**
     * @param  Closure(mixed): array{imported: int, skipped: int}  $importer
     */
    private static function make(
        string $name,
        string $label,
        string $hint,
        string $sampleUrl,
        Closure $importer,
        string $noun,
    ): Action {
        return Action::make($name)
            ->label($label)
            ->modalHeading($label)
            ->modalSubmitActionLabel('Nhập')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->schema([
                View::make('filament.forms.csv-sample-download')
                    ->viewData([
                        'url' => $sampleUrl,
                        'hint' => $hint,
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
            ->action(function (array $data) use ($importer, $noun): void {
                $stats = $importer($data['file'] ?? null);
                $skipped = $stats['skipped'] > 0
                    ? "Bỏ qua {$stats['skipped']} dòng (thiếu Store hoặc dữ liệu)."
                    : null;

                if ($stats['imported'] === 0) {
                    Notification::make()
                        ->title('Không nhập được dòng nào')
                        ->body($skipped ?? 'Kiểm tra tên Store và định dạng cột trên file mẫu.')
                        ->warning()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title("Đã nhập {$stats['imported']} {$noun}")
                    ->body($skipped)
                    ->success()
                    ->send();
            });
    }
}
