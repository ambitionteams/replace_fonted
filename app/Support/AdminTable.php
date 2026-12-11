<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared high-scale table helpers for WHMCS-style Admin lists: selectable page sizes (25 / 50 / 100 / 250)
 * and streamed UTF-8 BOM CSV/Excel exports with formula-injection protection.
 */
class AdminTable
{
    public const PER_PAGE = [25, 50, 100, 250];

    public static function perPage(Request $request, int $default = 50): int
    {
        $n = (int) $request->query('per_page', $default);

        return in_array($n, self::PER_PAGE, true) ? $n : $default;
    }

    /** @return array<string, string> */
    public static function perPageOptions(): array
    {
        return collect(self::PER_PAGE)
            ->mapWithKeys(fn (int $n) => [(string) $n => $n.' rows'])
            ->all();
    }

    public static function csvSafe(mixed $value): string
    {
        $str = (string) ($value ?? '');

        return preg_match('/^[=+\-@]/', $str) ? "'".$str : $str;
    }

    /**
     * Streams a UTF-8 BOM CSV file. Pass a Closure returning an iterable (e.g. fn () => $query->cursor())
     * so large datasets stream row-by-row with low memory.
     *
     * @param  list<string>  $headers
     * @param  iterable<array-key, list<mixed>>|callable(): iterable<array-key, list<mixed>>  $rows
     */
    public static function streamCsv(string $filename, array $headers, iterable|callable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Microsoft Excel opens Rupee/Unicode characters cleanly.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);

            $iter = is_callable($rows) ? $rows() : $rows;
            foreach ($iter as $row) {
                fputcsv($out, array_map(fn ($v) => self::csvSafe($v), $row));
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
