<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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

    /** A Y-m-d date from the query string, or null when empty or not a date. */
    public static function day(Request $request, string $key): ?Carbon
    {
        $value = trim((string) $request->query($key));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Advanced search: $column between the "{$key}_from" and "{$key}_to" dates (inclusive, either may be empty). */
    public static function dateRange(QueryBuilder $query, Request $request, string $column, string $key): void
    {
        // Moments (created, paid) are saved in UTC and searched by Indian days; the other columns hold plain dates.
        $zone = in_array($column, ['created_at', 'paid_at'], true) ? 'Asia/Kolkata' : 'UTC';
        if ($from = self::day($request, $key.'_from')) {
            $query->where($column, '>=', $from->shiftTimezone($zone)->startOfDay()->utc());
        }
        if ($to = self::day($request, $key.'_to')) {
            $query->where($column, '<=', $to->shiftTimezone($zone)->endOfDay()->utc());
        }
    }

    /** Advanced search: $column between the "{$key}_min" and "{$key}_max" amounts. */
    public static function amountRange(QueryBuilder $query, Request $request, string $column, string $key): void
    {
        foreach (['min' => '>=', 'max' => '<='] as $end => $op) {
            $value = $request->query($key.'_'.$end);
            if (is_numeric($value)) {
                $query->where($column, $op, (float) $value);
            }
        }
    }

    /** Advanced search: a client by name, email or "#client number". */
    public static function client(QueryBuilder $query, ?string $client, string $relation = 'user'): void
    {
        $client = trim((string) $client);
        if ($client === '') {
            return;
        }
        $number = ctype_digit(ltrim($client, '#')) ? (int) ltrim($client, '#') : null;
        $query->whereHas($relation, fn ($u) => $u->where(fn ($w) => $w->where('email', 'like', "%{$client}%")->orWhere('name', 'like', "%{$client}%")
            ->when($number !== null, fn ($x) => $x->orWhere('client_number', $number))));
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
            fputcsv($out, $headers, ',', '"', '');

            $iter = is_callable($rows) ? $rows() : $rows;
            foreach ($iter as $row) {
                fputcsv($out, array_map(fn ($v) => self::csvSafe($v), $row), ',', '"', ''); // no backslash escape: \" would end the cell early
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
