<?php

namespace App\Services\Dns\Drivers;

use App\Models\DnsProvider;
use App\Services\Dns\DnsDriver;
use App\Services\Dns\DnsException;
use App\Services\Dns\RemoteShell;
use App\Services\Dns\SshShell;
use App\Services\Dns\SshShellFactory;

/**
 * DNS on a small VPS of our own with only its root login: we SSH in, install BIND once ("Set up server"), and write one
 * zone file per domain. The zone file is generated from our dns_records table on every change (our database stays the
 * source of truth), checked with named-checkzone before it replaces the live file, then reloaded. Works on
 * Ubuntu / Debian (bind9) and AlmaLinux / Rocky / CentOS (bind). Nameservers are the provider's (glue records → VPS IP).
 */
class VpsBindDriver implements DnsDriver
{
    /** Shell variables for the distro: Z = zone folder, C = our zone list, M = BIND config that includes C. */
    private const PATHS = 'if [ -d /etc/bind ]; then Z=/var/lib/bind/ambition; C=/etc/bind/ambition-zones.conf; M=/etc/bind/named.conf.local; '
        .'else Z=/var/named/ambition; C=/etc/named/ambition-zones.conf; M=/etc/named.conf; fi';

    private const NEEDS_BIND = 'command -v named-checkzone >/dev/null 2>&1 || { echo NEEDS_SETUP; exit 4; }';

    private const RELOAD_ALL = '(rndc reconfig >/dev/null 2>&1 && rndc reload >/dev/null 2>&1) || systemctl reload named >/dev/null 2>&1 || systemctl reload bind9 >/dev/null 2>&1 || systemctl restart named >/dev/null 2>&1';

    private const BEGIN = '; BEGIN records';

    private readonly RemoteShell $shell;

    public function __construct(private readonly DnsProvider $provider, ?RemoteShell $shell = null)
    {
        $this->shell = $shell ?? app(SshShellFactory::class)->make($provider);
    }

    public function test(): array
    {
        [, $out] = $this->exec('command -v named-checkzone >/dev/null 2>&1 && echo BIND_READY || echo BIND_MISSING; hostname', 30);
        $host = trim((string) last(array_filter(explode("\n", trim($out)))));

        return str_contains($out, 'BIND_READY')
            ? ['ok' => true, 'message' => "Connected to {$host}. The DNS server is ready."]
            : ['ok' => true, 'message' => "Connected to {$host}. DNS software is not installed yet: press Set up server."];
    }

    /** Installs and configures BIND (authoritative only, no recursion), opens port 53. Safe to run again. */
    public function setup(): array
    {
        $script = implode("\n", [
            'set -e',
            'export DEBIAN_FRONTEND=noninteractive',
            'if ! command -v named-checkzone >/dev/null 2>&1; then',
            '  if command -v apt-get >/dev/null 2>&1; then apt-get update -qq >/dev/null && apt-get install -y -qq bind9 bind9-utils >/dev/null 2>&1 || apt-get install -y -qq bind9 >/dev/null;',
            '  elif command -v dnf >/dev/null 2>&1; then dnf install -y -q bind bind-utils >/dev/null;',
            '  elif command -v yum >/dev/null 2>&1; then yum install -y -q bind bind-utils >/dev/null;',
            '  else echo UNSUPPORTED_OS; exit 3; fi',
            'fi',
            self::PATHS,
            'mkdir -p "$Z" "$(dirname "$C")"; touch "$C"',
            'grep -qF "$C" "$M" || printf \'\ninclude "%s";\n\' "$C" >> "$M"',
            'if [ -d /etc/bind ]; then',
            '  chown -R bind:bind "$Z"',
            '  O=/etc/bind/named.conf.options',
            '  if [ -f "$O" ] && ! grep -q "recursion no" "$O"; then sed -i \'s|^\(\s*\)directory "/var/cache/bind";|&\n\1recursion no;|\' "$O"; fi',
            'else',
            '  chown -R named:named "$Z"',
            '  sed -i -e \'s/listen-on port 53 { 127.0.0.1; };/listen-on port 53 { any; };/\' -e \'s/listen-on-v6 port 53 { ::1; };/listen-on-v6 port 53 { any; };/\' -e \'s/allow-query *{ localhost; };/allow-query { any; };/\' -e \'s/recursion yes;/recursion no;/\' "$M"',
            '  if command -v restorecon >/dev/null 2>&1; then restorecon -R "$Z" || true; fi',
            'fi',
            'if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q "Status: active"; then ufw allow 53 >/dev/null; fi',
            'if command -v firewall-cmd >/dev/null 2>&1 && firewall-cmd --state >/dev/null 2>&1; then firewall-cmd -q --permanent --add-service=dns && firewall-cmd -q --reload; fi',
            'named-checkconf',
            'systemctl enable named >/dev/null 2>&1 || systemctl enable bind9 >/dev/null 2>&1 || true',
            'systemctl restart named >/dev/null 2>&1 || systemctl restart bind9 >/dev/null 2>&1',
            'echo SETUP_OK',
        ]);
        [$code, $out] = $this->shell->run($script, 300);
        if (str_contains($out, 'UNSUPPORTED_OS')) {
            return ['ok' => false, 'message' => 'This VPS has no apt, dnf or yum. Use Ubuntu, Debian, AlmaLinux or Rocky Linux.'];
        }
        if ($code !== 0 || ! str_contains($out, 'SETUP_OK')) {
            return ['ok' => false, 'message' => 'Setup did not finish: '.$this->tail($out)];
        }

        return ['ok' => true, 'message' => 'DNS server installed and running. Point the glue records of your nameservers at this VPS IP.'];
    }

    public function createZone(string $zone): array
    {
        $ns = $this->nameservers();
        if (count($ns) < 2) {
            throw new DnsException('Add at least two nameservers to '.$this->provider->name.' first.');
        }
        $zone = $this->zone($zone);
        $this->install($zone, $this->render($zone, []), overwrite: false);

        return ['id' => $zone, 'nameservers' => $ns];
    }

    public function deleteZone(string $zoneId, string $zone): void
    {
        $zone = $this->zone($zone ?: $zoneId);
        $q = SshShell::q($zone);
        $this->exec(implode("\n", [
            self::PATHS,
            'touch "$C"',
            'grep -vF '.SshShell::q('zone "'.$zone.'" ').' "$C" > "$C.tmp" || true',
            'mv "$C.tmp" "$C"',
            'rm -f "$Z/"'.$q.'.db',
            self::RELOAD_ALL,
            'echo OK',
        ]));
    }

    public function records(string $zoneId, string $zone): array
    {
        $zone = $this->zone($zone ?: $zoneId);
        [, $out] = $this->exec(self::PATHS."\n".'cat "$Z/"'.SshShell::q($zone).'.db');

        return $this->parse($out);
    }

    public function push(string $zoneId, string $zone, array $records): array
    {
        $zone = $this->zone($zone ?: $zoneId);
        $this->install($zone, $this->render($zone, $records), overwrite: true);

        return array_fill_keys(array_keys($records), null);
    }

    public function supportsProxy(): bool
    {
        return false;
    }

    /** Writes the zone file (checked first), lists the zone in BIND and reloads it. */
    private function install(string $zone, string $content, bool $overwrite): void
    {
        $q = SshShell::q($zone);
        $file = '"$Z/"'.$q.'.db';
        $write = 'printf \'%s\' \''.base64_encode($content).'\' | base64 -d > "$Z/.tmp-"'.$q;
        $this->exec(implode("\n", [
            self::NEEDS_BIND,
            'set -e',
            self::PATHS,
            'mkdir -p "$Z"; touch "$C"',
            $overwrite ? $write : 'if [ -f '.$file.' ]; then cp '.$file.' "$Z/.tmp-"'.$q.'; else '.$write.'; fi',
            'named-checkzone -q '.$q.' "$Z/.tmp-"'.$q.' || { named-checkzone '.$q.' "$Z/.tmp-"'.$q.'; rm -f "$Z/.tmp-"'.$q.'; exit 5; }',
            'mv -f "$Z/.tmp-"'.$q.' '.$file,
            'chmod 644 '.$file,
            'if ! grep -qF '.SshShell::q('zone "'.$zone.'" ').' "$C"; then',
            '  printf \'zone "%s" { type master; file "%s"; allow-transfer { none; }; };\n\' '.$q.' "$Z/'.$zone.'.db" >> "$C"',
            '  named-checkconf',
            '  '.self::RELOAD_ALL,
            'else',
            '  rndc reload '.$q.' >/dev/null 2>&1 || '.self::RELOAD_ALL,
            'fi',
            'echo OK',
        ]));
    }

    /** @param array<int, array> $records */
    public function render(string $zone, array $records): string
    {
        $ns = $this->nameservers();
        $abs = fn (string $v) => str_ends_with($v, '.') ? $v : $v.'.';
        $lines = [
            '; '.$zone.': managed by '.config('ambition.brand').' DNS manager. Edit records there; changes made here are overwritten.',
            '$ORIGIN '.$zone.'.',
            '$TTL 3600',
            '@'."\t3600\tIN\tSOA\t".$abs($ns[0] ?? 'ns1.'.$zone).' hostmaster.'.$zone.'. ( '.time().' 3600 900 1209600 300 )',
        ];
        foreach ($ns as $n) {
            $lines[] = "@\t3600\tIN\tNS\t".$abs($n);
        }
        $lines[] = self::BEGIN;

        foreach ($records as $r) {
            $type = strtoupper((string) $r['type']);
            $content = trim(str_replace(["\r", "\n"], ' ', (string) $r['content']));
            $rdata = match ($type) {
                'CNAME', 'NS' => $abs($content),
                'MX' => ((int) ($r['priority'] ?? 10)).' '.$abs($content),
                'SRV' => ((int) ($r['priority'] ?? 0)).' '.preg_replace_callback('/(\S+)$/', fn ($m) => $abs($m[1]), $content),
                'TXT' => implode(' ', array_map(fn ($chunk) => '"'.addcslashes($chunk, '"\\').'"', str_split($content, 255) ?: [''])),
                default => $content,
            };
            $name = trim((string) ($r['name'] ?? '@')) ?: '@';
            $ttl = (int) ($r['ttl'] ?? 3600) > 1 ? (int) $r['ttl'] : 3600;
            $lines[] = "{$name}\t{$ttl}\tIN\t{$type}\t{$rdata}";
        }

        return implode("\n", $lines)."\n";
    }

    /** Reads back the records we wrote (below the BEGIN marker). */
    private function parse(string $file): array
    {
        $out = [];
        $started = false;
        foreach (preg_split('/\R/', $file) as $line) {
            if (! $started) {
                $started = trim($line) === self::BEGIN;

                continue;
            }
            $parts = preg_split('/\t/', $line, 5);
            if (count($parts) < 5 || $parts[2] !== 'IN') {
                continue;
            }
            [$name, $ttl, , $type, $rdata] = $parts;
            $priority = null;
            $strip = fn (string $v) => rtrim($v, '.');
            switch ($type) {
                case 'MX':
                    [$priority, $content] = array_pad(explode(' ', $rdata, 2), 2, '');
                    $content = $strip($content);
                    break;
                case 'SRV':
                    [$priority, $rest] = array_pad(explode(' ', $rdata, 2), 2, '');
                    $content = preg_replace_callback('/(\S+)$/', fn ($m) => $strip($m[1]), $rest);
                    break;
                case 'CNAME':
                case 'NS':
                    $content = $strip($rdata);
                    break;
                case 'TXT':
                    preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $rdata, $m);
                    $content = implode('', array_map('stripcslashes', $m[1]));
                    break;
                default:
                    $content = $rdata;
            }
            $out[] = [
                'type' => $type, 'name' => $name, 'content' => $content, 'ttl' => (int) $ttl,
                'priority' => $priority !== null ? (int) $priority : null, 'proxied' => false, 'remote_id' => null,
            ];
        }

        return $out;
    }

    /** @return array{0: int, 1: string} */
    private function exec(string $script, int $timeout = 60): array
    {
        [$code, $out] = $this->shell->run($script, $timeout);
        if (str_contains($out, 'NEEDS_SETUP')) {
            throw new DnsException('The DNS software is not installed on '.$this->provider->name.' yet. Open DNS manager > Providers and press Set up server.');
        }
        if ($code !== 0) {
            throw new DnsException('The DNS server refused the change: '.$this->tail($out));
        }

        return [$code, $out];
    }

    private function tail(string $out): string
    {
        $out = trim($out);

        return $out === '' ? 'no output.' : mb_substr($out, -300);
    }

    private function zone(string $zone): string
    {
        $zone = rtrim(strtolower(trim($zone)), '.');
        if (! preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $zone)) {
            throw new DnsException("{$zone} is not a valid domain name.");
        }

        return $zone;
    }

    private function nameservers(): array
    {
        return array_values(array_filter($this->provider->nameservers ?: config('billing.nameservers')));
    }
}
