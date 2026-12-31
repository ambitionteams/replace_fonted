<?php

namespace App\Services\Domains\Lookup;

/**
 * The registry's own WHOIS (port 43) for extensions whose registry has no RDAP server (ambition.domains.whois: .io, .co, .me ...).
 * Only a clear answer counts; an empty, busy or odd reply is null (unknown), never "available".
 */
class WhoisLookup
{
    /**
     * @param  array<int,string>  $domains
     * @return array<int,?bool> same keys: true = free to register, false = registered, null = no clear answer
     */
    public function available(array $domains): array
    {
        $out = $this->read($domains);
        // Registries drop connections that arrive together, without a word: ask once more.
        $again = array_intersect_key($domains, array_filter($out, fn ($v) => $v === null));

        return $again ? array_replace($out, $this->read($again)) : $out;
    }

    public static function supports(string $domain): bool
    {
        return self::host($domain) !== null;
    }

    public static function parse(string $domain, string $reply): ?bool
    {
        if (preg_match('/^\s*(?:the queried object does not exist:\s*)?(?:domain not found|no data found)\b|^\s*status:\s*available\s*$/mi', $reply)) {
            return true;
        }

        return preg_match('/^\s*domain(?: name)?:\s*'.preg_quote($domain, '/').'\s*$/mi', $reply) ? false : null;
    }

    private static function host(string $domain): ?string
    {
        return config('ambition.domains.whois', [])[substr(strrchr('.'.$domain, '.'), 1)] ?? null;
    }

    /** All names at once, together no longer than ambition.domains.timeout. */
    private function read(array $domains): array
    {
        $until = microtime(true) + (int) config('ambition.domains.timeout', 6);
        $open = [];
        $replies = array_fill_keys(array_keys($domains), '');
        foreach ($domains as $i => $domain) {
            $host = self::host($domain);
            $socket = $host ? @stream_socket_client("tcp://{$host}:43", $code, $error, 3) : false;
            if ($socket) {
                fwrite($socket, $domain."\r\n");
                stream_set_blocking($socket, false);
                $open[$i] = $socket;
            }
            if (microtime(true) > $until) {
                break;
            }
        }
        while ($open && ($left = $until - microtime(true)) > 0) {
            $ready = $open;
            $write = $except = null;
            if (! @stream_select($ready, $write, $except, (int) $left, (int) (fmod($left, 1) * 1e6))) {
                break;
            }
            foreach ($ready as $i => $socket) {
                $replies[$i] .= (string) fread($socket, 8192);
                if (feof($socket) || strlen($replies[$i]) > 65536) {
                    fclose($socket);
                    unset($open[$i]);
                }
            }
        }
        array_map(fn ($socket) => fclose($socket), $open);

        return array_map(fn ($i) => self::parse($domains[$i], $replies[$i]), array_combine(array_keys($domains), array_keys($domains)));
    }
}
