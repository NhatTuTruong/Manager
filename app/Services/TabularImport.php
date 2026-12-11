<?php

namespace App\Services;

use Carbon\Carbon;
use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

class TabularImport
{
    public function resolvePath(mixed $file): string
    {
        if (is_array($file)) {
            $file = $file[0] ?? null;
        }

        if ($file instanceof TemporaryUploadedFile) {
            $real = $file->getRealPath();

            if (is_string($real) && is_file($real)) {
                return $real;
            }

            $pathname = $file->getPathname();

            if (is_string($pathname) && is_file($pathname)) {
                return $pathname;
            }
        }

        if (! is_string($file) || trim($file) === '') {
            throw new RuntimeException('Chưa chọn tệp.');
        }

        if (is_file($file)) {
            return $file;
        }

        foreach (['local', 'public'] as $disk) {
            $absolute = Storage::disk($disk)->path($file);

            if (is_file($absolute)) {
                return $absolute;
            }
        }

        $fallback = storage_path('app/'.$file);

        if (is_file($fallback)) {
            return $fallback;
        }

        throw new RuntimeException('Không đọc được tệp đã tải lên.');
    }

    /**
     * @return list<list<string>>
     */
    public function read(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('Không tìm thấy tệp import.');
        }

        if ($this->isSpreadsheet($path)) {
            return $this->readSpreadsheet($path);
        }

        return $this->readCsv($path);
    }

    public function parseDate(string $value): ?Carbon
    {
        $value = trim($value);

        if ($value === '' || $value === '--' || $value === '-') {
            return null;
        }

        if (is_numeric($value)) {
            $serial = (float) $value;

            if ($serial > 20000 && $serial < 80000) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject($serial))->startOfDay();
            }
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'Y/m/d', 'j/n/Y'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $value);

            if (! $parsed instanceof DateTimeImmutable) {
                continue;
            }

            $errors = DateTimeImmutable::getLastErrors();

            if ($errors === false || (($errors['warning_count'] ?? 0) === 0 && ($errors['error_count'] ?? 0) === 0)) {
                return Carbon::parse($parsed->format('Y-m-d'))->startOfDay();
            }
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return list<list<string>>
     */
    private function readSpreadsheet(string $path): array
    {
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = (int) $sheet->getHighestDataRow();
        $rows = [];

        for ($row = 1; $row <= $highestRow; $row++) {
            $rows[] = $this->spreadsheetRow($sheet, $row);
        }

        $spreadsheet->disconnectWorksheets();

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function spreadsheetRow(Worksheet $sheet, int $rowIndex): array
    {
        $highest = max(1, Coordinate::columnIndexFromString($sheet->getHighestDataColumn($rowIndex)));
        $values = [];

        for ($col = 1; $col <= $highest; $col++) {
            $values[] = $this->cellString($sheet->getCell([$col, $rowIndex]));
        }

        return $values;
    }

    private function cellString(Cell $cell): string
    {
        if (ExcelDate::isDateTime($cell)) {
            $value = $cell->getValue();

            if (is_numeric($value)) {
                $serial = (float) $value;
                $date = ExcelDate::excelToDateTimeObject($serial);

                return ($serial >= 0 && $serial < 1) ? $date->format('H:i') : $date->format('d/m/Y');
            }
        }

        $formatted = trim((string) $cell->getFormattedValue());

        return $formatted !== '' ? $formatted : trim((string) $cell->getCalculatedValue());
    }

    /**
     * @return list<list<string>>
     */
    private function readCsv(string $path): array
    {
        $reader = new CsvReader;
        $reader->setInputEncoding(CsvReader::GUESS_ENCODING);
        $reader->setDelimiter($this->detectDelimiter($path));
        $reader->setEnclosure('"');
        $reader->setSheetIndex(0);

        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = (int) $sheet->getHighestDataRow();
        $rows = [];

        for ($row = 1; $row <= $highestRow; $row++) {
            $rows[] = $this->spreadsheetRow($sheet, $row);
        }

        $spreadsheet->disconnectWorksheets();

        return $rows;
    }

    private function detectDelimiter(string $path): string
    {
        $sample = (string) file_get_contents($path, false, null, 0, 8192);
        $sample = preg_replace('/^\xEF\xBB\xBF/', '', $sample) ?? $sample;
        $firstLine = strtok($sample, "\n") ?: $sample;
        $counts = [
            ';' => substr_count($firstLine, ';'),
            "\t" => substr_count($firstLine, "\t"),
            ',' => substr_count($firstLine, ','),
        ];
        arsort($counts);
        $delimiter = array_key_first($counts);

        return ($counts[$delimiter] ?? 0) > 0 ? $delimiter : ',';
    }

    private function isSpreadsheet(string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (in_array($extension, ['xlsx', 'xls', 'ods'], true)) {
            return true;
        }

        $header = (string) file_get_contents($path, false, null, 0, 4);

        return in_array($header, ["PK\x03\x04", "\xD0\xCF\x11\xE0"], true);
    }
}
