{{-- Owner 2026-12-28, compulsory: after paying a renewal the client must contact the support team. paid = with contact buttons. --}}
@props(['invoice' => null, 'paid' => false])
@php($whatsapp = $paid && $invoice ? \App\Support\Phone::whatsapp(config('ambition.contact.whatsapp'), 'Hello Support Team, I have paid renewal invoice '.$invoice->displayNumber().'. Please renew it.') : null)
<x-ui.alert variant="warning" icon="life-buoy" :title="$paid ? 'Payment received. Now please contact our support team.' : 'After payment, please contact our support team.'" {{ $attributes }}>
    It is mandatory, so that our team completes your renewal.
    @if ($paid)
        <div class="mt-3 flex flex-wrap gap-2">
            @if ($whatsapp)<x-ui.button size="sm" variant="outline" icon="message-circle" :href="$whatsapp" target="_blank" rel="noopener" class="no-underline!">Support WhatsApp</x-ui.button>@endif
            <x-ui.button size="sm" variant="outline" icon="message-square-plus" :href="route('dashboard.tickets.create')" class="no-underline!">Open a ticket</x-ui.button>
        </div>
    @endif
</x-ui.alert>
