<?php

namespace App\Filament\Actions;

use App\Models\User;
use App\Services\CommissionCsvService;
use App\Services\DataImportService;
use App\Services\PaymentCsvService;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;

class ImportFinanceCsvAction
{
    public static function commissions(): Action
    {
        return self::make(
            name: 'importCommissionsCsv',
            label: 'Nhập CSV',
            hint: 'Cột: Store, Ngày phát sinh (ngày/tháng/năm), Số tiền, Tiền tệ, Trạng thái (Chờ duyệt, Đã duyệt, Đang xử lý, Bị từ chối — không dùng Đã thanh toán), Mã đơn, Ghi chú. Tên Store phải trùng Store đã có. Nhận CSV hoặc Excel (.xlsx).',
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
            ->visible(fn (): bool => (Filament::auth()->user() instanceof User)
                && Filament::auth()->user()->canManageData())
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
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data, DataImportService $history) use ($importer, $noun, $name): void {
                $file = $data['file'];
                $type = $name === 'importCommissionsCsv' ? 'commissions' : 'payments';
                $stats = $history->run($type, $history->filename($file), fn (): array => $importer($file));
                DataImportService::notifyResult($noun, $stats);
            });
    }
}
