{{-- Windows RDP (/windows-rdp, owner 2027-01-01). Copy: config('ambition.products.rdp'), prices: PricingService (group rdp). --}}
@php
    $copy = config("ambition.products.rdp");
@endphp
@extends("layouts.app", ["title" => $copy["seo_title"], "description" => $copy["seo_description"]])

@section("content")
<x-page-hero :title="$copy['headline']" :intro="$copy['intro']" :badge="$copy['badge']" badge-icon="monitor">
    <x-product.hero-cta group="rdp" label="See plans">
        <x-ui.button href="#connect" variant="outline" size="lg">How to connect</x-ui.button>
    </x-product.hero-cta>
    <p class="mt-4 text-[0.9375rem]">Need Linux? <a href="#linux" class="font-semibold text-cobalt hover:underline">Tell us your requirement</a>, we can give you that too.</p>
    <x-slot:aside><x-art.remote-desktop class="w-full" /></x-slot:aside>
</x-page-hero>

<x-product.use-cases :items="$copy['get']" :title="$copy['get_title']" surface="bg-paper" />

<x-product.plans group="rdp" title="Windows RDP plans" :intro="$copy['plans_intro']" />

<x-product.team-order name="Windows RDP" />

<x-product.steps :steps="$copy['steps']" :title="$copy['steps_title']" :intro="$copy['steps_intro']" />

<section id="connect" class="scroll-mt-20 border-y border-line-sky bg-cloud py-16 md:py-20" aria-labelledby="connect-title">
    <div class="mx-auto max-w-7xl px-4">
        <x-section-heading id="connect-title" title="How to connect" intro="The app is free. You only need the login details we give you." />
        <div class="mt-10 grid gap-5 md:grid-cols-2">
            @foreach ($copy['connect'] as [$icon, $title, $steps])
                <div class="tile tile-wash p-6" style="--tile: {{ $loop->first ? 'var(--color-cobalt)' : 'var(--color-violet)' }}">
                    <h3 class="flex items-center gap-3 font-display text-xl font-semibold text-ink"><span class="tile-chip" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>{{ $title }}</h3>
                    <ol class="mt-5 space-y-3.5">
                        @foreach ($steps as $step)
                            <li class="flex gap-3"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-paper text-sm font-bold text-(--tile) ring-1 ring-line-sky" aria-hidden="true">{{ $loop->iteration }}</span>{{ $step }}</li>
                        @endforeach
                    </ol>
                </div>
            @endforeach
        </div>
        <p class="mt-6 text-center">Stuck? <a href="{{ route('dashboard.tickets.create') }}" class="font-semibold text-cobalt hover:underline">Open a support ticket</a> at any hour, in Hindi or English.</p>
    </div>
</section>

<x-product.fits :fits="$copy['fits']" :limits="$copy['limits']" />

@php $linux = $copy['linux']; $c = config('ambition.contact'); @endphp
<section id="linux" class="scroll-mt-20 border-y border-line-sky bg-linear-to-br from-indigo-tint via-paper to-cyan-tint py-16 md:py-20" aria-labelledby="linux-title">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 lg:grid-cols-[1fr_1.15fr] lg:items-start [&>*]:min-w-0">
        <div>
            <x-section-heading id="linux-title" :title="$linux['title']" :intro="$linux['intro']" />
            <ul class="mt-8 space-y-5">
                @foreach ($linux['points'] as [$icon, $title, $text])
                    <li class="flex gap-4" style="--tile: {{ ['var(--color-cobalt)', 'var(--color-violet)', 'var(--color-emerald-strong)'][$loop->index] }}">
                        <span class="tile-chip shrink-0" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                        <span><span class="block font-display font-semibold text-ink">{{ $title }}</span>{{ $text }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-8 flex flex-wrap gap-3">
                @if ($c['sales_whatsapp'])<x-ui.button :href="\App\Support\Phone::whatsapp($c['sales_whatsapp'], 'Hello Sales Team, I need a Linux RDP.')" variant="outline" icon="messages-square" target="_blank" rel="noopener">Sales WhatsApp</x-ui.button>@endif
                @if ($c['whatsapp'])<x-ui.button :href="\App\Support\Phone::whatsapp($c['whatsapp'], 'Hello Support Team, I need a Linux RDP.')" variant="outline" icon="message-circle" target="_blank" rel="noopener">Support WhatsApp</x-ui.button>@endif
            </div>
        </div>
        @if (session('inquiry_sent'))
            <div role="status" class="card p-8 text-center">
                <span class="mx-auto grid size-14 place-items-center rounded-full bg-emerald-tint text-emerald-strong"><x-lucide name="check" class="size-7" /></span>
                <h3 class="mt-4 font-display text-2xl font-semibold text-ink">Thanks, {{ session('inquiry_sent') }}.</h3>
                <p class="mt-2">We have your requirement{{ session('inquiry_id') ? ' (#'.session('inquiry_id').')' : '' }}. Our team replies by email or phone.</p>
            </div>
        @else
            <form method="POST" action="{{ route('rdp.linux') }}" class="card relative p-6 sm:p-8" novalidate>
                @csrf
                <h3 class="font-display text-xl font-semibold text-ink">Send your Linux requirement</h3>
                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <x-ui.field name="name" id="l-name" label="Name" autocomplete="name" maxlength="120" required class="sm:col-span-2" />
                    <x-ui.field name="email" id="l-email" label="Email" type="email" autocomplete="email" required />
                    <x-ui.field name="phone" id="l-phone" label="Phone number" type="tel" autocomplete="tel" required />
                    <x-ui.field name="message" id="l-message" label="Your requirement" type="textarea" rows="5" required class="sm:col-span-2" placeholder="Example: Ubuntu desktop, 8 Core, 16 GB RAM, for running my software." />
                </div>
                {{-- Honeypot: hidden from people and screen readers; bots fill it. --}}
                <div class="absolute -left-[9999px]" aria-hidden="true"><label for="l-website">Website</label><input id="l-website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
                <x-captcha class="mt-6" />
                <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-3">
                    <x-ui.button variant="primary" size="lg" icon="send" class="w-full sm:w-auto">Send requirement</x-ui.button>
                    <p class="text-sm">We use your details only to reply. See our <a href="{{ route('legal.privacy') }}" class="font-semibold text-cobalt hover:underline">privacy policy</a>.</p>
                </div>
            </form>
        @endif
    </div>
</section>

<x-product.use-cases :items="$copy['use_cases']" title="Who it is for" />

<x-product.cross-sell :items="['residential', 'vps', 'agent']" title="Need something else?" intro="Linux, an ISP residential IP, or a server for AI agents." />

<x-product.faq-section :items="$copy['faq']" title="Windows RDP questions" />

<x-cta-band copy="rdp" primary-href="#plans" :secondary-href="route('sales')" />
<x-product.schema group="rdp" :description="$copy['seo_description']" />
@endsection
