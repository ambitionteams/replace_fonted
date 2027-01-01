@extends('layouts.admin', ['title' => 'Order '.$order->number])

@php
    $staff = auth()->user();
    $manage = $staff->hasPermission('orders.manage');
    $status = $order->orderStatus();
    $payment = $order->paymentStatus();
    $renewals = $firstInvoice?->items->where('kind', 'renew_domain') ?? collect();
    $bulkDomains = $staff->hasPermission('domains.manage') && $order->domains->isNotEmpty();
    // Live items the cancel dialog asks about. Orders of a WHMCS that is still open are cancelled there.
    $fromWhmcs = $order->legacy_whmcs_order_id && ! \App\Support\WhmcsSync::closed();
    $live = $fromWhmcs ? collect() : $order->services->whereIn('status', ['active', 'suspended']);
    $liveDomains = $fromWhmcs ? collect() : $order->domains->where('status', 'active');
    $awaitsPayment = $status === 'pending' && $order->awaitsPayment();
    $closed = in_array($status, ['cancelled', 'fraud'], true);
    $canAccept = \App\Models\Order::mayBeAcceptedBy($staff);
    // Accept with the transaction ID of a payment made outside the website (owner 2027-01-01).
    $openInvoices = $order->invoices->where('type', 'tax')->where('status', 'unpaid');
    $payAndAccept = $awaitsPayment && ! $fromWhmcs && $canAccept && \App\Models\Order::mayRecordPayment($staff) && $openInvoices->count() === 1 ? $openInvoices->first() : null;
    $fmt = fn ($at) => $at ? \Illuminate\Support\Carbon::parse($at)->timezone('Asia/Kolkata')->format('j M Y, H:i') : '–';
@endphp

@section('admin')
<x-ui.page-header icon="shopping-cart" tone="cobalt" :title="'Order '.$order->number" :breadcrumb="[['Orders', route('admin.orders')], [$order->number]]"
    :description="'Placed '.$order->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i').($order->placedBy ? ' by staff: '.$order->placedBy->name : '').($order->accepted_at ? ' · accepted '.$order->accepted_at->timezone('Asia/Kolkata')->format('j M Y, H:i').($order->acceptedBy ? ' by '.$order->acceptedBy->name : '') : '')">
    <div class="mt-2 flex flex-wrap items-center gap-2"><x-status :status="$status" /><x-status :status="$payment" /></div>
    @if (! $manage && $canAccept && ($payAndAccept || ($status === 'pending' && ! $awaitsPayment)))
        <x-slot:actions>
            @if ($payAndAccept)
                <x-ui.button type="button" variant="primary" icon="check" data-dialog-open="order-accept">Accept order</x-ui.button>
            @else
                <form method="POST" action="{{ route('admin.orders.status', $order) }}">@csrf<x-ui.button variant="primary" name="action" value="accept" icon="check">Accept order</x-ui.button></form>
            @endif
        </x-slot:actions>
    @endif
    @if ($manage)
        <x-slot:actions>
            <form id="order-status" method="POST" action="{{ route('admin.orders.status', $order) }}" class="flex flex-wrap gap-2">
                @csrf
                @if ($payAndAccept)
                    <x-ui.button type="button" variant="primary" icon="check" data-dialog-open="order-accept">Accept order</x-ui.button>
                @endif
                @if ($awaitsPayment && $firstInvoice)
                    @can('invoices.view')<x-ui.button :variant="$payAndAccept ? 'outline' : 'primary'" icon="receipt" :href="route('admin.invoices.show', $firstInvoice)">Open unpaid invoice</x-ui.button>@endcan
                @elseif ($status === 'pending' && ! $awaitsPayment)
                    <x-ui.button variant="primary" name="action" value="accept" icon="check">Accept order</x-ui.button>
                @endif
                @if ($status !== 'pending')
                    <x-ui.button variant="outline" name="action" value="pending" icon="rotate-ccw">Set back to pending</x-ui.button>
                @endif
            </form>
            @if (in_array($status, ['pending', 'active', 'cancelled', 'fraud'], true))
                <x-ui.dropdown id="order-more" label="More order actions" trigger-class="inline-flex h-9.5 items-center gap-2 rounded-lg border border-line-strong bg-paper px-3 text-sm font-semibold text-ink shadow-xs hover:bg-cloud focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/30">
                    <x-slot:trigger>More<x-lucide name="chevron-down" class="size-4" /></x-slot:trigger>
                    @if (in_array($status, ['pending', 'active'], true))
                        <x-ui.dropdown.item icon="ban" data-dialog-open="order-cancel">Cancel order…</x-ui.dropdown.item>
                        <x-ui.dropdown.item icon="shield-alert" variant="destructive" data-dialog-open="order-fraud">Mark as fraud…</x-ui.dropdown.item>
                    @endif
                    @if ($closed && $live->isNotEmpty())
                        <x-ui.dropdown.item icon="ban" data-dialog-open="order-cancel">Cancel its active services…</x-ui.dropdown.item>
                    @endif
                    @if ($closed)
                        <x-ui.dropdown.item icon="trash-2" variant="destructive" data-dialog-open="order-delete">Delete order…</x-ui.dropdown.item>
                    @endif
                </x-ui.dropdown>
            @endif
        </x-slot:actions>
    @endif
</x-ui.page-header>

@if ($payAndAccept)
    <x-ui.dialog.confirm id="order-accept" class="w-[min(38rem,calc(100vw-2rem))]!" title="Accept order {{ $order->number }}" :action="route('admin.orders.status', $order)" variant="primary" icon="check" confirm="Record payment and accept">
        The client has paid? Enter how and the transaction ID. The invoice becomes paid and the order is accepted.
        <x-slot:fields><input type="hidden" name="action" value="accept"></x-slot:fields>
        <x-admin.payment-received id="oa" :client="$order->user" class="mt-4" required :price="app(\App\Services\Billing\WalletService::class)->priceOf($payAndAccept)" :full="$payAndAccept->balance()" :currency="$payAndAccept->currency" :tax="$payAndAccept->taxTotal() > 0 && ! $payAndAccept->hasPartSettled()" />
    </x-ui.dialog.confirm>
@endif

@if ($order->legacy_whmcs_order_id && ! \App\Support\WhmcsSync::closed())
    <x-ui.alert variant="info" class="mb-6">Imported from WHMCS (order ID {{ $order->legacy_whmcs_order_id }}). While WHMCS is still open, accept or cancel it in WHMCS: the live sync brings the change here.</x-ui.alert>
@endif

@if ($manage)
    @if ($awaitsPayment)
        <x-ui.alert variant="warning" class="mb-6">This order is not paid yet, so it cannot be accepted. It moves on by itself when the client pays online. Paid on WhatsApp, UPI or bank? Press Accept order and enter the transaction ID.@if ($order->services->whereIn('status', ['active', 'suspended'])->isNotEmpty()) A service in it is already active: open it and set the status to Pending under Product details until it is paid.@endif</x-ui.alert>
    @elseif ($status === 'pending')
        <x-ui.alert variant="info" class="mb-6">Accept runs the automation for paid items: hosting accounts and VPS are created, domains go to the domain team (or are bought at once when the TLD has auto-purchase on).</x-ui.alert>
    @endif
    @if ($closed && $live->isNotEmpty())
        <x-ui.alert variant="warning" title="This order is cancelled, but {{ $live->count() }} {{ \Illuminate\Support\Str::plural('service', $live->count()) }} in it {{ $live->count() === 1 ? 'is' : 'are' }} still active" class="mb-6">
            The client still sees {{ $live->map(fn ($s) => $s->name().($s->domain ? ' ('.$s->domain.')' : ''))->implode(', ') }} as active.
            <x-ui.button type="button" variant="outline" size="sm" icon="ban" class="mt-3" data-dialog-open="order-cancel">Cancel its active services</x-ui.button>
        </x-ui.alert>
    @endif
    @if (! $closed || $live->isNotEmpty())
        <x-ui.dialog.confirm id="order-cancel" :title="$closed ? 'Cancel the active services of '.$order->number.'?' : 'Cancel order '.$order->number.'?'" :action="route('admin.orders.status', $order)" confirm="{{ $closed ? 'Cancel services' : 'Cancel order' }}" cancel="Keep">
            Unpaid invoices and items not set up yet are cancelled.
            @include('admin.orders.cancel-fields', ['key' => 'cancel'])
            <x-slot:fields><input type="hidden" name="action" value="{{ $status === 'fraud' ? 'fraud' : 'cancel' }}"></x-slot:fields>
        </x-ui.dialog.confirm>
    @endif
    @if (! $closed)
        <x-ui.dialog.confirm id="order-fraud" :title="'Mark order '.$order->number.' as fraud?'" :action="route('admin.orders.status', $order)" confirm="Mark as fraud" icon="shield-alert">
            It is cancelled like a normal cancellation.
            @include('admin.orders.cancel-fields', ['key' => 'fraud'])
            <x-slot:fields><input type="hidden" name="action" value="fraud"></x-slot:fields>
        </x-ui.dialog.confirm>
    @endif
    @if (in_array($status, ['cancelled', 'fraud'], true))
        <x-ui.dialog.confirm id="order-delete" :title="'Delete order '.$order->number.' for good?'" :action="route('admin.orders.destroy', $order)" method="DELETE" confirm="Delete order">
            Its cancelled items and never-paid invoices are deleted too. Paid invoices are kept.
        </x-ui.dialog.confirm>
    @endif
@endif

<div class="grid grid-cols-[minmax(0,1fr)] gap-6 2xl:grid-cols-[minmax(0,1fr)_21rem]">
    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-6">
        <x-ui.card as="section" aria-labelledby="h-items" :padding="false">
            <x-ui.card.header border><x-ui.card.title id="h-items">Items</x-ui.card.title></x-ui.card.header>
            @if ($bulkDomains)
                <div class="px-4 pt-4">
                    <p class="mb-2 text-xs text-ink-soft">Tick domains to mark them active, cancel or delete them together.</p>
                    @include('admin.partials.domain-bulk-bar', ['formId' => 'order-domains-bulk', 'rowClass' => 'order-domain-check'])
                </div>
            @endif
            <x-ui.table flush label="Order items" :empty="$order->services->isEmpty() && $order->domains->isEmpty() && $renewals->isEmpty()" empty-title="No items left on this order" empty-icon="package">
                <x-slot:head>@if ($bulkDomains)<th scope="col" class="w-10"><input type="checkbox" data-select-all="order-domain-check" aria-label="Select all domains on this order" class="size-4 rounded border-line-strong text-cobalt focus:ring-cobalt"></th>@endif<th scope="col">Item</th><th scope="col">Billing cycle</th><th scope="col" class="num">First payment</th><th scope="col" class="num">Recurring</th><th scope="col">Status</th></x-slot:head>
                @foreach ($order->services as $service)
                    <tr>
                        @if ($bulkDomains)<td></td>@endif
                        <td class="min-w-52">@can('services.view')<a href="{{ route('admin.services.show', $service) }}" class="font-semibold text-cobalt hover:underline">{{ $service->name() }}</a>@else<span class="font-semibold text-ink">{{ $service->name() }}</span>@endcan @if ($service->domain)<span class="block break-all text-xs">{{ $service->domain }}</span>@endif
                            @include('admin.partials.server-config')
                            @if ($service->provisioning_error)<span class="mt-1 block text-xs font-medium text-danger">{{ \Illuminate\Support\Str::limit($service->provisioning_error, 140) }}</span>
                            @elseif ($service->status === 'pending' && ! $service->isEmail() && ! $awaitsPayment && ! $fromWhmcs && ! app(\App\Services\Provisioning\Provisioner::class)->automation($service))<span class="mt-1 block text-xs font-medium text-amber-strong">{{ $service->isServer() ? 'Built by your team: accept the order, build this server, then enter its login details on the service page.' : 'This plan is set to Manual. Set it to Automatic (Products & pricing, Set-up) and it is created by itself.' }}</span>@endif</td>
                        <td>{{ $service->cycleLabel() }}</td>
                        <td class="num whitespace-nowrap">@if ($service->first_payment_amount !== null)<x-money :amount="$service->first_payment_amount" :currency="$service->currency" />@else – @endif</td>
                        <td class="num whitespace-nowrap"><x-money :amount="$service->recurring_amount" :currency="$service->currency" /></td>
                        <td><x-status :status="$service->status" /></td>
                    </tr>
                @endforeach
                @foreach ($order->domains as $domain)
                    @php $meta = $lines->get('d'.$domain->id)?->meta ?? []; $years = (int) ($meta['years'] ?? 1); @endphp
                    <tr>
                        @if ($bulkDomains)<td><input type="checkbox" name="ids[]" value="{{ $domain->id }}" form="order-domains-bulk" aria-label="Select {{ $domain->name }}" class="order-domain-check size-4 rounded border-line-strong text-cobalt focus:ring-cobalt"></td>@endif
                        <td class="min-w-52">@if (auth()->user()->hasPermission('domains.manage'))<a href="{{ route('admin.domains.show', $domain) }}" class="block break-all font-semibold text-cobalt hover:underline">{{ $domain->name }}</a><a href="{{ route('admin.domains.show', $domain) }}#f-name" class="text-xs font-medium text-cobalt hover:underline">Change name</a>@else<span class="block break-all font-semibold text-ink">{{ $domain->name }}</span>@endif<span class="block text-xs">{{ ($meta['action'] ?? 'register') === 'transfer' ? 'Transfer' : 'Registration' }}{{ $domain->pending_action ? ' · waiting for the domain team' : '' }}</span></td>
                        <td>{{ $years }} {{ \Illuminate\Support\Str::plural('year', $years) }}</td>
                        <td class="num whitespace-nowrap">@if ($domain->first_payment_amount !== null)<x-money :amount="$domain->first_payment_amount" :currency="$domain->currency" />@else – @endif</td>
                        <td class="num whitespace-nowrap"><x-money :amount="$domain->recurring_amount" :currency="$domain->currency" /> / yr</td>
                        <td><x-status :status="$domain->status" /></td>
                    </tr>
                @endforeach
                @foreach ($renewals as $item)
                    <tr>
                        @if ($bulkDomains)<td></td>@endif
                        <td class="min-w-52"><span class="block break-all font-semibold text-ink">{{ $item->description }}</span></td>
                        <td>{{ (int) ($item->meta['years'] ?? 1) }} {{ \Illuminate\Support\Str::plural('year', (int) ($item->meta['years'] ?? 1)) }}</td>
                        <td class="num whitespace-nowrap"><x-money :amount="$item->amount" :currency="$firstInvoice->currency" /></td>
                        <td class="num">–</td>
                        <td><x-status :status="$firstInvoice->status" /></td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>

        <x-ui.card as="section" aria-labelledby="h-invoices" :padding="false">
            <x-ui.card.header border><x-ui.card.title id="h-invoices">Invoices and payments</x-ui.card.title></x-ui.card.header>
            <div class="grid gap-3 p-6">
                @forelse ($order->invoices as $invoice)
                    <div class="rounded-lg border border-line-sky p-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            @can('invoices.view')<a href="{{ route('admin.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->displayNumber() }}</a>@else<span class="font-semibold text-ink">{{ $invoice->displayNumber() }}</span>@endcan
                            <span class="flex flex-wrap items-center gap-3"><x-money :amount="$invoice->total" :currency="$invoice->currency" class="price font-semibold text-ink" /><x-status :status="$invoice->status" /></span>
                        </div>
                        <p class="mt-1 text-sm">Subtotal <x-money :amount="$invoice->subtotal" :currency="$invoice->currency" />@if ($invoice->taxTotal() > 0) · tax <x-money :amount="$invoice->taxTotal()" :currency="$invoice->currency" />@endif · due {{ $invoice->due_at->format('j M Y') }}</p>
                        @if ($invoice->payments->isNotEmpty())
                            <ul class="mt-3 grid gap-1.5 border-t border-line-sky pt-3 text-sm">
                                @foreach ($invoice->payments as $p)
                                    <li class="flex flex-wrap items-center gap-2"><x-status :status="$p->status" /> {{ $p->methodLabel() }} · <x-money :amount="$p->amount" :currency="$p->currency" /> · {{ $p->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}@if ($p->gateway_payment_id)<span class="break-all font-mono text-xs">· {{ $p->gateway_payment_id }}</span>@endif</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @empty
                    <x-ui.empty-state icon="receipt-indian-rupee" title="No invoices on this order" class="border-0 py-6" />
                @endforelse
            </div>
        </x-ui.card>

        <x-ui.card as="section" aria-labelledby="h-audit" :padding="false">
            <x-ui.card.header border><x-ui.card.title id="h-audit">Audit trail</x-ui.card.title></x-ui.card.header>
            <x-ui.table flush label="Order audit trail" :empty="$audit->isEmpty()" empty-title="Nothing recorded yet" empty-icon="scroll-text">
                <x-slot:head><th scope="col">When</th><th scope="col">Who</th><th scope="col">Action</th><th scope="col">Details</th></x-slot:head>
                @foreach ($audit as $row)
                    <tr>
                        <td class="whitespace-nowrap">{{ $row->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</td>
                        <td>{{ $row->user?->name ?? 'System' }}</td>
                        <td><x-ui.badge variant="muted" class="font-mono">{{ $row->action }}</x-ui.badge></td>
                        <td class="min-w-56 max-w-[24rem] break-all text-xs">{{ $row->meta ? \Illuminate\Support\Str::limit(json_encode($row->meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 220) : '' }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
    </div>

    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-6">
        @if ($order->risk_score !== null)
            <x-ui.card as="section" aria-labelledby="h-risk" :padding="false">
                <x-ui.card.header border>
                    <x-ui.card.title id="h-risk">Fraud check</x-ui.card.title>
                    <x-ui.card.action><x-risk-badge :order="$order" /></x-ui.card.action>
                </x-ui.card.header>
                <div class="px-6 py-4 text-sm">
                    @if ($order->risk_reasons)
                        <ul class="grid gap-1.5">
                            @foreach ($order->risk_reasons as $reason)
                                <li class="flex gap-2"><x-lucide name="triangle-alert" class="mt-0.5 size-4 shrink-0 text-amber-strong" />{{ $reason }}</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="flex gap-2"><x-lucide name="shield-check" class="size-4 shrink-0 text-emerald-strong" />No warning signs.</p>
                    @endif
                    <p class="mt-3 text-xs">IP country: {{ $order->ip_country ? (config('countries.'.$order->ip_country) ?? $order->ip_country) : 'unknown' }}. The order is not blocked: check the client and press Accept or Mark as fraud.</p>
                </div>
            </x-ui.card>
        @endif
        <x-ui.card as="section" aria-labelledby="h-client" :padding="false">
            <x-ui.card.header border><x-ui.card.title id="h-client">Client</x-ui.card.title></x-ui.card.header>
            <div class="flex items-center gap-3 px-6 pt-5">
                <x-ui.avatar :name="$order->user->name" variant="soft" />
                <div class="min-w-0 text-sm">
                    <a href="{{ route('admin.clients.show', $order->user) }}" class="font-semibold text-cobalt hover:underline">{{ $order->user->name }}</a> <span>· #{{ $order->user->id }}</span>
                    <span class="block break-all">{{ $order->user->email }}</span>
                    @if ($order->user->company)<span class="block">{{ $order->user->company }}</span>@endif
                </div>
            </div>
            <dl class="mt-4 divide-y divide-line-sky border-t border-line-sky text-sm">
                <div class="flex justify-between gap-3 px-6 py-2.5"><dt>IP address</dt><dd class="font-mono text-xs font-semibold text-ink">{{ $order->ip_address ?? '–' }}</dd></div>
                <div class="flex justify-between gap-3 px-6 py-2.5"><dt>Currency</dt><dd class="font-semibold text-ink">{{ $order->currency }}</dd></div>
                <div class="flex justify-between gap-3 px-6 py-2.5"><dt>Promo code</dt><dd class="font-semibold text-ink">{{ $order->promoCode?->code ?? '–' }}</dd></div>
                <div class="flex justify-between gap-3 px-6 py-2.5"><dt>Total</dt><dd><x-money :amount="$firstInvoice?->total ?? $order->total" :currency="$order->currency" class="price font-semibold text-ink" /></dd></div>
            </dl>
        </x-ui.card>

        <x-ui.card as="section" aria-labelledby="h-alerts" :padding="false">
            <x-ui.card.header border><x-ui.card.title id="h-alerts">Team alerts</x-ui.card.title></x-ui.card.header>
            <dl class="divide-y divide-line-sky text-sm">
                <div class="flex justify-between gap-3 px-6 py-2.5"><dt>New order alert</dt><dd class="font-semibold text-ink">{{ $fmt($order->alerted_at) }}</dd></div>
                <div class="flex justify-between gap-3 px-6 py-2.5"><dt>Payment alert</dt><dd class="font-semibold text-ink">{{ $fmt($order->paid_alerted_at) }}</dd></div>
                <div class="flex justify-between gap-3 px-6 py-2.5"><dt>Last reminder</dt><dd class="font-semibold text-ink">{{ $fmt($order->last_reminded_at) }}</dd></div>
                <div class="flex justify-between gap-3 px-6 py-2.5"><dt>Reminders sent</dt><dd class="font-semibold text-ink">{{ (int) $order->reminder_count }}</dd></div>
            </dl>
        </x-ui.card>
    </div>
</div>
@endsection
