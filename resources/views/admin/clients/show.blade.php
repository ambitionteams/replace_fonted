@extends('layouts.admin', ['title' => $client->name])

@php
    $staff = auth()->user();
    $tabs = [
        'services' => ['Services', 'server', request('sq') ? $client->services()->count() : $services->total()],
        'domains' => ['Domains', 'globe', request('dq') ? $client->domains()->count() : $domains->total()],
        'invoices' => ['Invoices', 'receipt-indian-rupee', $invoices->total()],
        'tickets' => ['Tickets', 'life-buoy', $tickets->total()],
        'emails' => ['Emails', 'mail', $emailLogs->total()],
        'transfers' => ['Transfers', 'arrow-right-left', $transfers->count()],
        'activity' => ['Activity', 'history', $activityLogs->total()],
    ];
@endphp

@section('admin')
<x-ui.page-header icon="user-round" tone="violet" :title="$client->name" :breadcrumb="[['Clients', route('admin.clients')], [$client->name]]">
    <div class="mt-2 flex flex-wrap items-center gap-2">
        @if ($client->clientLabel())<x-ui.badge variant="outline" class="price">{{ $client->clientLabel() }}</x-ui.badge>@endif
        <x-status :status="$client->status" />
        @if ($client->hasTwoFactor())<x-ui.badge variant="success" dot>2FA on</x-ui.badge>@endif
        @if ($client->hasEmailTwoFactor())<x-ui.badge variant="success" dot>Email 2-step on</x-ui.badge>@endif
        @if ($client->role !== 'client')<x-ui.badge variant="info" dot>{{ $client->staffRoleName() }}</x-ui.badge>@endif
        <span class="text-sm">{{ $client->email }} · joined {{ $client->created_at->format('j M Y') }}</span>
    </div>
    <x-slot:actions>
        @if ($staff->hasPermission('clients.login_as') && \App\Support\Impersonation::canTarget($client))
            <form method="POST" action="{{ route('admin.clients.login-as', $client) }}" data-confirm="Log in as {{ $client->name }}? You leave the admin until you press Back to admin. Passwords, two-step and transfers stay locked.">
                @csrf
                <x-ui.button variant="outline" icon="log-in">Log in as client</x-ui.button>
            </form>
        @endif
        @if ($staff->hasPermission('wallet.topup'))<x-ui.button variant="outline" icon="wallet" href="#wallet">Wallet</x-ui.button>@endif
        @if ($staff->hasPermission('tickets.reply') && $client->role === 'client')<x-ui.button variant="outline" icon="life-buoy" :href="route('admin.tickets.create', ['client' => $client->id])">Open ticket</x-ui.button>@endif
        @if ($staff->hasPermission('orders.manage') && $client->role === 'client')
            <x-ui.button variant="primary" icon="plus" :href="route('admin.orders.create', ['client' => $client->id])">Add new order</x-ui.button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

{{-- Full-width record tabs so multi-column tables never squeeze beside profile cards --}}
<x-ui.tabs id="client" :tabs="$tabs" hash label="Client records">
            <x-ui.tabs.panel name="services">
                @if ($services->total() > \App\Http\Controllers\Admin\ClientController::TAB_PER_PAGE || request('sq'))
                    <x-ui.list-search name="sq" label="Search this client's services" placeholder="Domain, username or WHMCS id" anchor="services" page="services_page" />
                @endif
                <x-ui.table label="Services" :empty="$services->isEmpty()" :empty-title="request('sq') ? 'No service matches' : 'No services'" empty-icon="server">
                    <x-slot:head><th scope="col">Service</th><th scope="col">Registered</th><th scope="col" class="num">First payment</th><th scope="col" class="num">Recurring</th><th scope="col">Cycle</th><th scope="col">Next due</th><th scope="col">Status</th></x-slot:head>
                    @foreach ($services as $service)
                        <tr>
                            <td class="min-w-44"><a href="{{ route('admin.services.show', $service) }}" class="font-semibold text-cobalt hover:underline">{{ $service->name() }}</a>@if ($service->domain)<span class="block max-w-[16rem] truncate text-xs">{{ $service->domain }}</span>@endif @if ($service->legacy_whmcs_service_id)<span class="block text-xs">WHMCS #{{ $service->legacy_whmcs_service_id }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ $service->created_at?->format('j M Y') }}</td>
                            <td class="num whitespace-nowrap">@if ($service->first_payment_amount !== null)<x-money :amount="$service->first_payment_amount" :currency="$service->currency" />@else – @endif</td>
                            <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$service->recurring_amount" :currency="$service->currency" /></td>
                            <td>{{ $service->cycleLabel() }}</td>
                            <td class="whitespace-nowrap">{{ $service->next_due_at?->format('j M Y') }}</td>
                            <td><x-status :status="$service->status" /></td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pagination :paginator="$services" />
            </x-ui.tabs.panel>

            <x-ui.tabs.panel name="domains">
                @if ($domains->total() > \App\Http\Controllers\Admin\ClientController::TAB_PER_PAGE || request('dq'))
                    <x-ui.list-search name="dq" label="Search this client's domains" placeholder="Domain name or WHMCS id" anchor="domains" page="domains_page" />
                @endif
                <x-ui.table label="Domains" :empty="$domains->isEmpty()" :empty-title="request('dq') ? 'No domain matches' : 'No domains'" empty-icon="globe">
                    <x-slot:head><th scope="col">Domain</th><th scope="col">Registered</th><th scope="col" class="num">First payment</th><th scope="col" class="num">Recurring / yr</th><th scope="col">Expires</th><th scope="col">Status</th></x-slot:head>
                    @foreach ($domains as $domain)
                        <tr>
                            <td class="whitespace-nowrap font-semibold text-ink">
                                @if (Route::has('admin.domains.show'))
                                    <a href="{{ route('admin.domains.show', $domain) }}" class="text-cobalt hover:underline">{{ $domain->name }}</a>
                                @else
                                    {{ $domain->name }}
                                @endif
                                @if ($domain->legacy_whmcs_domain_id)
                                    <span class="block text-xs font-normal text-ink-soft">WHMCS #{{ $domain->legacy_whmcs_domain_id }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">{{ ($domain->registered_at ?? $domain->created_at)?->format('j M Y') }}</td>
                            <td class="num whitespace-nowrap">@if ($domain->first_payment_amount !== null)<x-money :amount="$domain->first_payment_amount" :currency="$domain->currency" />@else – @endif</td>
                            <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$domain->recurring_amount" :currency="$domain->currency" /></td>
                            <td class="whitespace-nowrap">{{ $domain->expires_at?->format('j M Y') }}</td>
                            <td><x-status :status="$domain->status" /></td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pagination :paginator="$domains" />
            </x-ui.tabs.panel>

            <x-ui.tabs.panel name="invoices">
                <x-ui.table label="Invoices" :empty="$invoices->isEmpty()" empty-title="No invoices" empty-icon="receipt-indian-rupee">
                    <x-slot:head><th scope="col">Invoice</th><th scope="col">Date</th><th scope="col" class="num">Total</th><th scope="col">Status</th></x-slot:head>
                    @foreach ($invoices as $invoice)
                        <tr>
                            <td><a href="{{ route('admin.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->displayNumber() }}</a>@if ($invoice->legacy_whmcs_invoice_id)<span class="block text-xs">WHMCS #{{ $invoice->legacy_whmcs_invoice_id }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ $invoice->created_at->format('j M Y') }}</td>
                            <td class="num whitespace-nowrap font-semibold text-ink"><x-money :amount="$invoice->total" :currency="$invoice->currency" /></td>
                            <td><x-status :status="$invoice->status" /></td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pagination :paginator="$invoices" />
            </x-ui.tabs.panel>

            <x-ui.tabs.panel name="tickets">
                <x-ui.table label="Tickets" :empty="$tickets->isEmpty()" empty-title="No tickets" empty-icon="life-buoy">
                    <x-slot:head><th scope="col">Ticket</th><th scope="col">Status</th></x-slot:head>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td><a href="{{ route('admin.tickets.show', $ticket) }}" class="font-semibold text-ink hover:text-cobalt hover:underline"><span class="text-cobalt">#{{ $ticket->number }}</span> {{ $ticket->subject }}</a></td>
                            <td class="w-32"><x-status :status="$ticket->status" /></td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pagination :paginator="$tickets" />
            </x-ui.tabs.panel>

            <x-ui.tabs.panel name="emails">
                <x-ui.table label="Emails sent" :empty="$emailLogs->isEmpty()" empty-title="No emails logged yet" empty-text="Invoices, order confirmations, ticket replies, and mass mail sent to this client appear here." empty-icon="mail">
                    <x-slot:head><th scope="col">Date</th><th scope="col">Subject &amp; message</th><th scope="col">Type</th><th scope="col">By</th>@if ($staff->hasAnyPermission('clients.edit', 'tickets.reply'))<th scope="col"><span class="sr-only">Actions</span></th>@endif</x-slot:head>
                    @foreach ($emailLogs as $log)
                        <tr>
                            <td class="whitespace-nowrap">{{ $log->created_at?->timezone('Asia/Kolkata')?->format('j M Y, H:i') }}</td>
                            <td class="min-w-60 max-w-[26rem]">
                                <span class="block font-semibold text-ink">{{ $log->subject }}</span>
                                <details class="mt-1">
                                    <summary class="cursor-pointer text-xs text-cobalt hover:underline">Preview body</summary>
                                    <pre class="mt-2 max-h-48 overflow-auto whitespace-pre-wrap rounded-lg border border-line-sky bg-ice/60 p-3 font-sans text-xs text-ink-strong">{{ $log->body }}</pre>
                                </details>
                            </td>
                            <td class="whitespace-nowrap text-xs font-mono">{{ $log->mailable ?: 'System' }}</td>
                            <td class="whitespace-nowrap text-sm">{{ $log->sentBy?->name ?? 'System' }}</td>
                            @if ($staff->hasAnyPermission('clients.edit', 'tickets.reply'))
                                <td class="text-right whitespace-nowrap">
                                    <form method="POST" action="{{ route('admin.clients.emails.resend', [$client, $log]) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="outline" size="sm" icon="send">Resend<span class="sr-only"> {{ $log->subject }}</span></x-ui.button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pagination :paginator="$emailLogs" />
            </x-ui.tabs.panel>

            <x-ui.tabs.panel name="transfers">
                <x-ui.table label="Service and domain transfers" :empty="$transfers->isEmpty()" empty-title="No transfers" empty-text="Services or domains this client sent to, or received from, another account appear here for good." empty-icon="arrow-right-left">
                    <x-slot:head><th scope="col">Requested</th><th scope="col">Item</th><th scope="col">From</th><th scope="col">To</th><th scope="col">Status</th><th scope="col">Decided</th></x-slot:head>
                    @foreach ($transfers as $t)
                        <tr>
                            <td class="whitespace-nowrap">{{ $t->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</td>
                            <td class="font-semibold text-ink">{{ $t->item_label }}</td>
                            <td class="break-all">{{ $t->from_email }}</td>
                            <td class="break-all">{{ $t->to_email }}</td>
                            <td><x-status :status="$t->displayStatus()" /></td>
                            <td class="whitespace-nowrap">{{ $t->decided_at?->timezone('Asia/Kolkata')?->format('j M Y, H:i') ?? '—' }}</td>
                        </tr>
                    @endforeach
                </x-ui.table>
                @if ($staff->hasPermission('clients.view'))<x-ui.button variant="link" :href="route('admin.transfers', ['q' => $client->email])" class="mt-2">Full transfer log</x-ui.button>@endif
            </x-ui.tabs.panel>

            <x-ui.tabs.panel name="activity">
                <x-ui.table label="Client activity log" :empty="$activityLogs->isEmpty()" empty-title="No activity recorded yet" empty-icon="history">
                    <x-slot:head><th scope="col">Date</th><th scope="col">Action</th><th scope="col">Actor</th><th scope="col">IP</th></x-slot:head>
                    @foreach ($activityLogs as $entry)
                        <tr>
                            <td class="whitespace-nowrap">{{ $entry->created_at?->timezone('Asia/Kolkata')?->format('j M Y, H:i') }}</td>
                            <td class="font-mono text-xs text-ink">{{ $entry->action }}</td>
                            <td class="whitespace-nowrap text-sm">{{ $entry->user?->name ?? 'System' }}</td>
                            <td class="whitespace-nowrap font-mono text-xs">{{ $entry->ip ?? '—' }}</td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pagination :paginator="$activityLogs" />
            </x-ui.tabs.panel>
        </x-ui.tabs>

<div @class(['mt-6 grid grid-cols-1 items-start gap-6 lg:grid-cols-2', 'xl:grid-cols-3' => $staff->hasPermission('clients.edit')])>
        <x-ui.card as="section" aria-labelledby="h-details" :padding="false">
            <x-ui.card.header border><x-ui.card.title id="h-details">Details</x-ui.card.title></x-ui.card.header>
            <dl class="divide-y divide-line-sky text-sm">
                @php
                    $details = array_filter([
                        'Client ID' => [$client->clientLabel() ?? '–', 'price'],
                        'Support PIN' => $client->support_pin ? [$client->support_pin, 'price tracking-widest'] : null,
                        'Email' => [$client->email, 'break-all'],
                        'Phone' => [$client->phone ?: '—', ''],
                        'Account type' => [\App\Models\User::ACCOUNT_TYPES[$client->account_type] ?? 'Personal', ''],
                        'Company' => [$client->company ?: '—', ''],
                        'GSTIN' => [$client->gstin ?: '—', 'font-mono text-xs'],
                        'Tax ID' => $client->tax_id ? [$client->tax_id, ''] : null,
                        'Email verified' => [$client->email_verified_at?->format('j M Y') ?? 'Not yet', ''],
                        'Address' => [collect([$client->address_line1, $client->address_line2, $client->city, $client->stateName(), $client->postcode, $client->country])->filter()->implode(', ') ?: '—', ''],
                        'WHMCS client ID' => $client->legacy_whmcs_client_id ? [$client->legacy_whmcs_client_id, ''] : null,
                        'Password' => $client->legacy_password ? ['Imported from WHMCS, upgrades at first login', ''] : null,
                        'Joined' => [$client->created_at->format('j M Y'), ''],
                    ]);
                @endphp
                @foreach ($details as $label => [$value, $class])
                    <div class="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-3 px-6 py-2.5"><dt>{{ $label }}</dt><dd class="font-semibold text-ink {{ $class }}">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </x-ui.card>

        <x-ui.card as="section" id="wallet" class="scroll-mt-24" aria-labelledby="h-wallet" :padding="false">
            <x-ui.card.header border>
                <x-ui.card.title id="h-wallet" class="flex items-center gap-2"><x-lucide name="wallet" class="size-5 text-cobalt" />Wallet</x-ui.card.title>
                <x-ui.card.description>No GST on wallet funds, and none on an invoice paid from the wallet: the client pays the price only.</x-ui.card.description>
            </x-ui.card.header>
            <div class="px-6 pt-5">
                <p class="price font-display text-3xl font-bold text-ink"><x-money :amount="$client->wallet_balance" :currency="$walletCurrency" /></p>
                @if ($walletLines->isNotEmpty())
                    <ul class="mt-3 divide-y divide-line-sky text-sm">
                        @foreach ($walletLines as $t)
                            <li class="flex items-start justify-between gap-3 py-2">
                                <span class="min-w-0"><span class="block font-semibold text-ink">{{ $t->label() }}</span><span class="block break-all text-xs">{{ $t->reference ?: $t->note }}</span><span class="block text-xs">{{ $t->created_at->format('j M Y') }}</span></span>
                                <span @class(['price shrink-0 font-semibold', 'text-emerald-strong' => $t->type === 'credit', 'text-ink' => $t->type === 'debit'])>{{ $t->type === 'credit' ? '+' : '−' }}<x-money :amount="$t->amount" :currency="$t->currency" /></span>
                            </li>
                        @endforeach
                    </ul>
                    <x-ui.button variant="link" :href="route('admin.wallet', ['q' => $client->email])" class="mt-1">All wallet activity</x-ui.button>
                @endif
            </div>
            @if ($staff->hasPermission('wallet.topup'))
                <form method="POST" action="{{ route('admin.clients.wallet', $client) }}" class="mt-5 grid gap-4 border-t border-line-sky px-6 py-5" novalidate>
                    @csrf
                    <fieldset class="grid gap-2">
                        <legend class="mb-2 text-sm font-semibold text-ink">Action</legend>
                        @foreach (['topup' => 'Add funds (payment received)', 'credit' => 'Credit adjustment', 'debit' => 'Deduct from wallet'] as $value => $label)
                            <x-ui.radio name="action" :value="$value" :id="'w-action-'.$value" :label="$label" :checked="old('action', 'topup') === $value" />
                        @endforeach
                        @error('action')<p class="text-sm font-medium text-danger">{{ $message }}</p>@enderror
                    </fieldset>
                    <div class="grid grid-cols-[minmax(0,1fr)_6.5rem] gap-3">
                        <x-ui.field name="amount" id="w-amount" label="Amount" type="number" step="0.01" min="0.01" inputmode="decimal" required />
                        <x-ui.field name="currency" id="w-currency" label="Currency" type="select" :options="collect(array_keys(app(\App\Services\Pricing\PricingService::class)->currencies()))->mapWithKeys(fn ($c) => [$c => $c])->all()" :value="$walletCurrency" />
                    </div>
                    <x-ui.field name="method" id="w-method" label="Paid by" type="select" :options="['' => 'Choose'] + \App\Models\WalletTransaction::METHODS" />
                    <x-ui.field name="reference" id="w-ref" label="Transaction ID" hint="Required to add funds or credit." maxlength="120" input-class="font-mono" autocomplete="off" placeholder="UTR / UPI ref. no." />
                    <x-ui.field name="note" id="w-note" label="Note" hint="Required for adjustments." maxlength="255" />
                    <x-ui.button variant="primary" icon="check" class="w-full">Save to wallet</x-ui.button>
                </form>
            @endif
        </x-ui.card>

        @if ($staff->hasPermission('clients.edit') && (! $client->isStaff() || $staff->hasPermission('staff.manage')))
            <x-ui.card as="section" id="security" class="scroll-mt-24" title="Login email & two-step" description="Clients cannot change their login email: only staff do it here, after checking the support PIN.">
                <form method="POST" action="{{ route('admin.clients.email', $client) }}" class="grid gap-4" novalidate>
                    @csrf @method('PUT')
                    <x-ui.field name="email" id="c-email" label="Login email" type="email" :value="$client->email" bag="clientEmail" required autocomplete="off" />
                    <x-ui.field name="reason" id="c-email-reason" label="Reason" bag="clientEmail" required maxlength="300" placeholder="e.g. Lost mailbox, PIN checked on ticket #123" hint="Saved in the audit log with the old and new email." />
                    <x-ui.button variant="outline" icon="mail" class="w-fit">Change email</x-ui.button>
                </form>
                <form method="POST" action="{{ route('admin.clients.two-factor', $client) }}" class="mt-5 grid gap-3 border-t border-line-sky pt-5" novalidate>
                    @csrf @method('PUT')
                    <input type="hidden" name="enabled" value="0">
                    <x-ui.switch name="enabled" value="1" id="c-2fa" :checked="$client->hasEmailTwoFactor()" label="Email code at every login"
                        :description="$client->hasEmailTwoFactor() ? 'On since '.$client->email_two_factor_at->format('j M Y').'.' : 'Off: password only.'" />
                    <x-ui.field name="reason" id="c-2fa-reason" label="Reason (optional)" maxlength="300" />
                    <x-ui.button variant="outline" icon="shield-check" class="w-fit">Save two-step</x-ui.button>
                </form>
            </x-ui.card>
        @endif

        @if ($staff->hasPermission('clients.edit'))
            <x-ui.card as="section" title="Access" description="Role and whether the account can sign in.">
                <form method="POST" action="{{ route('admin.clients.update', $client) }}" class="grid gap-4" novalidate autocomplete="off">
                    @csrf @method('PUT')
                    <x-ui.field name="role" id="c-role" label="Role" type="select" :options="\App\Models\User::ROLES" :value="$client->role" />
                    <x-ui.field name="status" id="c-status" label="Account" type="select" :options="['active' => 'Active', 'inactive' => 'Inactive', 'closed' => 'Closed (cannot log in)']" :value="$client->status" />
                    <x-ui.button variant="outline" class="w-fit">Save access</x-ui.button>
                </form>
            </x-ui.card>
        @endif
</div>
@endsection
