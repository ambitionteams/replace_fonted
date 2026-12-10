{{-- WHMCS-style billing summary of a service or domain (App\Support\BillingSummary): admin service / domain screens and the client area. The slot is appended under the figures. --}}
@props(['record', 'heading' => 'Billing summary', 'level' => 'h2', 'tax' => false])
@php
    $s = \App\Support\BillingSummary::for($record);
    $hid = 'h-billing-summary-'.($record instanceof \App\Models\Service ? 's' : 'd').$record->id;
    $tile = 'min-w-0 rounded-lg border border-line-sky bg-ice/60 px-4 py-3';
@endphp
<section data-slot="card" {{ $attributes->class('flex min-w-0 flex-col rounded-xl border border-line-sky bg-paper p-6 text-ink-soft shadow-[var(--shadow-card)]') }} aria-labelledby="{{ $hid }}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <{{ $level }} id="{{ $hid }}" class="font-display text-lg font-semibold leading-tight text-ink">{{ $heading }}</{{ $level }}>
        <x-status :status="$s['status']" />
    </div>
    <dl class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <div class="{{ $tile }}"><dt class="text-sm">Registration date</dt><dd class="mt-0.5 font-semibold text-ink">{{ $s['registered']?->format('j M Y') ?? '–' }}</dd></div>
        <div class="{{ $tile }}"><dt class="text-sm">First payment amount</dt><dd class="mt-0.5 font-semibold text-ink">@if ($s['first_payment'] !== null)<x-money :amount="$s['first_payment']" :currency="$s['currency']" />@if ($tax) <span class="font-normal text-ink-soft">+ tax</span>@endif @else – @endif</dd></div>
        <div class="{{ $tile }}"><dt class="text-sm">Recurring amount</dt><dd class="mt-0.5 font-semibold text-ink"><x-money :amount="$s['recurring']" :currency="$s['currency']" /> @if ($tax)<span class="font-normal text-ink-soft">+ tax</span>@endif</dd></div>
        <div class="{{ $tile }}"><dt class="text-sm">Billing cycle</dt><dd class="mt-0.5 font-semibold text-ink">{{ $s['cycle'] }}</dd></div>
        <div class="{{ $tile }}"><dt class="text-sm">{{ $s['next_due_label'] }}</dt><dd class="mt-0.5 font-semibold text-ink">{{ $s['next_due']?->format('j M Y') ?? '–' }}</dd></div>
        <div class="{{ $tile }}"><dt class="text-sm">Payment method</dt><dd class="mt-0.5 font-semibold text-ink">{{ $s['method'] }}</dd></div>
    </dl>
    {{ $slot }}
</section>
