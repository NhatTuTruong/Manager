<?php

namespace App\Services;

use App\Filament\Resources\DataImportResource;
use App\Models\DataImport;
use App\Support\Tenancy;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class DataImportService
{
    public const TABLES = ['stores', 'affiliate_networks', 'commissions', 'payments', 'google_ads_accounts', 'google_ads_campaigns', 'ad_costs', 'work_schedules'];

    /** @var list<array{table: string, id: int, before: array<string, mixed>|null, after: array<string, mixed>}>|null */
    private ?array $changes = null;

    /** @var array<int, array<string, mixed>> */
    private array $before = [];

    public function filename(mixed $file): string
    {
        if (! $file instanceof TemporaryUploadedFile) {
            throw ValidationException::withMessages(['file' => 'Vui lòng tải lên tệp cần nhập.']);
        }

        return $file->getClientOriginalName();
    }

    public function fileSize(mixed $file): int
    {
        if (is_array($file)) {
            $file = $file[0] ?? null;
        }

        if ($file instanceof TemporaryUploadedFile) {
            return (int) $file->getSize();
        }

        if (is_string($file) && is_file($file)) {
            return (int) filesize($file);
        }

        return 0;
    }

    public static function formatFileSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1_048_576) {
            return ((int) round($bytes / 1024)).' KB';
        }

        return number_format($bytes / 1_048_576, 1).' MB';
    }

    /**
     * @return array<string, int|string>
     */
    public static function summaryRows(string $filename, int $bytes, mixed $result): array
    {
        $rows = is_array($result) ? (int) ($result['rows'] ?? 0) : 0;
        $duplicates = is_array($result) ? (int) ($result['duplicates'] ?? 0) : 0;
        $invalid = is_array($result) ? (int) ($result['invalid'] ?? count(self::errorsFromResult($result))) : 0;
        $valid = is_array($result) ? (int) ($result['valid'] ?? 0) : 0;

        return [
            'Tên file' => $filename,
            'Dung lượng' => self::formatFileSize($bytes),
            'Tổng số dòng' => $rows,
            'Dữ liệu hợp lệ' => $valid,
            'Dữ liệu lỗi' => $invalid,
            'Dữ liệu trùng lặp' => $duplicates,
        ];
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $importer
     * @return TResult
     */
    public function run(string $type, string $filename, Closure $importer): mixed
    {
        if ($this->changes !== null || ! isset(DataImport::TYPES[$type])) {
            throw new DomainException('Lượt nhập không hợp lệ.');
        }

        $this->changes = [];

        try {
            // Workspace chung: import ghi vào dữ liệu chung, vẫn lưu user_id người nhập để truy vết.
            return DB::transaction(function () use ($type, $filename, $importer): mixed {
                $result = $importer();
                $records = array_unique(array_map(fn (array $change): string => $change['table'].':'.$change['id'], $this->changes));
                $errors = self::errorsFromResult($result);

                DataImport::query()->create([
                    'type' => $type,
                    'filename' => mb_substr(basename(str_replace('\\', '/', $filename)), 0, 255),
                    'affected_records' => count($records),
                    'changes' => $this->changes,
                    'errors' => $errors,
                    'user_id' => Tenancy::id(),
                ]);

                return $result;
            });
        } finally {
            $this->changes = null;
            $this->before = [];
        }
    }

    /**
     * @return list<array{line: int|null, message: string}>
     */
    public static function errorsFromResult(mixed $result): array
    {
        if (! is_array($result) || ! isset($result['errors']) || ! is_array($result['errors'])) {
            return [];
        }

        $errors = [];

        foreach ($result['errors'] as $error) {
            if (is_string($error) && trim($error) !== '') {
                $errors[] = ['line' => null, 'message' => trim($error)];

                continue;
            }

            if (! is_array($error)) {
                continue;
            }

            $message = trim((string) ($error['message'] ?? ''));

            if ($message === '') {
                continue;
            }

            $line = $error['line'] ?? null;
            $errors[] = [
                'line' => is_numeric($line) ? (int) $line : null,
                'message' => $message,
            ];
        }

        return $errors;
    }

    public static function notifyResult(string $noun, mixed $result, ?string $filename = null, ?int $bytes = null, ?string $note = null): void
    {
        if (($note === null || $note === '') && is_array($result) && filled($result['note'] ?? null)) {
            $note = (string) $result['note'];
        }

        $blocked = is_array($result) && ($result['blocked'] ?? false) === true;
        $saved = is_int($result)
            ? $result
            : (int) ($result['imported'] ?? ((int) ($result['valid'] ?? 0) + (int) ($result['duplicates'] ?? 0)));
        $errors = self::errorsFromResult($result);
        $errorCount = count($errors);
        $errorBody = $errorCount > 0
            ? "{$errorCount} dòng lỗi. Xem danh sách tại tab Nhập dữ liệu."
            : null;
        $detail = collect([$note, $errorBody])->filter()->implode(' ');
        $body = $filename === null
            ? ($detail !== '' ? $detail : null)
            : new HtmlString(view('filament.data-imports.summary', [
                'rows' => self::summaryRows($filename, $bytes ?? 0, $result),
                'note' => $detail !== '' ? $detail : null,
            ])->render());

        if ($blocked) {
            Notification::make()
                ->title('Tháng đã chốt')
                ->body($body ?? FinanceMonthService::IMPORT_BLOCKED_NOTE)
                ->danger()
                ->actions([
                    Action::make('viewDetails')
                        ->label('Xem chi tiết')
                        ->button()
                        ->url(DataImportResource::getUrl('index')),
                ])
                ->send();

            return;
        }

        if ($saved === 0) {
            Notification::make()
                ->title("Không nhập được {$noun} nào")
                ->body($body ?? 'Kiểm tra định dạng cột trên file mẫu.')
                ->warning()
                ->actions([
                    Action::make('viewDetails')
                        ->label('Xem chi tiết')
                        ->button()
                        ->url(DataImportResource::getUrl('index')),
                ])
                ->send();

            return;
        }

        Notification::make()
            ->title("Đã nhập {$saved} {$noun}")
            ->body($body)
            ->success()
            ->actions([
                Action::make('viewDetails')
                    ->label('Xem chi tiết')
                    ->button()
                    ->url(DataImportResource::getUrl('index')),
            ])
            ->send();
    }

    public function beforeSave(Model $model): void
    {
        if ($this->changes === null || ! $model->exists || ! in_array($model->getTable(), self::TABLES, true)) {
            return;
        }

        $row = $this->lockedRow($model->getTable(), (int) $model->getKey());

        if ($row === null) {
            throw new DomainException('Bản ghi đã bị xóa trong lúc nhập. Vui lòng thử lại.');
        }

        $this->before[spl_object_id($model)] = $row;
    }

    public function afterSave(Model $model): void
    {
        if ($this->changes === null || ! in_array($model->getTable(), self::TABLES, true)) {
            return;
        }

        $objectId = spl_object_id($model);
        $before = $this->before[$objectId] ?? null;
        unset($this->before[$objectId]);
        $id = (int) $model->getKey();
        $table = $model->getTable();
        $after = $this->lockedRow($table, $id);

        if ($after === null) {
            throw new DomainException('Không thể ghi lịch sử cho bản ghi vừa nhập.');
        }

        if ($before !== $after) {
            $this->changes[] = compact('table', 'id', 'before', 'after');
        }
    }

    public function restore(DataImport $import): void
    {
        DB::transaction(function () use ($import): void {
            $batch = DataImport::query()->lockForUpdate()->findOrFail($import->getKey());

            if ($batch->restored_at !== null || $batch->affected_records === 0) {
                throw new DomainException('Lượt nhập này không còn thay đổi để khôi phục.');
            }

            foreach (array_reverse($batch->changes) as $change) {
                $table = $change['table'];
                $id = $change['id'];
                $before = $change['before'];
                $after = $change['after'];

                if (! in_array($table, self::TABLES, true) || json_encode($this->lockedRow($table, $id), JSON_THROW_ON_ERROR) !== json_encode($after, JSON_THROW_ON_ERROR)) {
                    throw new DomainException('Có bản ghi đã thay đổi sau lượt nhập. Không có dữ liệu nào được khôi phục.');
                }

                if ($table === 'ad_costs') {
                    foreach (array_unique(array_filter([$before['period_month'] ?? null, $after['period_month'] ?? null])) as $month) {
                        if (app(AdCostArchiveService::class)->lockForChanges($month, $batch->user_id)) {
                            throw new DomainException('Lượt nhập có chi phí thuộc tháng đã chốt. Không thể khôi phục.');
                        }
                    }
                }

                $row = DB::table($table)->where('id', $id);

                if ($before !== null) {
                    $row->update(array_diff_key($before, ['id' => true]));
                } else {
                    $this->removeIgnoredReferences($table, $after);
                    $this->ensureNoReferences($table, $after);
                    $row->delete();
                }
            }

            $batch->update(['restored_at' => now(), 'restored_by' => Auth::id()]);
        }, 3);
    }

    /** @return array<string, mixed>|null */
    private function lockedRow(string $table, int $id): ?array
    {
        $row = DB::table($table)->where('id', $id)->lockForUpdate()->first();

        return $row ? (array) $row : null;
    }

    /** @param array<string, mixed> $row */
    private function removeIgnoredReferences(string $table, array $row): void
    {
        if ($table !== 'stores') {
            return;
        }

        DB::table('store_contacts')->where('store_id', $row['id'])->delete();
    }

    /** @param array<string, mixed> $row */
    private function ensureNoReferences(string $table, array $row): void
    {
        foreach (Schema::getTableListing(schemaQualified: false) as $relatedTable) {
            foreach (Schema::getForeignKeys($relatedTable) as $foreignKey) {
                if ($foreignKey['foreign_table'] !== $table) {
                    continue;
                }

                $references = DB::table($relatedTable);

                foreach ($foreignKey['columns'] as $index => $column) {
                    $references->where($column, $row[$foreignKey['foreign_columns'][$index]]);
                }

                if ($references->lockForUpdate()->first() !== null) {
                    throw new DomainException('Bản ghi do lượt nhập tạo đang được dữ liệu khác sử dụng. Không có dữ liệu nào được khôi phục.');
                }
            }
        }
    }
}
