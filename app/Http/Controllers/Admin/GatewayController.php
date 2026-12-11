<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\PaymentGatewaySettings;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Payment Gateways configuration UI at /{admin}/gateways.
 * Lets admins enable/disable Razorpay, Stripe, Dodo Payments, and Offline Bank/UPI and store encrypted credentials
 * in site_settings without editing .env manually.
 */
class GatewayController extends Controller
{
    public function index(PaymentGatewaySettings $settings): View
    {
        return view('admin.gateways', [
            'gateways' => $settings->form(),
            'webhooks' => [
                'razorpay' => route('webhooks.razorpay'),
                'stripe' => route('webhooks.stripe'),
                'dodo' => route('webhooks.dodo'),
            ],
            'simulatorOn' => (bool) config('billing.payments.test_mode') && ! app()->environment('production'),
        ]);
    }

    public function update(Request $request, string $gateway, PaymentGatewaySettings $settings): RedirectResponse
    {
        $enabled = $request->boolean('enabled');
        $plain = ["pg_{$gateway}_enabled" => $enabled ? '1' : '0'];
        $secrets = [];
        $clear = [];
        $secretsUpdated = [];

        if ($gateway === 'razorpay') {
            $data = $request->validateWithBag('razorpay', [
                'enabled' => ['nullable', 'boolean'],
                'key_id' => ['nullable', 'string', 'max:120'],
                'key_secret' => ['nullable', 'string', 'max:255'],
                'webhook_secret' => ['nullable', 'string', 'max:255'],
                'clear_key_secret' => ['nullable', 'boolean'],
                'clear_webhook_secret' => ['nullable', 'boolean'],
            ]);
            $plain['pg_razorpay_key_id'] = (string) ($data['key_id'] ?? '');
            $secrets = [
                'pg_razorpay_key_secret' => $data['key_secret'] ?? null,
                'pg_razorpay_webhook_secret' => $data['webhook_secret'] ?? null,
            ];
            if ($data['clear_key_secret'] ?? false) {
                $clear[] = 'pg_razorpay_key_secret';
            }
            if ($data['clear_webhook_secret'] ?? false) {
                $clear[] = 'pg_razorpay_webhook_secret';
            }
        } elseif ($gateway === 'stripe') {
            $data = $request->validateWithBag('stripe', [
                'enabled' => ['nullable', 'boolean'],
                'secret' => ['nullable', 'string', 'max:255'],
                'webhook_secret' => ['nullable', 'string', 'max:255'],
                'clear_secret' => ['nullable', 'boolean'],
                'clear_webhook_secret' => ['nullable', 'boolean'],
            ]);
            $secrets = [
                'pg_stripe_secret' => $data['secret'] ?? null,
                'pg_stripe_webhook_secret' => $data['webhook_secret'] ?? null,
            ];
            if ($data['clear_secret'] ?? false) {
                $clear[] = 'pg_stripe_secret';
            }
            if ($data['clear_webhook_secret'] ?? false) {
                $clear[] = 'pg_stripe_webhook_secret';
            }
        } elseif ($gateway === 'dodo') {
            $data = $request->validateWithBag('dodo', [
                'enabled' => ['nullable', 'boolean'],
                'test_mode' => ['nullable', 'boolean'],
                'product_id' => ['nullable', 'string', 'max:120'],
                'api_key' => ['nullable', 'string', 'max:255'],
                'webhook_secret' => ['nullable', 'string', 'max:255'],
                'clear_api_key' => ['nullable', 'boolean'],
                'clear_webhook_secret' => ['nullable', 'boolean'],
            ]);
            $plain['pg_dodo_test_mode'] = ($data['test_mode'] ?? false) ? '1' : '0';
            $plain['pg_dodo_product_id'] = (string) ($data['product_id'] ?? '');
            $secrets = [
                'pg_dodo_api_key' => $data['api_key'] ?? null,
                'pg_dodo_webhook_secret' => $data['webhook_secret'] ?? null,
            ];
            if ($data['clear_api_key'] ?? false) {
                $clear[] = 'pg_dodo_api_key';
            }
            if ($data['clear_webhook_secret'] ?? false) {
                $clear[] = 'pg_dodo_webhook_secret';
            }
        } elseif ($gateway === 'offline') {
            $data = $request->validateWithBag('offline', [
                'enabled' => ['nullable', 'boolean'],
                'title' => ['nullable', 'string', 'max:80'],
                'upi_id' => ['nullable', 'string', 'max:120'],
                'bank_details' => ['nullable', 'string', 'max:2000'],
                'instructions' => ['nullable', 'string', 'max:1000'],
            ]);
            $plain['pg_offline_title'] = (string) ($data['title'] ?? '');
            $plain['pg_offline_upi_id'] = (string) ($data['upi_id'] ?? '');
            $plain['pg_offline_bank_details'] = (string) ($data['bank_details'] ?? '');
            $plain['pg_offline_instructions'] = (string) ($data['instructions'] ?? '');
        }

        foreach ($secrets as $k => $v) {
            if (is_string($v) && trim($v) !== '') {
                $secretsUpdated[] = $k;
            }
        }

        $settings->save($plain, $secrets, $clear);

        Audit::log('settings.gateway_updated', null, [
            'gateway' => $gateway,
            'enabled' => $enabled,
            'secrets_updated' => $secretsUpdated,
            'secrets_cleared' => $clear,
        ]);

        $labels = [
            'razorpay' => 'Razorpay',
            'stripe' => 'Stripe',
            'dodo' => 'Dodo Payments',
            'offline' => 'Offline Bank / UPI',
        ];

        return redirect()->to(route('admin.gateways').'#gateway-'.$gateway)
            ->with('status', ($labels[$gateway] ?? ucfirst($gateway)).' settings saved.');
    }

    public function test(string $gateway, GatewayManager $manager): RedirectResponse
    {
        $result = match ($gateway) {
            'razorpay' => $manager->razorpay()->testConnection(),
            'stripe' => $manager->stripe()->testConnection(),
            'dodo' => $manager->dodo()->testConnection(),
        };

        Audit::log('settings.gateway_tested', null, ['gateway' => $gateway, 'ok' => $result['ok']]);

        $back = redirect()->to(route('admin.gateways').'#gateway-'.$gateway);

        return $result['ok']
            ? $back->with('status', $result['message'])
            : $back->with('error', $result['message']);
    }
}
