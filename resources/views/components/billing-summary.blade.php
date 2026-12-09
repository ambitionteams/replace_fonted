{{-- WHMCS-style billing summary of a service or domain (App\Support\BillingSummary): admin service / domain screens and the client area. --}}
@props(['record', 'heading' => 'Billing summary', 'level' => 'h2', 'tax' => false])
@php
    $s = \App\Support\BillingSummary::for($record);
    $hid = 'h-billing-summary-'.($record instanceof \App\Models\Service ? 's' : 'd').$record->id;
@endphp
<section {{ $attributes->class('card min-w-0 p-6') }} aria-labelledby="{{ $hid }}">
    <{{ $level }} id="{{ $hid }}" class="text-xl font-bold">{{ $heading }}</{{ $level }}>
    <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
        <div class="min-w-0"><dt class="text-sm">Registration date</dt><dd class="mt-0.5 font-semibold text-ink">{{ $s['registered']?->format('j M Y') ?? '–' }}</dd></div>
        <div class="min-w-0"><dt class="text-sm">First payment amount</dt><dd class="mt-0.5 font-semibold text-ink">@if ($s['first_payment'] !== null)<x-money :amount="$s['first_payment']" :currency="$s['currency']" />@else – @endif @if ($tax)<span class="font-normal text-ink-soft">+ tax</span>@endif</dd></div>
        <div class="min-w-0"><dt class="text-sm">Recurring amount</dt><dd class="mt-0.5 font-semibold text-ink"><x-money :amount="$s['recurring']" :currency="$s['currency']" /> @if ($tax)<span class="font-normal text-ink-soft">+ tax</span>@endif</dd></div>
        <div class="min-w-0"><dt class="text-sm">Billing cycle</dt><dd class="mt-0.5 font-semibold text-ink">{{ $s['cycle'] }}</dd></div>
        <div class="min-w-0"><dt class="text-sm">{{ $s['next_due_label'] }}</dt><dd class="mt-0.5 font-semibold text-ink">{{ $s['next_due']?->format('j M Y') ?? '–' }}</dd></div>
        <div class="min-w-0"><dt class="text-sm">Payment method</dt><dd class="mt-0.5 font-semibold text-ink">{{ $s['method'] }}</dd></div>
        <div class="min-w-0"><dt class="text-sm">Status</dt><dd class="mt-0.5"><x-status :status="$s['status']" /></dd></div>
    </dl>
    {{ $slot }}
</section>
