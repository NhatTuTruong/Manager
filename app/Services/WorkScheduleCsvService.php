<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\WorkShift;
use App\Models\Scopes\AssigneeScope;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\StoreLookup;
use App\Support\Tenancy;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkScheduleCsvService
{
    /**
     * @return list<string>
     */
    public function headers(): array
    {
        return ['Nhân viên', 'Ngày', 'Ca làm', 'Giờ bắt đầu', 'Giờ kết thúc', 'Thu nhập', 'Ghi chú'];
    }

    public function downloadSample(): StreamedResponse
    {
        $headers = $this->headers();

        return response()->streamDownload(function () use ($headers): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            fputcsv($out, [
                'Nhân viên mẫu',
                now()->format('d/m/Y'),
                'Cả ngày',
                '',
                '',
                '150.00',
                'Dòng mẫu lịch làm việc',
            ]);
            fputcsv($out, [
                'Nhân viên mẫu',
                now()->addDay()->format('d/m/Y'),
                'Tùy chọn giờ',
                '08:00',
                '11:30',
                '',
                'Ca tùy chỉnh giờ',
            ]);
            fclose($out);
        }, 'mau-lich-lam-viec.csv');
    }

    /**
     * @return array{imported: int, errors: list<array{line: int, message: string}>, rows: int, valid: int, invalid: int, duplicates: int}
     */
    public function importUploaded(mixed $file): array
    {
        return $this->importFromPath(app(TabularImport::class)->resolvePath($file));
    }

    /**
     * @return array{imported: int, errors: list<array{line: int, message: string}>, rows: int, valid: int, invalid: int, duplicates: int}
     */
    public function importFromPath(string $path): array
    {
        $rows = app(TabularImport::class)->read($path);
        $header = array_shift($rows) ?: [];
        $map = $this->mapHeaders($header);

        if (! isset($map['employee']) || ! isset($map['work_date']) || ! isset($map['shift'])) {
            throw new \RuntimeException('File lịch làm việc cần cột Nhân viên, Ngày và Ca làm. Tải file mẫu để xem định dạng.');
        }

        $ownerId = Tenancy::id();

        if ($ownerId === null) {
            throw new \RuntimeException('Không xác định được người nhập lịch.');
        }

        $employees = $this->employeesByName();
        $actor = Auth::user();
        $payloads = [];
        $errors = [];
        $invalidLines = [];
        $rowCount = 0;
        $seen = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;

            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $rowCount++;
            $rowErrors = [];
            $employeeName = $this->cell($row, $map, 'employee');
            $employee = null;

            if ($employeeName === '') {
                $rowErrors[] = 'Thiếu tên nhân viên.';
            } else {
                $matches = $employees[$this->fold($employeeName)] ?? [];

                if ($matches === []) {
                    $rowErrors[] = 'Không tìm thấy nhân viên "'.$employeeName.'".';
                } elseif (count($matches) > 1) {
                    $rowErrors[] = 'Có nhiều nhân viên trùng tên "'.$employeeName.'".';
                } else {
                    $employee = $matches[0];

                    if ($actor instanceof User && ! $actor->isAdmin() && (int) $employee->id !== (int) $actor->id) {
                        $rowErrors[] = 'Chỉ được nhập lịch cho chính bạn.';
                        $employee = null;
                    }
                }
            }

            $dateRaw = $this->cell($row, $map, 'work_date');
            $date = $dateRaw === '' ? null : app(TabularImport::class)->parseDate($dateRaw);

            if ($dateRaw === '') {
                $rowErrors[] = 'Thiếu ngày.';
            } elseif ($date === null) {
                $rowErrors[] = 'Ngày không hợp lệ. Dùng định dạng ngày/tháng/năm (vd: 11/12/2026).';
            }

            $shiftRaw = $this->cell($row, $map, 'shift');
            $shift = $this->parseShift($shiftRaw);

            if ($shiftRaw === '') {
                $rowErrors[] = 'Thiếu ca làm.';
            } elseif (! $shift instanceof WorkShift) {
                $rowErrors[] = 'Ca làm "'.$shiftRaw.'" không hợp lệ. Dùng: Cả ngày, Ca sáng, Ca chiều, Tùy chọn giờ, Nghỉ.';
            }

            $start = $this->parseTime($this->cell($row, $map, 'start_time'));
            $end = $this->parseTime($this->cell($row, $map, 'end_time'));
            $startRaw = $this->cell($row, $map, 'start_time');
            $endRaw = $this->cell($row, $map, 'end_time');

            if ($shift === WorkShift::Custom) {
                if ($startRaw === '' || $endRaw === '') {
                    $rowErrors[] = 'Ca tùy chọn giờ cần nhập giờ bắt đầu và giờ kết thúc.';
                } elseif ($start === null || $end === null) {
                    $rowErrors[] = 'Giờ làm không hợp lệ. Dùng định dạng giờ:phút (vd: 08:00).';
                } elseif ($end <= $start) {
                    $rowErrors[] = 'Giờ kết thúc phải sau giờ bắt đầu.';
                }
            } elseif (($startRaw !== '' && $start === null) || ($endRaw !== '' && $end === null)) {
                $rowErrors[] = 'Giờ làm không hợp lệ. Dùng định dạng giờ:phút (vd: 08:00).';
            }

            $income = $this->parseIncome($this->cell($row, $map, 'income'));

            if ($income === false) {
                $rowErrors[] = 'Thu nhập không hợp lệ.';
            }

            if ($employee instanceof User && $date !== null) {
                $key = $employee->id.'|'.$date->toDateString();

                if (isset($seen[$key])) {
                    $rowErrors[] = 'Ngày này bị lặp trong file.';
                } else {
                    $seen[$key] = $line;
                }

                $exists = WorkSchedule::query()
                    ->withoutGlobalScope(AssigneeScope::class)
                    ->where('user_id', $ownerId)
                    ->where('assignee_user_id', $employee->id)
                    ->whereDate('work_date', $date->toDateString())
                    ->exists();

                if ($exists) {
                    $rowErrors[] = 'Nhân viên này đã có lịch làm việc trong ngày đã chọn.';
                }
            }

            if ($rowErrors !== []) {
                $invalidLines[$line] = true;

                foreach ($rowErrors as $message) {
                    $errors[] = ['line' => $line, 'message' => $message];
                }

                continue;
            }

            $payloads[] = [
                'assignee_user_id' => $employee->id,
                'work_date' => $date->toDateString(),
                'shift' => $shift,
                'start_time' => $shift === WorkShift::Custom ? $start : null,
                'end_time' => $shift === WorkShift::Custom ? $end : null,
                'income_usd' => $income,
                'note' => $this->nullable($this->cell($row, $map, 'note')),
            ];
        }

        if ($rowCount === 0) {
            throw new \RuntimeException('File không có dòng dữ liệu.');
        }

        if ($errors === []) {
            DB::transaction(function () use ($payloads): void {
                foreach ($payloads as $payload) {
                    WorkSchedule::query()->create($payload);
                }
            });
        }

        $invalid = count($invalidLines);

        return [
            'imported' => $errors === [] ? count($payloads) : 0,
            'errors' => $errors,
            'rows' => $rowCount,
            'valid' => $rowCount - $invalid,
            'invalid' => $invalid,
            'duplicates' => 0,
        ];
    }

    /**
     * @return array<string, list<User>>
     */
    private function employeesByName(): array
    {
        $grouped = [];

        User::query()
            ->where('role', '!=', UserRole::Admin->value)
            ->orderBy('id')
            ->get()
            ->each(function (User $user) use (&$grouped): void {
                $grouped[$this->fold($user->name)][] = $user;
            });

        return $grouped;
    }

    /**
     * @param  list<string|null>  $header
     * @return array<string, int>
     */
    private function mapHeaders(array $header): array
    {
        $aliases = [
            'nhan vien' => 'employee',
            'ten nhan vien' => 'employee',
            'employee' => 'employee',
            'ngay' => 'work_date',
            'ngay lam' => 'work_date',
            'ngay lam viec' => 'work_date',
            'work date' => 'work_date',
            'work_date' => 'work_date',
            'ca' => 'shift',
            'ca lam' => 'shift',
            'shift' => 'shift',
            'gio bat dau' => 'start_time',
            'start time' => 'start_time',
            'start_time' => 'start_time',
            'gio ket thuc' => 'end_time',
            'end time' => 'end_time',
            'end_time' => 'end_time',
            'thu nhap' => 'income',
            'income' => 'income',
            'income usd' => 'income',
            'income_usd' => 'income',
            'ghi chu' => 'note',
            'note' => 'note',
            'notes' => 'note',
        ];
        $map = [];

        foreach ($header as $index => $label) {
            $folded = $this->fold((string) $label);

            if (isset($aliases[$folded]) && ! isset($map[$aliases[$folded]])) {
                $map[$aliases[$folded]] = $index;
            }
        }

        return $map;
    }

    private function parseShift(string $value): ?WorkShift
    {
        $folded = $this->fold($value);

        if ($folded === '') {
            return null;
        }

        $aliases = [
            'ca ngay' => WorkShift::FullDay,
            'full day' => WorkShift::FullDay,
            'full_day' => WorkShift::FullDay,
            'ca sang' => WorkShift::Morning,
            'morning' => WorkShift::Morning,
            'ca chieu' => WorkShift::Afternoon,
            'afternoon' => WorkShift::Afternoon,
            'tuy chon gio' => WorkShift::Custom,
            'tuy chinh gio' => WorkShift::Custom,
            'tuy chinh' => WorkShift::Custom,
            'custom' => WorkShift::Custom,
            'nghi' => WorkShift::DayOff,
            'day off' => WorkShift::DayOff,
            'day_off' => WorkShift::DayOff,
        ];

        if (isset($aliases[$folded])) {
            return $aliases[$folded];
        }

        return WorkShift::tryFrom(strtolower(trim($value)));
    }

    private function parseTime(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        foreach (['H:i', 'G:i', 'H:i:s', 'G:i:s', 'g:i A', 'h:i A'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $value);

            if ($parsed instanceof DateTimeImmutable && $parsed->format($format) === $value) {
                return $parsed->format('H:i');
            }
        }

        return null;
    }

    private function parseIncome(string $value): float|false|null
    {
        $value = trim(str_replace(['$', '₫', ' '], '', $value));

        if ($value === '') {
            return null;
        }

        $value = str_replace(',', '', $value);

        if (! is_numeric($value)) {
            return false;
        }

        $amount = (float) $value;

        return $amount < 0 ? false : $amount;
    }

    /**
     * @param  list<string|null>  $row
     */
    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $map
     */
    private function cell(array $row, array $map, string $key): string
    {
        if (! isset($map[$key])) {
            return '';
        }

        return trim(str_replace("\u{00A0}", ' ', (string) ($row[$map[$key]] ?? '')));
    }

    private function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function fold(string $value): string
    {
        $value = StoreLookup::normalize($value);
        $value = mb_strtolower($value);
        $map = [
            'á' => 'a', 'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a',
            'ă' => 'a', 'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
            'â' => 'a', 'ấ' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
            'é' => 'e', 'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
            'ê' => 'e', 'ế' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
            'í' => 'i', 'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o',
            'ô' => 'o', 'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
            'ơ' => 'o', 'ớ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
            'ư' => 'u', 'ứ' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
            'ý' => 'y', 'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
            'đ' => 'd',
        ];

        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtr($value, $map)) ?? $value);
    }
}
