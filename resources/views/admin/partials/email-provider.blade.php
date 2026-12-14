{{-- ResellerClub account that Titan Business Email and Google Workspace are bought from. The API key is write-only. --}}
@php
    $ep = $emailProvider;
    $v = fn ($key) => old($key, $ep['values'][$key]);
    $balance = $ep['balance'];
@endphp
<x-ui.card as="section" id="email-provider" class="scroll-mt-24" aria-labelledby="h-email-provider" :padding="false">
    <x-ui.card.header border>
        <x-ui.card.title id="h-email-provider">Email provider (ResellerClub)</x-ui.card.title>
        <x-ui.card.description>Titan Business Email and Google Workspace are bought here automatically when a client pays, from your ResellerClub balance. The client only sees your brand.</x-ui.card.description>
        <x-ui.card.action>
            @if ($ep['configured'])<x-ui.badge variant="success" dot>Connected details saved</x-ui.badge>@else<x-ui.badge variant="warning" dot>Not set up</x-ui.badge>@endif
        </x-ui.card.action>
    </x-ui.card.header>

    <div class="grid gap-4 border-b border-line-sky p-6 md:grid-cols-[minmax(0,1fr)_auto] md:items-center">
        <div class="flex min-w-0 items-center gap-4">
            <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-emerald-tint text-emerald-strong ring-1 ring-inset ring-emerald/20"><x-lucide name="wallet" class="size-6" /></span>
            <div class="min-w-0">
                <p class="text-sm">ResellerClub balance</p>
                @if ($balance)
                    <p class="font-display text-2xl font-semibold text-ink">{{ trim($balance['currency'].' '.number_format($balance['available'], 2)) }}</p>
                    <p class="text-sm">Checked {{ \Illuminate\Support\Carbon::parse($balance['at'])->diffForHumans() }}. Orders wait when it is at or below {{ number_format((float) $v('resellerclub_min_balance'), 2) }}.</p>
                @else
                    <p class="font-semibold text-ink">Not checked yet</p>
                    <p class="text-sm">Save the details, then press Check balance.</p>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-ui.button variant="outline" icon="refresh-cw" form="email-provider-balance">Check balance</x-ui.button>
            <x-ui.button variant="secondary" icon="external-link" :href="$ep['panel_url']" target="_blank" rel="noopener">Add funds in ResellerClub</x-ui.button>
        </div>
        @if ($ep['waiting'] > 0)
            <x-ui.alert variant="warning" icon="clock" class="md:col-span-2" title="{{ $ep['waiting'] }} paid email {{ str('order')->plural($ep['waiting']) }} waiting">
                Each one shows its reason on the service. After adding funds or fixing the settings, retry them all at once.
                <x-slot:actions><x-ui.button size="sm" variant="primary" icon="play" form="email-provider-retry">Check balance and retry</x-ui.button></x-slot:actions>
            </x-ui.alert>
        @endif
        <p class="text-sm md:col-span-2">ResellerClub has no API to add funds, so top up in its panel. Funds are never taken from a client's wallet here.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.email-provider') }}" novalidate>
        @csrf @method('PUT')
        <div class="grid gap-5 p-6 md:grid-cols-2">
            <x-form.field name="resellerclub_reseller_id" id="rc-reseller" bag="emailProvider" label="Reseller ID (auth-userid)" :value="$v('resellerclub_reseller_id')" inputmode="numeric" spellcheck="false"
                          hint="ResellerClub > Settings > Personal information." />
            <x-form.field name="resellerclub_customer_id" id="rc-customer" bag="emailProvider" label="Customer ID (optional)" :value="$v('resellerclub_customer_id')" inputmode="numeric" spellcheck="false"
                          hint="Leave blank: each client gets their own ResellerClub customer from their billing details (found by email if it already exists), like ordering in the panel. Fill it only to put every order under one customer." />
            <div class="grid gap-3 md:col-span-2">
                <x-form.field name="resellerclub_api_key" id="rc-key" type="password" bag="emailProvider" label="API key"
                              autocomplete="new-password" spellcheck="false"
                              :placeholder="$ep['key_saved'] ? 'Saved. Leave blank to keep it' : 'Paste the API key'"
                              :hint="$ep['key_saved'] ? 'A key is saved (encrypted). Type a new one only to replace it.' : 'ResellerClub > Settings > API. Also add this server\'s IP address to the API allow-list there.'" />
                @if ($ep['key_saved'])
                    <x-ui.checkbox name="resellerclub_clear_key" value="1" id="rc-clear" label="Remove the saved key" />
                @endif
            </div>
            <x-form.field name="resellerclub_min_balance" id="rc-min" type="number" step="0.01" min="0" bag="emailProvider" label="Keep at least this balance" :value="$v('resellerclub_min_balance')"
                          hint="An order waits for staff when the balance is at or below this amount." />
            <x-form.field name="resellerclub_panel_url" id="rc-panel" bag="emailProvider" label="ResellerClub panel address" :value="$v('resellerclub_panel_url')" :placeholder="config('email_providers.resellerclub.panel_url')"
                          hint="Used by the Add funds button." />
            <div class="grid gap-4 md:col-span-2">
                <input type="hidden" name="resellerclub_auto" value="0">
                <x-ui.switch name="resellerclub_auto" value="1" id="rc-auto" :checked="$v('resellerclub_auto') === '1'"
                             label="Buy automatically after payment" description="When the balance allows, the order is placed, the service turns active and the client gets the login details. Otherwise it waits and the team gets a Telegram and email alert." />
                <input type="hidden" name="resellerclub_sandbox" value="0">
                <x-ui.switch name="resellerclub_sandbox" value="1" id="rc-sandbox" :checked="$v('resellerclub_sandbox') === '1'"
                             label="Test mode (test.httpapi.com)" description="Use ResellerClub's demo API with a demo reseller account. Nothing is bought." />
            </div>
            <div class="rounded-lg border border-line-sky bg-ice/60 p-4 text-sm md:col-span-2">
                <p class="font-semibold text-ink">Link your plans</p>
                <p class="mt-1">At <a href="{{ route('admin.pricing') }}" class="font-semibold text-cobalt hover:underline">Products &amp; pricing</a>, open each email plan, go to Set-up, choose Automatic with
                    @foreach ($ep['modules'] as $module)<span class="font-semibold text-ink">{{ $module['label'] }}</span>@if (! $loop->last) or @endif @endforeach
                    and enter the ResellerClub plan ID. Your prices stay as you set them.</p>
            </div>
        </div>
        <x-ui.card.footer>
            <x-ui.button variant="primary" icon="check">Save email provider</x-ui.button>
        </x-ui.card.footer>
    </form>
    <form id="email-provider-balance" method="POST" action="{{ route('admin.settings.email-provider.balance') }}" class="hidden">@csrf</form>
    <form id="email-provider-retry" method="POST" action="{{ route('admin.settings.email-provider.balance') }}" class="hidden">@csrf<input type="hidden" name="retry" value="1"></form>
</x-ui.card>
