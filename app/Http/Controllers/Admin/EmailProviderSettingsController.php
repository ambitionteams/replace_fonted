<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\Email\EmailProviderException;
use App\Services\Email\EmailProvisioner;
use App\Services\Email\ResellerClubClient;
use App\Services\Email\ResellerClubSettings;
use App\Services\Provisioning\Provisioner;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Settings > Email provider: the ResellerClub account that Titan Business Email and Google Workspace are bought from.
 * Shows the ResellerClub balance (funds can only be added in the ResellerClub panel: there is no API for it) and
 * retries every paid email order that is waiting (for example after funds were added). The API key is write-only.
 */
class EmailProviderSettingsController extends Controller
{
    public const BALANCE_CACHE = 'resellerclub.balance';

    public function __construct(private readonly ResellerClubSettings $settings) {}

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('emailProvider', [
            'resellerclub_reseller_id' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'resellerclub_customer_id' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'resellerclub_api_key' => ['nullable', 'string', 'max:200'],
            'resellerclub_clear_key' => ['nullable', 'boolean'],
            'resellerclub_sandbox' => ['nullable', 'boolean'],
            'resellerclub_auto' => ['nullable', 'boolean'],
            'resellerclub_min_balance' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'resellerclub_panel_url' => ['nullable', 'string', 'max:300', 'regex:#^https://\S+$#'],
        ], [
            'resellerclub_reseller_id.regex' => 'The reseller ID is a number (ResellerClub > Settings > Personal information).',
            'resellerclub_customer_id.regex' => 'The customer ID is a number (ResellerClub > Customers).',
            'resellerclub_panel_url.regex' => 'Enter a full https:// address.',
        ]);

        $values = [
            'resellerclub_reseller_id' => (string) ($data['resellerclub_reseller_id'] ?? ''),
            'resellerclub_customer_id' => (string) ($data['resellerclub_customer_id'] ?? ''),
            'resellerclub_sandbox' => ($data['resellerclub_sandbox'] ?? false) ? '1' : '0',
            'resellerclub_auto' => ($data['resellerclub_auto'] ?? false) ? '1' : '0',
            'resellerclub_min_balance' => (string) (float) ($data['resellerclub_min_balance'] ?? 0),
            'resellerclub_panel_url' => (string) ($data['resellerclub_panel_url'] ?? ''),
        ];
        $newKey = filled($data['resellerclub_api_key'] ?? null);
        $this->settings->save($values, $data['resellerclub_api_key'] ?? null, (bool) ($data['resellerclub_clear_key'] ?? false));
        Cache::forget(self::BALANCE_CACHE);

        Audit::log('settings.email_provider_updated', null, [
            'reseller_id' => $values['resellerclub_reseller_id'] ?: null,
            'customer_id' => $values['resellerclub_customer_id'] ?: null,
            'sandbox' => $values['resellerclub_sandbox'] === '1',
            'auto' => $values['resellerclub_auto'] === '1',
            'key' => $newKey ? 'replaced' : (($data['resellerclub_clear_key'] ?? false) ? 'removed' : 'unchanged'),
        ]);

        return redirect()->to(route('admin.settings').'#email-provider')->with('status', 'Email provider saved.'
            .($this->settings->configured() ? ' Press "Check balance" to test the connection.' : ' Add the reseller ID and API key to buy email automatically.'));
    }

    /** Reads the ResellerClub balance now (also the connection test), and optionally retries the waiting orders. */
    public function balance(Request $request, ResellerClubClient $api, Provisioner $provisioner): RedirectResponse
    {
        $back = redirect()->to(route('admin.settings').'#email-provider');
        try {
            $balance = $api->balance();
        } catch (EmailProviderException $e) {
            Cache::forget(self::BALANCE_CACHE);
            Audit::log('settings.email_provider_tested', null, ['ok' => false, 'error' => $e->getMessage()]);

            $ip = $e->getCode() === 403 ? self::outgoingIp() : null;

            return $back->with('error', 'Could not read the ResellerClub balance: '.$e->getMessage()
                .($ip ? " This server connects from {$ip}: that exact address must be on the ResellerClub allow-list." : ''));
        }
        Cache::put(self::BALANCE_CACHE, $balance + ['at' => now()->toDateTimeString()], now()->addHours(6));
        Audit::log('settings.email_provider_tested', null, ['ok' => true]);
        $message = 'Connected to ResellerClub. Available balance: '.trim($balance['currency'].' '.number_format($balance['available'], 2)).'.';

        if ($request->boolean('retry')) {
            $done = 0;
            $waiting = self::waiting()->get();
            foreach ($waiting as $service) {
                $done += $provisioner->create($service) ? 1 : 0;
            }
            Audit::log('service.email_retry_all', null, ['waiting' => $waiting->count(), 'activated' => $done]);
            $message .= " Retried {$waiting->count()} waiting ".str('order')->plural($waiting->count()).": {$done} activated.";
        }

        return $back->with('status', $message);
    }

    /** The public IP this server's outgoing requests use (what ResellerClub sees), cached for an hour. */
    public static function outgoingIp(): ?string
    {
        return Cache::remember('server.outgoing_ip', now()->addHour(), function () {
            try {
                $ip = trim((string) \Illuminate\Support\Facades\Http::timeout(5)->get((string) config('email_providers.ip_echo_url'))->body());

                return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
            } catch (\Throwable) {
                return null;
            }
        });
    }

    /** Paid email services that are waiting for a ResellerClub purchase. */
    public static function waiting(): Builder
    {
        return Service::query()->where('status', 'pending')->whereIn('group', Service::SEAT_GROUPS)->whereNotNull('provisioning_error')
            ->whereNull('provider_order_id')->whereHas('invoiceItems', fn ($q) => $q->where('kind', 'new_service')
                ->whereHas('invoice', fn ($i) => $i->where('status', 'paid')));
    }

    /** For the settings page. */
    public static function panel(): array
    {
        return [
            'balance' => Cache::get(self::BALANCE_CACHE),
            'waiting' => self::waiting()->count(),
            'modules' => EmailProvisioner::modules(),
        ];
    }
}
