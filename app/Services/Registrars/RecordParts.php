<?php

namespace App\Services\Registrars;

use App\Models\DnsRecord;

/**
 * Splits our DnsRecord rows (type / name / content / ttl / priority, name '@' = apex) into the pieces registrar
 * DNS APIs ask for. SRV content is "weight port target" with the priority in `priority`; SRV names are
 * "_service._proto[.host]"; CAA content is 'flags tag "value"'.
 */
final class RecordParts
{
    /** @return array{service: string, protocol: string, host: string, priority: int, weight: int, port: int, target: string} */
    public static function srv(DnsRecord $record): array
    {
        $labels = explode('.', (string) $record->name, 3);
        [$weight, $port, $target] = array_pad(preg_split('/\s+/', trim((string) $record->content), 3) ?: [], 3, '');

        return [
            'service' => $labels[0] ?? '_service',
            'protocol' => $labels[1] ?? '_tcp',
            'host' => ($labels[2] ?? '') === '' ? '@' : $labels[2],
            'priority' => (int) ($record->priority ?? 0),
            'weight' => (int) $weight,
            'port' => (int) $port,
            'target' => rtrim((string) $target, '.'),
        ];
    }

    /** @return array{flag: int, tag: string, value: string} */
    public static function caa(DnsRecord $record): array
    {
        preg_match('/^(\d+)\s+(\S+)\s+"?(.*?)"?$/', trim((string) $record->content), $m);

        return ['flag' => (int) ($m[1] ?? 0), 'tag' => $m[2] ?? 'issue', 'value' => $m[3] ?? ''];
    }

    /** Hostname targets (CNAME / MX / NS) without the trailing dot. */
    public static function host(DnsRecord $record): string
    {
        return rtrim(trim((string) $record->content), '.');
    }

    /** TTL clamped to what the registrar accepts; 1 (= "Auto" in our editor) becomes $auto. */
    public static function ttl(DnsRecord $record, int $min, int $max, int $auto = 3600): int
    {
        $ttl = (int) $record->ttl;

        return max($min, min($max, $ttl <= 1 ? $auto : $ttl));
    }
}
