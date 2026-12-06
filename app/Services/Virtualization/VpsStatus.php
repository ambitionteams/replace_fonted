<?php

namespace App\Services\Virtualization;

/** One reading of a VM: power state, addresses and usage. Unknown figures stay null and the page shows a dash. */
final class VpsStatus
{
    public const STATES = ['running', 'stopped', 'suspended', 'unknown'];

    /**
     * @param  list<string>  $ipv4
     * @param  list<string>  $ipv6
     */
    public function __construct(
        public readonly string $state,
        public readonly ?string $hostname = null,
        public readonly array $ipv4 = [],
        public readonly array $ipv6 = [],
        public readonly ?string $os = null,
        public readonly ?float $cpuPercent = null,
        public readonly ?int $cpuCores = null,
        public readonly ?int $ramUsed = null,
        public readonly ?int $ramTotal = null,
        public readonly ?int $diskUsed = null,
        public readonly ?int $diskTotal = null,
        public readonly ?int $diskRead = null,
        public readonly ?int $diskWrite = null,
        public readonly ?int $bandwidthUsed = null,
        public readonly ?int $bandwidthLimit = null,
        public readonly string $bandwidthPeriod = 'This month',
        public readonly ?int $uptime = null,
    ) {}

    public static function unknown(): self
    {
        return new self('unknown');
    }

    /** Usage as a 0–100 share, or null when either side is unknown. */
    public static function percent(?float $used, ?float $total): ?float
    {
        return $used !== null && $total ? round(min(100, max(0, $used / $total * 100)), 1) : null;
    }

    /** For the JSON the client page polls. Bytes are also given formatted, so the browser needs no maths. */
    public function toArray(): array
    {
        $fmt = fn (?int $b) => $b === null ? null : self::bytes($b);

        return [
            'state' => in_array($this->state, self::STATES, true) ? $this->state : 'unknown',
            'hostname' => $this->hostname,
            'ipv4' => array_values($this->ipv4),
            'ipv6' => array_values($this->ipv6),
            'os' => $this->os,
            'cpu' => ['percent' => $this->cpuPercent === null ? null : round($this->cpuPercent, 1), 'cores' => $this->cpuCores],
            'ram' => ['percent' => self::percent($this->ramUsed, $this->ramTotal), 'used' => $fmt($this->ramUsed), 'total' => $fmt($this->ramTotal)],
            'disk' => ['percent' => self::percent($this->diskUsed, $this->diskTotal), 'used' => $fmt($this->diskUsed), 'total' => $fmt($this->diskTotal),
                'read' => $fmt($this->diskRead), 'write' => $fmt($this->diskWrite)],
            'bandwidth' => ['percent' => self::percent($this->bandwidthUsed, $this->bandwidthLimit), 'used' => $fmt($this->bandwidthUsed),
                'total' => $this->bandwidthLimit ? $fmt($this->bandwidthLimit) : null, 'period' => $this->bandwidthPeriod],
            'uptime' => $this->uptime,
        ];
    }

    public static function bytes(int|float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return ($i === 0 ? (string) (int) $bytes : number_format($bytes, $bytes >= 100 ? 0 : 1)).' '.$units[$i];
    }
}
