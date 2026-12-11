<?php

namespace App\Filament\Resources\WorkScheduleResource\Pages;

use App\Filament\Concerns\InteractsWithPeriodFilter;
use App\Filament\Resources\WorkScheduleResource;
use App\Services\DataImportService;
use App\Services\WorkScheduleCsvService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListWorkSchedules extends ListRecords
{
    use InteractsWithPeriodFilter;

    protected static string $resource = WorkScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->importAction(),
            CreateAction::make()->visible(fn (): bool => WorkScheduleResource::canCreate()),
        ];
    }

    private function importAction(): Action
    {
        return Action::make('importWorkSchedulesCsv')
            ->label('Nhập CSV')
            ->visible(fn (): bool => WorkScheduleResource::canCreate())
            ->modalHeading('Nhập lịch làm việc')
            ->modalSubmitActionLabel('Nhập')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->schema([
                View::make('filament.forms.csv-sample-download')
                    ->viewData([
                        'url' => route('samples.work-schedules'),
                        'hint' => 'Cột: Nhân viên, Ngày (ngày/tháng/năm), Ca làm (Cả ngày, Ca sáng, Ca chiều, Tùy chọn giờ, Nghỉ), Giờ bắt đầu, Giờ kết thúc, Thu nhập (USD, có thể trống), Ghi chú. Ca tùy chọn giờ bắt buộc có giờ bắt đầu và giờ kết thúc. Một nhân viên không được trùng ngày. Nếu file có lỗi, không có lịch nào được thêm. Nhận CSV hoặc Excel (.xlsx).',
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
            ->action(function (array $data, WorkScheduleCsvService $csv, DataImportService $history): void {
                $file = $data['file'];
                $stats = $history->run(
                    'work_schedules',
                    $history->filename($file),
                    fn (): array => $csv->importUploaded($file),
                );
                $note = ($stats['invalid'] ?? 0) > 0
                    ? 'Không có lịch nào được thêm vì file có lỗi.'
                    : null;

                DataImportService::notifyResult('lịch làm việc', $stats, $history->filename($file), $history->fileSize($file), $note);
            });
    }

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => $this->applyPeriodFilter($query, 'work_date'));
    }
}
