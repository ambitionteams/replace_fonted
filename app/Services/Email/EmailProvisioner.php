<?php

namespace App\Services\Email;

use App\Enums\BillingCycle;
use App\Mail\EmailServiceReady;
use App\Models\Service;
use App\Services\Notify\EmailOrderAlerts;
use App\Support\Audit;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Buys Titan Business Email / Google Workspace at ResellerClub for a paid service (plan Provisioning = titan or
 * gworkspace, package = ResellerClub plan ID):
 *   1. checks the ResellerClub balance (must stay above Settings > Email provider > minimum balance);
 *   2. places the order for the client's domain and number of mailboxes, from our ResellerClub balance;
 *   3. creates the client's admin login when the setup asked for one, reads the DNS records;
 *   4. activates the service, emails the client a link to the dashboard (no password in the email), tells the team.
 * Anything that stops it (not set up, auto-buy off, low balance, API error) keeps the service pending with the reason
 * in services.provisioning_error and alerts the team on Telegram + email. The client is never told why.
 */
class EmailProvisioner
{
    public function __construct(
        private readonly ResellerClubSettings $settings,
        private readonly ResellerClubClient $api,
        private readonly EmailOrderAlerts $alerts,
    ) {}

    public static function handles(?string $module): bool
    {
        return $module !== null && array_key_exists($module, (array) config('email_providers.modules'));
    }

    /** @return array<string, array{label: string}> */
    public static function modules(): array
    {
        return array_map(fn ($m) => ['label' => $m['label']], (array) config('email_providers.modules'));
    }

    public function create(Service $service, string $module, string $planId): bool
    {
        if ($service->status === 'active' && $service->provider_order_id) {
            return true;
        }
        $this->remember($service, ['module' => $module]);

        if (! $service->domain) {
            return $this->hold($service, 'The order has no domain name for the mailboxes. Add it on the service, then press Retry purchase.');
        }
        if (! $this->settings->configured()) {
            return $this->hold($service, 'ResellerClub is not set up (Settings > Email provider: reseller ID and API key). Buy it by hand or save the settings and press Retry purchase.');
        }
        if (! $this->settings->automatic()) {
            return $this->hold($service, 'Automatic email purchase is off. Buy it in ResellerClub, then save the login details on this service.');
        }
        if (trim($planId) === '') {
            return $this->hold($service, 'The plan has no ResellerClub plan ID (Pricing > Server package).');
        }

        if (! $service->provider_order_id) {
            try {
                $balance = $this->api->balance();
            } catch (EmailProviderException $e) {
                return $this->hold($service, 'Could not read the ResellerClub balance: '.$e->getMessage());
            }
            $this->remember($service, ['balance_checked' => $balance + ['at' => now()->toDateTimeString()]]);
            if ($balance['available'] <= $this->settings->minBalance()) {
                return $this->hold($service, sprintf('ResellerClub balance is too low (%s %s available, minimum %s). Add funds in ResellerClub, then press Retry purchase.',
                    $balance['currency'], number_format($balance['available'], 2), number_format($this->settings->minBalance(), 2)), lowFunds: true);
            }

            try {
                $customerId = $this->customerFor($service);
            } catch (EmailProviderException $e) {
                return $this->hold($service, 'Could not find or create the client at ResellerClub: '.$e->getMessage());
            }

            try {
                $order = $this->api->post($this->path($module, 'add'), [
                    'domain-name' => $service->domain,
                    'customer-id' => $customerId,
                    'months' => BillingCycle::tryFrom((string) $service->cycle)?->months() ?? 12,
                    'no-of-accounts' => max(1, (int) $service->quantity),
                    'plan-id' => $planId,
                    'invoice-option' => config('email_providers.resellerclub.invoice_option', 'NoInvoice'),
                ]);
            } catch (EmailProviderException $e) {
                return $this->hold($service, 'ResellerClub did not accept the order: '.$e->getMessage(), lowFunds: $e->lowFunds());
            }

            $orderId = (string) ($order['entityid'] ?? $order['orderid'] ?? $order['order-id'] ?? $order['value'] ?? '');
            if ($orderId === '') {
                return $this->hold($service, 'ResellerClub answered without an order id. Check the order in ResellerClub before retrying: '.Str::limit(json_encode($order), 200));
            }
            $service->forceFill(['provider_order_id' => $orderId])->save();
            $this->remember($service, ['purchased_at' => now()->toDateTimeString(), 'invoice_id' => $order['invoiceid'] ?? null]);
            Audit::log('service.email_purchased', $service, ['module' => $module, 'order_id' => $orderId, 'accounts' => $service->quantity]);
        }

        $loginNote = $this->createLogin($service, $module);
        $this->refreshDetails($service, $module);

        $service->forceFill([
            'status' => 'active',
            'activated_at' => $service->activated_at ?? now(),
            'provisioning_error' => null,
        ])->save();
        Audit::log('service.provisioned', $service, ['module' => $module, 'order_id' => $service->provider_order_id]);

        $this->alerts->activated($service, $loginNote);
        try {
            Mail::to($service->user->email)->send(new EmailServiceReady($service));
        } catch (Throwable $e) {
            report($e);
        }

        return true;
    }

    /**
     * A paid renewal invoice: extends the order at ResellerClub by the service's cycle. A failure leaves the service
     * active (the client paid) and alerts the team to renew it by hand.
     */
    public function renew(Service $service): bool
    {
        $module = (string) $service->providerData('module');
        if (! $service->provider_order_id || ! self::handles($module) || ! $this->settings->configured() || ! $this->settings->automatic()) {
            if ($service->provider_order_id) {
                $this->alerts->renewalFailed($service, 'Automatic email purchase is off or ResellerClub is not set up.');
            }

            return false;
        }
        try {
            $this->api->post($this->path($module, 'renew'), [
                'order-id' => $service->provider_order_id,
                'months' => BillingCycle::tryFrom((string) $service->cycle)?->months() ?? 12,
                'no-of-accounts' => max(1, (int) $service->quantity),
                'invoice-option' => config('email_providers.resellerclub.invoice_option', 'NoInvoice'),
            ]);
        } catch (EmailProviderException $e) {
            Audit::log('service.email_renewal_failed', $service, ['error' => $e->getMessage()]);
            $this->alerts->renewalFailed($service, $e->getMessage());

            return false;
        }
        $this->remember($service, ['renewed_at' => now()->toDateTimeString()]);
        Audit::log('service.email_renewed', $service, ['order_id' => $service->provider_order_id]);

        return true;
    }

    /** suspend / unsuspend / terminate at ResellerClub. Throws EmailProviderException. */
    public function lifecycle(Service $service, string $action): void
    {
        $module = (string) $service->providerData('module');
        if (! $service->provider_order_id || ! self::handles($module)) {
            return;
        }
        match ($action) {
            'suspend' => $this->api->post((string) config('email_providers.resellerclub.suspend_path'), ['order-id' => $service->provider_order_id, 'reason' => $service->suspension_reason ?: 'Suspended']),
            'unsuspend' => $this->api->post((string) config('email_providers.resellerclub.unsuspend_path'), ['order-id' => $service->provider_order_id]),
            'terminate' => $this->api->post($this->path($module, 'delete'), ['order-id' => $service->provider_order_id]),
            default => null,
        };
    }

    /** Links the client opens (webmail, admin console). */
    public function links(Service $service): array
    {
        $module = (string) $service->providerData('module', $service->group === 'workspace' ? 'gworkspace' : 'titan');
        $info = config("email_providers.modules.{$module}", []);
        $fill = fn (?string $url) => $url ? str_replace('{domain}', rawurlencode((string) $service->domain), $url) : null;

        return [
            'webmail' => $service->providerData('links.webmail') ?: $fill($info['webmail_url'] ?? null),
            'admin' => $service->providerData('links.admin') ?: $fill($info['admin_url'] ?? null),
            'brand' => $info['brand'] ?? 'Email',
        ];
    }

    /** DNS records the client must have on the domain: from the API when it sent them, else the module defaults. */
    public function dnsRecords(Service $service): array
    {
        $records = $service->providerData('dns');
        if (is_array($records) && $records !== []) {
            return $records;
        }
        $module = (string) $service->providerData('module', $service->group === 'workspace' ? 'gworkspace' : 'titan');

        return (array) config("email_providers.modules.{$module}.dns", []);
    }

    /**
     * The ResellerClub customer the order goes under: the fixed one from Settings, else the client's own customer
     * (found by email, or signed up from their billing details), like ordering in the ResellerClub panel.
     */
    private function customerFor(Service $service): string
    {
        if ($fixed = $this->settings->customerId()) {
            return $fixed;
        }
        if ($saved = (string) $service->providerData('customer_id')) {
            return $saved;
        }
        $user = $service->user;
        $id = '';
        try {
            $found = $this->api->get((string) config('email_providers.resellerclub.customer_details_path'), ['username' => $user->email]);
            $id = (string) ($found['customerid'] ?? $found['customer-id'] ?? $found['entityid'] ?? '');
        } catch (EmailProviderException $e) {
            if ($e->getCode() === 403) {
                throw $e;
            }
        }
        if ($id === '') {
            [$cc, $phone] = self::phone((string) $user->phone);
            $created = $this->api->post((string) config('email_providers.resellerclub.customer_signup_path'), [
                'username' => $user->email,
                'passwd' => 'Ah'.Str::random(10).'7#',
                'name' => mb_substr((string) $user->name, 0, 60),
                'company' => mb_substr((string) ($user->company ?: $user->name), 0, 60),
                'address-line-1' => mb_substr((string) ($user->address_line1 ?: 'Not given'), 0, 60),
                'city' => (string) ($user->city ?: 'Not given'),
                'state' => (string) ($user->stateName() ?: 'Not given'),
                'country' => (string) ($user->country ?: 'IN'),
                'zipcode' => (string) ($user->postcode ?: '000000'),
                'phone-cc' => $cc,
                'phone' => $phone,
                'lang-pref' => 'en',
            ]);
            $id = (string) ($created['value'] ?? $created['customerid'] ?? $created['entityid'] ?? '');
            if (! ctype_digit($id)) {
                throw new EmailProviderException('ResellerClub did not return a customer id.');
            }
            Audit::log('service.email_customer_created', $service, ['customer_id' => $id]);
        }
        $this->remember($service, ['customer_id' => $id]);

        return $id;
    }

    /** "+91 98765 43210" => ['91', '9876543210']. */
    private static function phone(string $phone): array
    {
        if (preg_match('/^\+(\d{1,4})\s*(.*)$/', trim($phone), $m)) {
            return [$m[1], preg_replace('/\D/', '', $m[2]) ?: '0000000000'];
        }

        return ['91', preg_replace('/\D/', '', $phone) ?: '0000000000'];
    }

    /** First admin mailbox from the checkout answers. Returns a note for staff when it could not be made. */
    private function createLogin(Service $service, string $module): ?string
    {
        $setup = (array) $service->providerData('setup', []);
        $local = trim((string) ($setup['username'] ?? ''));
        if ($local === '' || filled($service->username)) {
            return null;
        }
        $email = $local.'@'.$service->domain;
        $path = config("email_providers.modules.{$module}.paths.admin");
        if (! $path) {
            return "Create the login {$email} in the provider panel and save it on the service.";
        }
        $password = Str::password(16, symbols: false);
        try {
            $this->api->post($this->path($module, 'admin'), [
                'order-id' => $service->provider_order_id,
                'email' => $email,
                'username' => $local,
                'passwd' => $password,
                'password' => $password,
                'first-name' => $setup['first_name'] ?? '',
                'last-name' => $setup['last_name'] ?? '',
                'alternate-email' => $setup['alternate_email'] ?? $service->user->email,
                'company-name' => $service->user->company ?: $service->user->name,
                'country-code' => $service->user->country ?: 'IN',
            ]);
        } catch (EmailProviderException $e) {
            $this->remember($service, ['login_error' => $e->getMessage()]);

            return "The login {$email} could not be created automatically ({$e->getMessage()}). Create it in the provider panel and save it on the service.";
        }
        $service->forceFill(['username' => $email, 'password' => $password])->save();
        $this->remember($service, ['login_error' => null]);

        return null;
    }

    /** Order details and DNS records; failures here never block the activation. */
    private function refreshDetails(Service $service, string $module): void
    {
        try {
            $details = $this->api->get($this->path($module, 'details'), ['order-id' => $service->provider_order_id]);
            $this->remember($service, ['details' => array_intersect_key($details, array_flip([
                'currentstatus', 'orderstatus', 'endtime', 'creationtime', 'noofaccounts', 'planname', 'productkey', 'domainname',
            ]))]);
            $dns = $this->dnsFrom($details);
            if (! $dns && config("email_providers.modules.{$module}.paths.dns")) {
                $dns = $this->dnsFrom($this->api->get($this->path($module, 'dns'), ['order-id' => $service->provider_order_id]));
            }
            if ($dns) {
                $this->remember($service, ['dns' => $dns]);
            }
        } catch (EmailProviderException $e) {
            $this->remember($service, ['details_error' => $e->getMessage()]);
        }
    }

    /** Pulls MX / TXT / CNAME rows out of whatever shape the API used. */
    private function dnsFrom(array $data): array
    {
        $rows = [];
        $walk = function ($node) use (&$walk, &$rows) {
            if (! is_array($node)) {
                return;
            }
            $type = strtoupper((string) ($node['type'] ?? $node['recordtype'] ?? $node['record_type'] ?? ''));
            $value = $node['value'] ?? $node['data'] ?? $node['content'] ?? $node['pointsto'] ?? null;
            if (in_array($type, ['MX', 'TXT', 'CNAME', 'SRV'], true) && is_scalar($value) && $value !== '') {
                $rows[] = [
                    'type' => $type,
                    'host' => (string) ($node['host'] ?? $node['name'] ?? $node['hostname'] ?? '@'),
                    'value' => (string) $value,
                    'priority' => isset($node['priority']) ? (int) $node['priority'] : null,
                ];

                return;
            }
            foreach ($node as $child) {
                $walk($child);
            }
        };
        $walk($data);

        return array_slice($rows, 0, 30);
    }

    private function path(string $module, string $name): string
    {
        $path = (string) config("email_providers.modules.{$module}.paths.{$name}");

        return str_replace('{product}', trim((string) config("email_providers.modules.{$module}.product"), '/'), $path);
    }

    private function remember(Service $service, array $values): void
    {
        $service->forceFill(['provider_data' => array_replace((array) $service->provider_data, $values)])->save();
    }

    /** Keeps the paid service pending with the reason for staff and alerts the team (never the client). */
    private function hold(Service $service, string $reason, bool $lowFunds = false): bool
    {
        $already = $service->provisioning_error !== null && str_contains($service->provisioning_error, $reason);
        $service->forceFill([
            'provisioning_error' => now()->format('Y-m-d H:i').' create: '.$reason,
            'status' => $service->status === 'active' ? 'pending' : $service->status,
        ])->save();
        Audit::log('service.provisioning_failed', $service, ['action' => 'email_purchase', 'error' => $reason]);
        if (! $already) {
            $this->alerts->held($service, $reason, $lowFunds);
        }

        return false;
    }
}
