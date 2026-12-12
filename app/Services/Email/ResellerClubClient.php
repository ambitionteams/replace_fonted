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
        $params = ['auth-userid' => $this->settings->resellerId(), 'api-key' => $key]
            + array_map(fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v, array_filter($params, fn ($v) => $v !== null && $v !== ''));
        $url = $this->baseUrl().ltrim($path, '/');

        try {
            $request = Http::timeout((int) config('email_providers.resellerclub.timeout', 25))->connectTimeout(8)->acceptJson();
            /** @var Response $response */
            $response = $method === 'get' ? $request->get($url, $params) : $request->asForm()->post($url, $params);
        } catch (Throwable $e) {
            throw new EmailProviderException($this->clean('Could not reach ResellerClub: '.$e->getMessage(), $key));
        }

        $data = $response->json();
        if (! is_array($data)) {
            // Some calls answer a bare value (an order id, true/false).
            $body = trim((string) $response->body());
            if ($response->successful() && $body !== '') {
                return ['value' => trim($body, '"')];
            }
            throw new EmailProviderException($this->clean('ResellerClub HTTP '.$response->status().': '.Str::limit($body, 200), $key));
        }

        $status = strtolower((string) ($data['status'] ?? ''));
        if (! $response->successful() || $status === 'error' || $status === 'failed') {
            $message = $data['message'] ?? $data['error'] ?? $data['actionstatusdesc'] ?? ('HTTP '.$response->status());
            throw new EmailProviderException($this->clean('ResellerClub: '.Str::limit(is_string($message) ? $message : json_encode($message), 250), $key));
        }

        return $data;
    }

    private function clean(string $message, string $key): string
    {
        return $key !== '' ? str_replace($key, '[api-key]', $message) : $message;
    }
}
