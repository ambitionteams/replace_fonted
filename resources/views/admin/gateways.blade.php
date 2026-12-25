@extends('layouts.admin', ['title' => 'Payment gateways'])

@section('admin')
<x-ui.page-header icon="credit-card" tone="emerald-strong" title="Payment gateways" description="Configure and toggle Razorpay (INR), Stripe (USD/EUR), Dodo Payments (Global), and Offline Bank / UPI without editing .env. All secrets are stored encrypted and write-only.">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="receipt-indian-rupee" :href="route('admin.invoices')">Invoices</x-ui.button>
        <x-ui.button variant="outline" icon="scroll-text" :href="route('admin.audit', ['action' => 'settings.gateway_'])">Audit log</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

{{-- Quick status summary across all 4 gateways --}}
<section aria-label="Gateway routing overview" class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <a href="#gateway-razorpay" class="rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs transition hover:border-cobalt/50">
        <div class="flex items-center justify-between gap-2">
            <span class="text-sm font-semibold text-ink">Razorpay</span>
            @if ($gateways['razorpay']['enabled'] && $gateways['razorpay']['configured'])
                <x-ui.badge variant="success" dot>Active · INR</x-ui.badge>
            @elseif ($gateways['razorpay']['enabled'])
                <x-ui.badge variant="warning" dot>Needs keys</x-ui.badge>
            @else
                <x-ui.badge variant="muted" dot>Disabled</x-ui.badge>
            @endif
        </div>
        <p class="mt-1 text-xs text-ink-soft">UPI, RuPay, cards, net banking (India)</p>
    </a>

    <a href="#gateway-stripe" class="rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs transition hover:border-cobalt/50">
        <div class="flex items-center justify-between gap-2">
            <span class="text-sm font-semibold text-ink">Stripe</span>
            @if ($gateways['stripe']['enabled'] && $gateways['stripe']['configured'])
                <x-ui.badge variant="success" dot>Active · USD/EUR</x-ui.badge>
            @elseif ($gateways['stripe']['enabled'])
                <x-ui.badge variant="warning" dot>Needs keys</x-ui.badge>
            @else
                <x-ui.badge variant="muted" dot>Disabled</x-ui.badge>
            @endif
        </div>
        <p class="mt-1 text-xs text-ink-soft">International Visa, Mastercard, Amex</p>
    </a>

    <a href="#gateway-dodo" class="rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs transition hover:border-cobalt/50">
        <div class="flex items-center justify-between gap-2">
            <span class="text-sm font-semibold text-ink">Dodo Payments</span>
            @if ($gateways['dodo']['enabled'] && $gateways['dodo']['configured'])
                <x-ui.badge variant="success" dot>{{ $gateways['dodo']['test_mode'] ? 'Test mode' : 'Active · Global' }}</x-ui.badge>
            @elseif ($gateways['dodo']['enabled'])
                <x-ui.badge variant="warning" dot>Needs API key</x-ui.badge>
            @else
                <x-ui.badge variant="muted" dot>Disabled</x-ui.badge>
            @endif
        </div>
        <p class="mt-1 text-xs text-ink-soft">Global cards, Apple Pay, Google Pay (INR/USD/EUR)</p>
    </a>

    <a href="#gateway-offline" class="rounded-xl border border-line-sky bg-paper px-4 py-3 shadow-xs transition hover:border-cobalt/50">
        <div class="flex items-center justify-between gap-2">
            <span class="text-sm font-semibold text-ink">Offline Bank / UPI</span>
            @if ($gateways['offline']['enabled'] && $gateways['offline']['configured'])
                <x-ui.badge variant="success" dot>Active · All</x-ui.badge>
            @elseif ($gateways['offline']['enabled'])
                <x-ui.badge variant="warning" dot>Add details</x-ui.badge>
            @else
                <x-ui.badge variant="muted" dot>Disabled</x-ui.badge>
            @endif
        </div>
        <p class="mt-1 text-xs text-ink-soft">Direct NEFT / IMPS / RTGS / UPI reference</p>
    </a>
</section>

@if ($simulatorOn)
    <x-ui.alert variant="info" icon="zap" title="Local payment simulator active (PAYMENTS_TEST_MODE)" class="mb-6">
        Outside production, the built-in test payment simulator stays available as a fallback on checkout so orders can be tested without real charges.
    </x-ui.alert>
@endif

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
    {{-- ========================== 1. RAZORPAY ========================== --}}
    <x-ui.card as="section" id="gateway-razorpay" class="scroll-mt-24" :padding="false" aria-labelledby="h-razorpay">
        <x-ui.card.header border>
            <x-ui.card.title id="h-razorpay" class="flex items-center gap-2"><x-lucide name="credit-card" class="size-5 text-cobalt" />Razorpay</x-ui.card.title>
            <x-ui.card.description>Preferred for INR checkout: UPI, RuPay, cards, net banking &amp; wallets.</x-ui.card.description>
            <x-ui.card.action>
                <x-ui.badge :variant="$gateways['razorpay']['configured'] && $gateways['razorpay']['enabled'] ? 'success' : 'muted'" dot>
                    {{ $gateways['razorpay']['enabled'] ? ($gateways['razorpay']['configured'] ? 'Ready' : 'Incomplete') : 'Off' }}
                </x-ui.badge>
            </x-ui.card.action>
        </x-ui.card.header>

        <form method="POST" action="{{ route('admin.gateways.update', 'razorpay') }}" class="grid gap-4 p-6" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="enabled" value="0">
            <x-ui.switch id="rzp-enabled" name="enabled" value="1" :checked="$gateways['razorpay']['enabled']"
                label="Enable Razorpay for INR invoices" description="Shown as the primary online option for Indian customers." />

            <x-ui.field name="key_id" id="rzp-key-id" bag="razorpay" label="Key ID" :value="$gateways['razorpay']['key_id']"
                input-class="font-mono" placeholder="rzp_live_..." autocomplete="off" spellcheck="false" />

            <div>
                <x-ui.field name="key_secret" id="rzp-key-secret" bag="razorpay" type="password" label="Key Secret"
                    :placeholder="$gateways['razorpay']['has_key_secret'] ? 'Saved (write-only — enter only to replace)' : 'Paste Razorpay Key Secret'"
                    input-class="font-mono" autocomplete="new-password" />
                @if ($gateways['razorpay']['key_secret_saved'])
                    <label class="mt-2 inline-flex items-center gap-2 text-xs text-ink-soft">
                        <input type="checkbox" name="clear_key_secret" value="1" class="rounded border-line-strong text-cobalt focus:ring-cobalt">
                        Clear saved Key Secret from database
                    </label>
                @endif
            </div>

            <div>
                <x-ui.field name="webhook_secret" id="rzp-webhook-secret" bag="razorpay" type="password" label="Webhook Secret"
                    :placeholder="$gateways['razorpay']['has_webhook_secret'] ? 'Saved (write-only — enter only to replace)' : 'Paste Razorpay Webhook Secret'"
                    input-class="font-mono" autocomplete="new-password" />
                @if ($gateways['razorpay']['webhook_secret_saved'])
                    <label class="mt-2 inline-flex items-center gap-2 text-xs text-ink-soft">
                        <input type="checkbox" name="clear_webhook_secret" value="1" class="rounded border-line-strong text-cobalt focus:ring-cobalt">
                        Clear saved Webhook Secret from database
                    </label>
                @endif
            </div>

            <div class="rounded-lg border border-line-sky bg-ice/60 p-3">
                <span class="block text-xs font-medium text-ink-soft">Webhook URL (subscribe to <code class="font-mono">payment.captured</code> / <code class="font-mono">order.paid</code>)</span>
                <code class="mt-1 block break-all font-mono text-xs text-ink">{{ $webhooks['razorpay'] }}</code>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line-sky pt-4">
                <x-ui.button type="submit" variant="primary" icon="shield-check">Save Razorpay</x-ui.button>
                <x-ui.button type="submit" variant="outline" icon="plug-zap" form="test-razorpay">Test connection</x-ui.button>
            </div>
        </form>
        <form id="test-razorpay" method="POST" action="{{ route('admin.gateways.test', 'razorpay') }}" class="hidden">@csrf</form>
    </x-ui.card>

    {{-- ========================== 2. STRIPE ========================== --}}
    <x-ui.card as="section" id="gateway-stripe" class="scroll-mt-24" :padding="false" aria-labelledby="h-stripe">
        <x-ui.card.header border>
            <x-ui.card.title id="h-stripe" class="flex items-center gap-2"><x-lucide name="globe" class="size-5 text-cobalt" />Stripe</x-ui.card.title>
            <x-ui.card.description>Preferred for USD &amp; EUR international card checkout via hosted Checkout Sessions.</x-ui.card.description>
            <x-ui.card.action>
                <x-ui.badge :variant="$gateways['stripe']['configured'] && $gateways['stripe']['enabled'] ? 'success' : 'muted'" dot>
                    {{ $gateways['stripe']['enabled'] ? ($gateways['stripe']['configured'] ? 'Ready' : 'Incomplete') : 'Off' }}
                </x-ui.badge>
            </x-ui.card.action>
        </x-ui.card.header>

        <form method="POST" action="{{ route('admin.gateways.update', 'stripe') }}" class="grid gap-4 p-6" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="enabled" value="0">
            <x-ui.switch id="stripe-enabled" name="enabled" value="1" :checked="$gateways['stripe']['enabled']"
                label="Enable Stripe for foreign currency invoices" description="Active for international clients billed in USD or EUR." />

            <div>
                <x-ui.field name="secret" id="stripe-secret" bag="stripe" type="password" label="Secret Key"
                    :placeholder="$gateways['stripe']['has_secret'] ? 'Saved (write-only — enter only to replace)' : 'sk_live_... or sk_test_...'"
                    input-class="font-mono" autocomplete="new-password" />
                @if ($gateways['stripe']['secret_saved'])
                    <label class="mt-2 inline-flex items-center gap-2 text-xs text-ink-soft">
                        <input type="checkbox" name="clear_secret" value="1" class="rounded border-line-strong text-cobalt focus:ring-cobalt">
                        Clear saved Secret Key from database
                    </label>
                @endif
            </div>

            <div>
                <x-ui.field name="webhook_secret" id="stripe-webhook-secret" bag="stripe" type="password" label="Webhook Signing Secret"
                    :placeholder="$gateways['stripe']['has_webhook_secret'] ? 'Saved (write-only — enter only to replace)' : 'whsec_...'"
                    input-class="font-mono" autocomplete="new-password" />
                @if ($gateways['stripe']['webhook_secret_saved'])
                    <label class="mt-2 inline-flex items-center gap-2 text-xs text-ink-soft">
                        <input type="checkbox" name="clear_webhook_secret" value="1" class="rounded border-line-strong text-cobalt focus:ring-cobalt">
                        Clear saved Webhook Secret from database
                    </label>
                @endif
            </div>

            <div class="rounded-lg border border-line-sky bg-ice/60 p-3">
                <span class="block text-xs font-medium text-ink-soft">Webhook URL (subscribe to <code class="font-mono">checkout.session.completed</code>)</span>
                <code class="mt-1 block break-all font-mono text-xs text-ink">{{ $webhooks['stripe'] }}</code>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line-sky pt-4">
                <x-ui.button type="submit" variant="primary" icon="shield-check">Save Stripe</x-ui.button>
                <x-ui.button type="submit" variant="outline" icon="plug-zap" form="test-stripe">Test connection</x-ui.button>
            </div>
        </form>
        <form id="test-stripe" method="POST" action="{{ route('admin.gateways.test', 'stripe') }}" class="hidden">@csrf</form>
    </x-ui.card>

    {{-- ========================== 3. DODO PAYMENTS ========================== --}}
    <x-ui.card as="section" id="gateway-dodo" class="scroll-mt-24" :padding="false" aria-labelledby="h-dodo">
        <x-ui.card.header border>
            <x-ui.card.title id="h-dodo" class="flex items-center gap-2"><x-lucide name="zap" class="size-5 text-cobalt" />Dodo Payments</x-ui.card.title>
            <x-ui.card.description>Merchant-of-Record global cards, Apple Pay, Google Pay &amp; wallets (INR, USD, EUR).</x-ui.card.description>
            <x-ui.card.action>
                <x-ui.badge :variant="$gateways['dodo']['configured'] && $gateways['dodo']['enabled'] ? 'success' : 'muted'" dot>
                    {{ $gateways['dodo']['enabled'] ? ($gateways['dodo']['configured'] ? ($gateways['dodo']['test_mode'] ? 'Test' : 'Ready') : 'Incomplete') : 'Off' }}
                </x-ui.badge>
            </x-ui.card.action>
        </x-ui.card.header>

        <form method="POST" action="{{ route('admin.gateways.update', 'dodo') }}" class="grid gap-4 p-6" novalidate>
            @csrf
            @method('PUT')
            <div class="grid gap-3">
                <input type="hidden" name="enabled" value="0">
                <x-ui.switch id="dodo-enabled" name="enabled" value="1" :checked="$gateways['dodo']['enabled']"
                    label="Enable Dodo Payments" description="Available as a checkout option across INR, USD and EUR invoices." />

                <input type="hidden" name="test_mode" value="0">
                <x-ui.switch id="dodo-test" name="test_mode" value="1" :checked="$gateways['dodo']['test_mode']"
                    label="Sandbox / Test mode" description="Off = live.dodopayments.com · On = test.dodopayments.com." />
            </div>

            <div>
                <x-ui.field name="api_key" id="dodo-api-key" bag="dodo" type="password" label="API Key (Bearer)"
                    :placeholder="$gateways['dodo']['has_api_key'] ? 'Saved (write-only — enter only to replace)' : 'Paste Dodo Payments API Key'"
                    input-class="font-mono" autocomplete="new-password" />
                @if ($gateways['dodo']['api_key_saved'])
                    <label class="mt-2 inline-flex items-center gap-2 text-xs text-ink-soft">
                        <input type="checkbox" name="clear_api_key" value="1" class="rounded border-line-strong text-cobalt focus:ring-cobalt">
                        Clear saved API Key from database
                    </label>
                @endif
            </div>

            <div>
                <x-ui.field name="webhook_secret" id="dodo-webhook-secret" bag="dodo" type="password" label="Webhook Secret"
                    :placeholder="$gateways['dodo']['has_webhook_secret'] ? 'Saved (write-only — enter only to replace)' : 'whsec_...'"
                    input-class="font-mono" autocomplete="new-password" />
                @if ($gateways['dodo']['webhook_secret_saved'])
                    <label class="mt-2 inline-flex items-center gap-2 text-xs text-ink-soft">
                        <input type="checkbox" name="clear_webhook_secret" value="1" class="rounded border-line-strong text-cobalt focus:ring-cobalt">
                        Clear saved Webhook Secret from database
                    </label>
                @endif
            </div>

            <x-ui.field name="product_id" id="dodo-product-id" bag="dodo" label="Default Product ID (optional)" :value="$gateways['dodo']['product_id']"
                hint="Required by Dodo if your account maps custom dynamic invoice checkouts to one Pay-What-You-Want / Invoice product."
                input-class="font-mono" placeholder="pdt_..." autocomplete="off" spellcheck="false" />

            <div class="rounded-lg border border-line-sky bg-ice/60 p-3">
                <span class="block text-xs font-medium text-ink-soft">Webhook URL (Standard Webhooks — subscribe to <code class="font-mono">payment.succeeded</code>)</span>
                <code class="mt-1 block break-all font-mono text-xs text-ink">{{ $webhooks['dodo'] }}</code>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line-sky pt-4">
                <x-ui.button type="submit" variant="primary" icon="shield-check">Save Dodo Payments</x-ui.button>
                <x-ui.button type="submit" variant="outline" icon="plug-zap" form="test-dodo">Test connection</x-ui.button>
            </div>
        </form>
        <form id="test-dodo" method="POST" action="{{ route('admin.gateways.test', 'dodo') }}" class="hidden">@csrf</form>
    </x-ui.card>

    {{-- ========================== 4. OFFLINE BANK / UPI ========================== --}}
    <x-ui.card as="section" id="gateway-usdt" class="scroll-mt-24" :padding="false" aria-labelledby="h-usdt">
        <x-ui.card.header border>
            <x-ui.card.title id="h-usdt" class="flex items-center gap-2"><x-lucide name="badge-check" class="size-5 text-cobalt" />USDT (TRC20 / BEP20)</x-ui.card.title>
            <x-ui.card.description>Clients add wallet funds and pay invoices in USDT. Payments are confirmed from the public chain by themselves and go straight to your own wallet.</x-ui.card.description>
            <x-ui.card.action>
                <x-ui.badge :variant="$usdt['configured'] && $usdt['enabled'] ? 'success' : 'muted'" dot>{{ $usdt['enabled'] ? ($usdt['configured'] ? 'Ready' : 'Add an address') : 'Off' }}</x-ui.badge>
            </x-ui.card.action>
        </x-ui.card.header>

        <form method="POST" action="{{ route('admin.gateways.update', 'usdt') }}" class="grid gap-4 p-6" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="enabled" value="0">
            <x-ui.switch id="usdt-enabled" name="enabled" value="1" :checked="$usdt['enabled']" label="Accept USDT" description="Shown in the client's wallet, at checkout and on unpaid invoices." />
            <x-ui.alert variant="warning">Enter only the receiving addresses. Never enter a private key or a seed phrase, here or anywhere else.</x-ui.alert>
            <x-ui.field name="trc20" id="usdt-trc20" bag="usdt" label="Your TRC20 address (Tron)" :value="$usdt['trc20']" input-class="font-mono" placeholder="T…" maxlength="64" autocomplete="off" spellcheck="false" hint="Empty = this network is not offered. The QR code is made from the address." />
            <x-ui.field name="bep20" id="usdt-bep20" bag="usdt" label="Your BEP20 address (BNB Smart Chain)" :value="$usdt['bep20']" input-class="font-mono" placeholder="0x…" maxlength="64" autocomplete="off" spellcheck="false" />
            <x-ui.field name="min" id="usdt-min" bag="usdt" label="Smallest wallet top-up (USDT)" type="number" step="0.01" min="1" :value="$usdt['min']" />
            <div>
                <x-ui.field name="trongrid_key" id="usdt-key" bag="usdt" type="password" label="TronGrid API key (optional)" :placeholder="$usdt['key_saved'] ? 'Saved (write-only, enter only to replace)' : 'Only needed with many payments a day'" input-class="font-mono" autocomplete="new-password" />
                @if ($usdt['key_saved'])
                    <label class="mt-2 inline-flex items-center gap-2 text-xs text-ink-soft"><input type="checkbox" name="clear_trongrid_key" value="1" class="rounded border-line-strong text-cobalt focus:ring-cobalt">Clear the saved key</label>
                @endif
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line-sky pt-4">
                <x-ui.button type="submit" variant="primary" icon="shield-check">Save USDT</x-ui.button>
                <x-ui.button type="submit" variant="outline" icon="zap" form="test-usdt">Test connection</x-ui.button>
            </div>
        </form>
        <form id="test-usdt" method="POST" action="{{ route('admin.gateways.test', 'usdt') }}">@csrf</form>
    </x-ui.card>

    <x-ui.card as="section" id="gateway-offline" class="scroll-mt-24" :padding="false" aria-labelledby="h-offline">
        <x-ui.card.header border>
            <x-ui.card.title id="h-offline" class="flex items-center gap-2"><x-lucide name="wallet" class="size-5 text-cobalt" />Offline Bank Transfer / UPI</x-ui.card.title>
            <x-ui.card.description>Show your UPI ID &amp; NEFT/IMPS details on checkout and unpaid invoices; staff mark paid on UTR receipt.</x-ui.card.description>
            <x-ui.card.action>
                <x-ui.badge :variant="$gateways['offline']['configured'] && $gateways['offline']['enabled'] ? 'success' : 'muted'" dot>
                    {{ $gateways['offline']['enabled'] ? ($gateways['offline']['configured'] ? 'Ready' : 'Add details') : 'Off' }}
                </x-ui.badge>
            </x-ui.card.action>
        </x-ui.card.header>

        <form method="POST" action="{{ route('admin.gateways.update', 'offline') }}" class="grid gap-4 p-6" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="enabled" value="0">
            <x-ui.switch id="offline-enabled" name="enabled" value="1" :checked="$gateways['offline']['enabled']"
                label="Enable Offline Bank / UPI option" description="Adds this option to checkout and displays transfer instructions on unpaid invoices." />

            <x-ui.field name="title" id="offline-title" bag="offline" label="Display name on checkout" :value="$gateways['offline']['title']"
                placeholder="Bank transfer / UPI" />

            <x-ui.field name="upi_id" id="offline-upi" bag="offline" label="UPI ID (optional)" :value="$gateways['offline']['upi_id']"
                input-class="font-mono" placeholder="ambitionhost@icici" autocomplete="off" spellcheck="false" />

            <x-ui.field name="bank_details" id="offline-bank" bag="offline" type="textarea" rows="4" label="Bank account details (NEFT / IMPS / RTGS)"
                :value="$gateways['offline']['bank_details']"
                placeholder="Account Name: AmbitionHost&#10;Account No: 123456789012&#10;IFSC: ICIC0000001&#10;Bank: ICICI Bank" />

            <x-ui.field name="instructions" id="offline-instructions" bag="offline" type="textarea" rows="3" label="Client instructions"
                :value="$gateways['offline']['instructions']"
                placeholder="Mention your Invoice # in remarks and send the UTR / transaction ID via ticket or WhatsApp." />

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line-sky pt-4">
                <x-ui.button type="submit" variant="primary" icon="shield-check">Save Offline Bank / UPI</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</div>
@endsection
