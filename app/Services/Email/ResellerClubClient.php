<?php

namespace App\Services\Email;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * ResellerClub HTTP API (https://httpapi.com/api/..., test: https://test.httpapi.com/api/...). Every call carries
 * auth-userid (reseller ID) + api-key. The server's IP must be whitelisted in ResellerClub > Settings > API.
 * Throws EmailProviderException with a message safe for staff (the API key is stripped).
 */
class ResellerClubClient
{
    public function __construct(private readonly ResellerClubSettings $settings) {}

    public function baseUrl(): string
    {
        return rtrim((string) config($this->settings->sandbox() ? 'email_providers.resellerclub.test_url' : 'email_providers.resellerclub.live_url'), '/').'/';
    }

    public function get(string $path, array $params = []): array
    {
        return $this->send('get', $path, $params);
    }

    public function post(string $path, array $params = []): array
    {
        return $this->send('post', $path, $params);
    }

    /** Any method (GET, POST, PATCH, DELETE): the Titan REST API renews / suspends with PATCH and deletes with DELETE. */
    public function call(string $method, string $path, array $params = []): array
    {
        return $this->send(strtolower($method), $path, $params);
    }

    /**
     * The reseller's own balance in ResellerClub (funds are added only in the ResellerClub panel: there is no API to
     * add funds). available = what can be spent now.
     *
     * @return array{available: float, currency: string}
     */
    public function balance(): array
    {
        $data = $this->get((string) config('email_providers.resellerclub.balance_path'), ['reseller-id' => $this->settings->resellerId()]);

        $number = fn ($key) => isset($data[$key]) && is_numeric(str_replace(',', '', (string) $data[$key])) ? (float) str_replace(',', '', (string) $data[$key]) : null;
        $available = $number('availablebalance') ?? $number('availableBalance');
        if ($available === null) {
            $total = $number('sellingcurrencybalance') ?? $number('balance') ?? $number('totalbalance');
            if ($total === null) {
                throw new EmailProviderException('ResellerClub did not return a balance.');
            }
            $available = $total - ($number('lockedamount') ?? 0.0);
        }

        return [
            'available' => round($available, 2),
            'currency' => (string) ($data['sellingcurrencysymbol'] ?? $data['currency'] ?? $data['sellingcurrency'] ?? ''),
        ];
    }

    private function send(string $method, string $path, array $params): array
    {
        $key = (string) $this->settings->apiKey();
        if ($this->settings->resellerId() === '' || $key === '') {
            throw new EmailProviderException('ResellerClub reseller ID or API key is missing (Settings > Email provider).');
        }
        $scalar = fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
        $params = ['auth-userid' => $this->settings->resellerId(), 'api-key' => $key]
            + array_map(fn ($v) => is_array($v) ? array_map($scalar, array_values($v)) : $scalar($v), array_filter($params, fn ($v) => $v !== null && $v !== '' && $v !== []));
        // A path starting with "/" is from the host root (Titan's REST API is /restapi/..., the classic API /api/...).
        $url = str_starts_with($path, '/') ? rtrim(preg_replace('#^(https?://[^/]+).*$#', '$1', $this->baseUrl()), '/').$path : $this->baseUrl().ltrim($path, '/');

        try {
            $request = Http::timeout((int) config('email_providers.resellerclub.timeout', 25))->connectTimeout(8)->acceptJson()
                ->withUserAgent('Mozilla/5.0 (compatible; HostingBilling/1.0)');
            // ResellerClub repeats a key for a list (tlds=com&tlds=in), so the query string is built by hand.
            $query = self::query($params);
            /** @var Response $response */
            // The REST API (paths from the host root) reads auth from the query string: send it there for every method.
            $rest = str_starts_with($path, '/');
            $response = match (true) {
                $method === 'get' => $request->get($url.'?'.$query),
                $method === 'post' => $request->withBody($query, 'application/x-www-form-urlencoded')->post($rest ? $url.'?'.$query : $url),
                default => $request->withBody($query, 'application/x-www-form-urlencoded')->send(strtoupper($method), $url.'?'.$query),
            };
        } catch (Throwable $e) {
            throw new EmailProviderException($this->clean('Could not reach ResellerClub: '.\App\Support\ErrorText::of($e), $key));
        }

        $data = $response->json();
        if (! is_array($data)) {
            // Some calls answer a bare value (an order id, true/false).
            $body = trim((string) $response->body());
            if ($response->successful() && $body !== '') {
                return ['value' => trim($body, '"')];
            }
            if ($response->status() === 403 || str_starts_with($body, '<')) {
                throw new EmailProviderException('ResellerClub refused the request (HTTP '.$response->status().'). Usually this server\'s IP address is not on the allow-list at ResellerClub > Settings > API (changes can take a few minutes), or the reseller ID and API key do not match.', 403);
            }
            throw new EmailProviderException($this->clean('ResellerClub HTTP '.$response->status().': '.Str::limit($body, 200), $key));
        }

        $status = strtolower((string) ($data['status'] ?? ''));
        // The Titan REST API answers a failure as {"error": "..."} (sometimes with HTTP 200).
        if (! $response->successful() || $status === 'error' || $status === 'failed' || (is_string($data['error'] ?? null) && $data['error'] !== '')) {
            $message = $data['message'] ?? $data['error'] ?? $data['actionstatusdesc'] ?? ('HTTP '.$response->status());
            throw new EmailProviderException($this->clean('ResellerClub: '.Str::limit(is_string($message) ? $message : json_encode($message), 250), $key));
        }

        return $data;
    }

    /** key=value&key=value, with a list repeated as key=a&key=b. */
    public static function query(array $params): string
    {
        $parts = [];
        foreach ($params as $key => $value) {
            foreach ((array) $value as $one) {
                $parts[] = rawurlencode((string) $key).'='.rawurlencode((string) $one);
            }
        }

        return implode('&', $parts);
    }

    private function clean(string $message, string $key): string
    {
        return $key !== '' ? str_replace($key, '[api-key]', $message) : $message;
    }
}
