{{-- Windows RDP and Residential VPS: ordered and paid through our team on WhatsApp (owner 2027-01-01). name: product in the message. --}}
@props(['name'])
@php $c = config('ambition.contact'); @endphp
<section class="bg-paper pt-12 md:pt-16" aria-labelledby="team-order-title">
    <div class="mx-auto max-w-7xl px-4">
        <div class="tile tile-wash flex flex-col gap-6 p-6 sm:p-8 lg:flex-row lg:items-center lg:justify-between" style="--tile: var(--color-emerald-strong)">
            <div class="flex gap-4">
                <span class="tile-chip shrink-0" aria-hidden="true"><x-lucide name="headset" class="size-5" /></span>
                <div>
                    <h2 id="team-order-title" class="font-display text-xl font-semibold text-ink">Order and pay through our team</h2>
                    <p class="mt-1.5 max-w-2xl">Message us on WhatsApp, pay there and send the payment screenshot. We add the server and its login details to your client account. No account yet? We create one for you.</p>
                </div>
            </div>
            <div class="flex shrink-0 flex-wrap gap-3">
                @if ($c['sales_whatsapp'])<x-ui.button :href="\App\Support\Phone::whatsapp($c['sales_whatsapp'], 'Hello Sales Team, I want to order '.$name.'.')" variant="primary" icon="message-circle" target="_blank" rel="noopener">Sales WhatsApp</x-ui.button>@endif
                @if ($c['whatsapp'])<x-ui.button :href="\App\Support\Phone::whatsapp($c['whatsapp'], 'Hello Support Team, I want to order '.$name.'.')" variant="outline" icon="message-circle" target="_blank" rel="noopener">Support WhatsApp</x-ui.button>@endif
            </div>
        </div>
    </div>
</section>
