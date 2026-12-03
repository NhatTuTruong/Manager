<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

final class CsvDownload
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<int, list<string|int|float|null>>  $rows
     */
    public static function stream(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return self::streamSections($filename, [[
            'headers' => $headers,
            'rows' => $rows,
        ]]);
    }

    /**
     * @param  list<array{title?: string, headers?: list<string>, rows: iterable<int, list<string|int|float|null>>}>  $sections
     */
    public static function streamSections(string $filename, array $sections): StreamedResponse
    {
        return response()->streamDownload(function () use ($sections): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            $isFirst = true;

            foreach ($sections as $section) {
                if (! $isFirst) {
                    fputcsv($out, []);
                }

                $isFirst = false;

                if (filled($section['title'] ?? null)) {
                    fputcsv($out, [$section['title']]);
                }

                if (isset($section['headers'])) {
                    fputcsv($out, $section['headers']);
                }

                foreach ($section['rows'] as $row) {
                    fputcsv($out, $row);
                }
            }

            fclose($out);
        }, $filename);
    }
}
