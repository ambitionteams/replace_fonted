<?php

namespace App\Services\Usdt;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use phpseclib3\Math\BigInteger;
use RuntimeException;
use Throwable;

/**
 * Reads confirmed USDT transfers from the public chains: TronGrid for TRC20, a BNB Smart Chain node for BEP20.
 * Only the real USDT contract counts (a fake token with the same name is ignored). Read only: nothing is ever sent.
 *
 * Transfer: [hash, index, from, to, amount ("25.003700"), at (Carbon)]
 */
class UsdtChain
{
    private const TRANSFER = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

    public function __construct(private readonly UsdtSettings $settings) {}

    /** New transfers to $address; $since is the oldest open request. @return list<array> */
    public function incoming(string $network, string $address, Carbon $since): array
    {
        return $network === 'trc20' ? $this->tron($address, $since) : $this->bsc($address);
    }

    /** The transfers to $address inside one transaction. @return list<array> */
    public function transaction(string $network, string $address, string $hash, Carbon $since): array
    {
        if ($network === 'trc20') {
            return array_values(array_filter($this->tron($address, $since), fn ($t) => $t['hash'] === $hash));
        }
        $receipt = $this->rpc('eth_getTransactionReceipt', [$hash]);
        if (! is_array($receipt) || ($receipt['status'] ?? '') !== '0x1' || hexdec($receipt['blockNumber']) > $this->head()) {
            return []; // unknown, failed or not confirmed yet
        }

        return $this->logs($receipt['logs'] ?? [], $address);
    }

    /** @return array{ok: bool, message: string} for the Test button */
    public function test(): array
    {
        $done = [];
        foreach ($this->settings->addresses() as $network => $address) {
            $name = config("usdt.networks.{$network}.name");
            try {
                $network === 'trc20' ? $this->tron($address, now()->subHour()) : $this->bsc($address, 100, false);
                $done[] = "{$name}: connected";
            } catch (Throwable $e) {
                return ['ok' => false, 'message' => "{$name}: the public chain did not answer (".mb_substr(\App\Support\ErrorText::of($e), 0, 160).').'];
            }
        }

        return $done ? ['ok' => true, 'message' => implode(', ', $done).'. Payments are checked every minute.'] : ['ok' => false, 'message' => 'Save at least one address first.'];
    }

    private function tron(string $address, Carbon $since): array
    {
        $cfg = config('usdt.networks.trc20');
        $out = $seen = [];
        $page = null;
        for ($i = 0; $i < 5; $i++) {
            $body = Http::timeout((int) config('usdt.timeout'))->connectTimeout(5)->acceptJson()
                ->when($this->settings->tronKey(), fn ($h, $key) => $h->withHeaders(['TRON-PRO-API-KEY' => $key]))
                ->get(rtrim($cfg['api'], '/')."/v1/accounts/{$address}/transactions/trc20", array_filter([
                    'only_confirmed' => 'true', 'only_to' => 'true', 'limit' => 200, 'order_by' => 'block_timestamp,desc',
                    'contract_address' => $cfg['contract'], 'min_timestamp' => $since->getTimestampMs(), 'fingerprint' => $page,
                ], fn ($v) => $v !== null))->throw()->json();
            if (($body['success'] ?? false) !== true) {
                throw new RuntimeException('TronGrid gave no list.');
            }
            foreach ($body['data'] ?? [] as $row) {
                if (($row['type'] ?? '') !== 'Transfer' || ($row['to'] ?? '') !== $address || ($row['token_info']['address'] ?? '') !== $cfg['contract']) {
                    continue;
                }
                $hash = strtolower((string) $row['transaction_id']);
                $seen[$hash] = ($seen[$hash] ?? -1) + 1;
                $out[] = ['hash' => $hash, 'index' => $seen[$hash], 'from' => (string) $row['from'], 'to' => $address,
                    'amount' => self::units((string) $row['value'], $cfg['decimals']), 'at' => Carbon::createFromTimestampMs((int) $row['block_timestamp'])];
            }
            if (! ($page = $body['meta']['fingerprint'] ?? null) || count($body['data'] ?? []) < 200) {
                break;
            }
        }

        return $out;
    }

    private function bsc(string $address, ?int $lookback = null, bool $remember = true): array
    {
        $cfg = config('usdt.networks.bep20');
        $key = 'usdt.bep20.block.'.strtolower($address);
        $head = $this->head();
        $from = max($head - ($lookback ?? $cfg['lookback']), $remember ? (int) Cache::get($key, 0) + 1 : 0);
        $out = [];
        while ($from <= $head) {
            $to = min($head, $from + $cfg['chunk'] - 1);
            $logs = $this->rpc('eth_getLogs', [[
                'fromBlock' => '0x'.dechex($from), 'toBlock' => '0x'.dechex($to), 'address' => $cfg['contract'],
                'topics' => [self::TRANSFER, null, self::topic($address)],
            ]]);
            if (! is_array($logs)) {
                throw new RuntimeException('The node gave no list.');
            }
            array_push($out, ...$this->logs($logs, $address));
            $from = $to + 1;
        }

        return $out;
    }

    /** Call after the transfers up to now are saved: the next read starts there. */
    public function remember(string $network, string $address, int $block): void
    {
        if ($network === 'bep20' && $block > 0) {
            Cache::put('usdt.bep20.block.'.strtolower($address), $block, now()->addDay());
        }
    }

    /** The newest block old enough to count as final (0 for Tron, where TronGrid filters by itself). */
    public function position(string $network): int
    {
        return $network === 'bep20' ? $this->head() : 0;
    }

    private function head(): int
    {
        $block = (int) hexdec((string) $this->rpc('eth_blockNumber', []));
        if ($block < 1) {
            throw new RuntimeException('The node gave no block number.');
        }

        return $block - (int) config('usdt.networks.bep20.confirmations');
    }

    private function logs(array $logs, string $address): array
    {
        $cfg = config('usdt.networks.bep20');
        $out = $times = [];
        foreach ($logs as $log) {
            if (strcasecmp((string) ($log['address'] ?? ''), $cfg['contract']) !== 0 || ($log['topics'][0] ?? '') !== self::TRANSFER
                || strtolower((string) ($log['topics'][2] ?? '')) !== self::topic($address) || ($log['removed'] ?? false)) {
                continue;
            }
            $block = $log['blockNumber'];
            $time = $times[$block] ??= $log['blockTimestamp'] ?? $this->rpc('eth_getBlockByNumber', [$block, false])['timestamp'] ?? null;
            if (! $time) {
                throw new RuntimeException('The node gave no block time.');
            }
            $out[] = ['hash' => strtolower($log['transactionHash']), 'index' => (int) hexdec($log['logIndex']), 'from' => '0x'.substr($log['topics'][1], -40), 'to' => $address,
                'amount' => self::units((new BigInteger(substr($log['data'], 2), 16))->toString(), $cfg['decimals']), 'at' => Carbon::createFromTimestamp((int) hexdec($time))];
        }

        return $out;
    }

    /** One JSON-RPC call; the next node is tried when one fails. */
    private function rpc(string $method, array $params): mixed
    {
        $error = 'No node is set.';
        foreach (config('usdt.networks.bep20.rpc') as $url) {
            try {
                $body = Http::timeout((int) config('usdt.timeout'))->connectTimeout(5)->acceptJson()
                    ->post($url, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params])->throw()->json();
                if (isset($body['error'])) {
                    throw new RuntimeException((string) ($body['error']['message'] ?? 'error'));
                }
                if (($body['result'] ?? null) !== null) {
                    return $body['result'];
                }
                $error = null;
            } catch (Throwable $e) {
                $error = \App\Support\ErrorText::of($e);
            }
        }
        if ($error !== null) {
            throw new RuntimeException($error);
        }

        return null; // a node answered, and does not know it
    }

    private static function topic(string $address): string
    {
        return '0x'.str_repeat('0', 24).strtolower(substr($address, 2));
    }

    /** Smallest units to USDT with six decimals (further ones are cut), as text: no float ever touches a chain amount. */
    private static function units(string $value, int $decimals): string
    {
        $value = str_pad(ctype_digit($value) ? $value : '0', $decimals + 1, '0', STR_PAD_LEFT);

        return (ltrim(substr($value, 0, -$decimals), '0') ?: '0').'.'.substr(substr($value, -$decimals), 0, 6);
    }
}
