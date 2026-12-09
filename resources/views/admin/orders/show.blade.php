@extends('layouts.admin', ['title' => 'Order '.$order->number])

@php
    $staff = auth()->user();
    $manage = $staff->hasPermission('orders.manage');
    $status = $order->orderStatus();
    $payment = $order->paymentStatus();
    $renewals = $firstInvoice?->items->where('kind', 'renew_domain') ?? collect();
    $fmt = fn ($at) => $at ? \Illuminate\Support\Carbon::parse($at)->format('j M Y, H:i') : '–';
@endphp

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.orders') }}" class="font-semibold text-cobalt hover:underline">Orders</a> <span aria-hidden="true">/</span> {{ $order->number }}</nav>
<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="break-all text-3xl font-bold">Order {{ $order->number }}</h1>
    <x-status :status="$status" />
    <x-status :status="$payment" />
</div>
<p class="mt-1 text-sm">Placed {{ $order->created_at->format('j M Y, H:i') }}{{ $order->placedBy ? ' by staff: '.$order->placedBy->name : '' }}{{ $order->accepted_at ? ' · accepted '.$order->accepted_at->format('j M Y, H:i').($order->acceptedBy ? ' by '.$order->acceptedBy->name : '') : '' }}</p>

@if ($manage)
    <section class="card mt-6 p-5" aria-labelledby="h-actions">
        <h2 id="h-actions" class="sr-only">Order actions</h2>
        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('admin.orders.status', $order) }}" class="flex flex-wrap gap-2">
                @csrf
                @if ($status === 'pending')
                    <button name="action" value="accept" class="btn-primary px-4 py-2 text-sm"><x-lucide name="check" class="size-4" />Accept order</button>
                @endif
                @if (in_array($status, ['pending', 'active'], true))
                    <button name="action" value="cancel" class="btn-outline px-3 py-2 text-sm" data-confirm-click="Cancel order {{ $order->number }}? Unpaid invoices and items not set up yet are cancelled.">Cancel order</button>
                    <button name="action" value="fraud" class="btn-outline px-3 py-2 text-sm text-danger" data-confirm-click="Mark order {{ $order->number }} as fraud? It is cancelled like a normal cancellation.">Mark as fraud</button>
                @endif
                @if ($status !== 'pending')
                    <button name="action" value="pending" class="btn-soft px-3 py-2 text-sm"><x-lucide name="rotate-ccw" class="size-4" />Set back to pending</button>
                @endif
            </form>
            @if (in_array($status, ['cancelled', 'fraud'], true))
                <form method="POST" action="{{ route('admin.orders.destroy', $order) }}" data-confirm="Delete order {{ $order->number }} for good? Its cancelled items and never-paid invoices are deleted too. Paid invoices are kept.">
                    @csrf @method('DELETE')
                    <button class="btn-outline px-3 py-2 text-sm text-danger"><x-lucide name="trash-2" class="size-4" />Delete order</button>
                </form>
            @endif
        </div>
        @if ($status === 'pending')
            <p class="mt-3 text-sm">Accept runs the automation for paid items: hosting accounts and VPS are created, domains go to the domain team (or are bought at once when the TLD has auto-purchase on).</p>
        @endif
    </section>
@endif

<div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="min-w-0 space-y-6">
        <section class="card overflow-x-auto p-6" aria-labelledby="h-items">
            <h2 id="h-items" class="text-xl font-bold">Items</h2>
            <table class="data-table mt-4 w-full min-w-[44rem]">
                <thead><tr><th scope="col">Item</th><th scope="col">Billing cycle</th><th scope="col">First payment</th><th scope="col">Recurring</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @foreach ($order->services as $service)
                        <tr>
                            <td class="min-w-0"><a href="{{ route('admin.services.show', $service) }}" class="font-semibold text-cobalt hover:underline">{{ $service->name() }}</a>@if ($service->domain)<span class="block break-all text-sm">{{ $service->domain }}</span>@endif
                                @if ($service->provisioning_error)<span class="mt-1 block text-sm font-medium text-danger">{{ \Illuminate\Support\Str::limit($service->provisioning_error, 140) }}</span>@endif</td>
                            <td>{{ $service->cycleLabel() }}</td>
                            <td>@if ($service->first_payment_amount !== null)<x-money :amount="$service->first_payment_amount" :currency="$service->currency" />@else – @endif</td>
                            <td><x-money :amount="$service->recurring_amount" :currency="$service->currency" /></td>
                            <td><x-status :status="$service->status" /></td>
                        </tr>
                    @endforeach
                    @foreach ($order->domains as $domain)
                        @php $meta = $lines->get('d'.$domain->id)?->meta ?? []; $years = (int) ($meta['years'] ?? 1); @endphp
                        <tr>
                            <td class="min-w-0"><span class="block break-all font-semibold text-ink">{{ $domain->name }}</span><span class="block text-sm">{{ ($meta['action'] ?? 'register') === 'transfer' ? 'Transfer' : 'Registration' }}{{ $domain->pending_action ? ' · waiting for the domain team' : '' }}</span></td>
                            <td>{{ $years }} {{ \Illuminate\Support\Str::plural('year', $years) }}</td>
                            <td>@if ($domain->first_payment_amount !== null)<x-money :amount="$domain->first_payment_amount" :currency="$domain->currency" />@else – @endif</td>
                            <td><x-money :amount="$domain->recurring_amount" :currency="$domain->currency" /> / yr</td>
                            <td><x-status :status="$domain->status" /></td>
                        </tr>
                    @endforeach
                    @foreach ($renewals as $item)
                        <tr>
                            <td class="min-w-0"><span class="block break-all font-semibold text-ink">{{ $item->description }}</span></td>
                            <td>{{ (int) ($item->meta['years'] ?? 1) }} {{ \Illuminate\Support\Str::plural('year', (int) ($item->meta['years'] ?? 1)) }}</td>
                            <td><x-money :amount="$item->amount" :currency="$firstInvoice->currency" /></td>
                            <td>–</td>
                            <td><x-status :status="$firstInvoice->status" /></td>
                        </tr>
                    @endforeach
                    @if ($order->services->isEmpty() && $order->domains->isEmpty() && $renewals->isEmpty())
                        <tr><td colspan="5">No items left on this order.</td></tr>
                    @endif
                </tbody>
            </table>
        </section>

        <section class="card overflow-x-auto p-6" aria-labelledby="h-invoices">
            <h2 id="h-invoices" class="text-xl font-bold">Invoices and payments</h2>
            @forelse ($order->invoices as $invoice)
                <div class="mt-4 rounded-[var(--radius-control)] border border-line-sky p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <a href="{{ route('admin.invoices.show', $invoice) }}" class="font-semibold text-cobalt hover:underline">{{ $invoice->displayNumber() }}</a>
                        <span class="flex flex-wrap items-center gap-3"><x-money :amount="$invoice->total" :currency="$invoice->currency" class="font-semibold text-ink" /><x-status :status="$invoice->status" /></span>
                    </div>
                    <p class="mt-1 text-sm">Subtotal <x-money :amount="$invoice->subtotal" :currency="$invoice->currency" />@if ($invoice->taxTotal() > 0) · tax <x-money :amount="$invoice->taxTotal()" :currency="$invoice->currency" />@endif · due {{ $invoice->due_at->format('j M Y') }}</p>
                    @if ($invoice->payments->isNotEmpty())
                        <ul class="mt-3 space-y-1 text-sm">
                            @foreach ($invoice->payments as $p)
                                <li class="flex flex-wrap items-center gap-2"><x-status :status="$p->status" /> {{ ucfirst($p->gateway) }}{{ ($p->payload['method'] ?? null) ? ' ('.$p->payload['method'].')' : '' }} · <x-money :amount="$p->amount" :currency="$p->currency" /> · {{ $p->created_at->format('j M Y, H:i') }}@if ($p->gateway_payment_id)<span class="break-all">· {{ $p->gateway_payment_id }}</span>@endif</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @empty
                <p class="mt-3 text-sm">No invoices on this order.</p>
            @endforelse
        </section>

        <section class="card overflow-x-auto p-6" aria-labelledby="h-audit">
            <h2 id="h-audit" class="text-xl font-bold">Audit trail</h2>
            <table class="data-table mt-4 w-full min-w-[36rem]">
                <thead><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">Action</th><th scope="col">Details</th></tr></thead>
                <tbody>
                    @forelse ($audit as $row)
                        <tr>
                            <td class="whitespace-nowrap">{{ $row->created_at->format('j M Y, H:i') }}</td>
                            <td>{{ $row->user?->name ?? 'System' }}</td>
                            <td class="font-semibold text-ink">{{ $row->action }}</td>
                            <td class="max-w-[24rem] break-all text-sm">{{ $row->meta ? \Illuminate\Support\Str::limit(json_encode($row->meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 220) : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">Nothing recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>

    <div class="min-w-0 space-y-6">
        <section class="card p-6 text-sm" aria-labelledby="h-client">
            <h2 id="h-client" class="text-xl font-bold">Client</h2>
            <dl class="mt-3 space-y-2">
                <div><dt class="sr-only">Name</dt><dd><a href="{{ route('admin.clients.show', $order->user) }}" class="font-semibold text-cobalt hover:underline">{{ $order->user->name }}</a> · #{{ $order->user->id }}</dd></div>
                <div><dt class="sr-only">Email</dt><dd class="break-all">{{ $order->user->email }}</dd></div>
                @if ($order->user->company)<div><dt class="sr-only">Company</dt><dd>{{ $order->user->company }}</dd></div>@endif
                <div class="flex justify-between gap-3"><dt>IP address</dt><dd class="font-semibold text-ink">{{ $order->ip_address ?? '–' }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Currency</dt><dd class="font-semibold text-ink">{{ $order->currency }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Promo code</dt><dd class="font-semibold text-ink">{{ $order->promoCode?->code ?? '–' }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Total</dt><dd><x-money :amount="$firstInvoice?->total ?? $order->total" :currency="$order->currency" class="font-semibold text-ink" /></dd></div>
            </dl>
        </section>

        <section class="card p-6 text-sm" aria-labelledby="h-alerts">
            <h2 id="h-alerts" class="text-xl font-bold">Team alerts</h2>
            <dl class="mt-3 space-y-2">
                <div class="flex justify-between gap-3"><dt>New order alert</dt><dd class="font-semibold text-ink">{{ $fmt($order->alerted_at) }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Payment alert</dt><dd class="font-semibold text-ink">{{ $fmt($order->paid_alerted_at) }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Last reminder</dt><dd class="font-semibold text-ink">{{ $fmt($order->last_reminded_at) }}</dd></div>
                <div class="flex justify-between gap-3"><dt>Reminders sent</dt><dd class="font-semibold text-ink">{{ (int) $order->reminder_count }}</dd></div>
            </dl>
        </section>
    </div>
</div>
@endsection
