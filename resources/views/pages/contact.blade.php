@extends('layouts.app', ['title' => 'Contact Sales & Support', 'description' => 'Talk to '.config('ambition.brand').' sales, support and billing. 24/7 support tickets, WhatsApp and phone, GST invoices for Indian businesses.'])

@php
    $c = config('ambition.contact');
    $departments = $c['departments'];
    $selected = old('department', request('department', 'sales'));
@endphp

@section('content')
<x-page-hero title="Talk to a real person." :intro="$c['hours'].' '.$c['reply_time']" badge="Sales & support" badge-icon="headset">
    <x-slot:aside><x-art.contact-channels /></x-slot:aside>
</x-page-hero>

<section class="bg-cloud py-14 md:py-20">
<div class="mx-auto max-w-7xl px-4">
    @if (session('inquiry_sent'))
        <x-ui.alert variant="success" class="mb-10 p-5" :title="'Thanks, '.session('inquiry_sent').'. Your message is with our team.'">
            @if (session('inquiry_id'))Your reference is #{{ session('inquiry_id') }}. @endif{{ $c['reply_time'] }} We'll reply to the email you gave us.
        </x-ui.alert>
    @endif

    <div class="grid gap-8 lg:grid-cols-[1.5fr_1fr] [&>*]:min-w-0">
        {{-- Enquiry form --}}
        <form method="POST" action="{{ route('contact.store') }}" class="ring-spin relative rounded-xl border border-transparent bg-paper p-6 shadow-[var(--shadow-lift)] sm:p-8 lg:flex lg:flex-col" novalidate>
            @csrf
            <h2 class="text-2xl font-bold tracking-tight">Send us a message</h2>
            <p class="mt-1 text-sm">{{ $c['reply_time'] }}</p>
            @if ($errors->any())
                <x-ui.alert variant="destructive" class="mt-5">Please fix the {{ $errors->count() === 1 ? 'field' : $errors->count().' fields' }} marked below.</x-ui.alert>
            @endif

            <fieldset class="mt-6">
                <legend class="text-sm font-semibold text-ink">What can we help with?</legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach ($departments as $key => $label)
                        <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-line-strong bg-paper px-4 py-3 text-ink shadow-xs transition-colors hover:border-cobalt/50 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint/60 has-[:checked]:ring-1 has-[:checked]:ring-cobalt has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/25">
                            <input type="radio" name="department" value="{{ $key }}" class="ui-radio" @checked($selected === $key)>
                            <x-lucide :name="['sales' => 'messages-square', 'support' => 'life-buoy', 'billing' => 'receipt-indian-rupee', 'partnership' => 'handshake'][$key] ?? 'mail'" class="size-4.5 text-cobalt" />
                            <span class="font-medium">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('department')<p class="mt-2 flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
            </fieldset>

            <div class="mt-6 grid gap-5 sm:grid-cols-2">
                <x-ui.field name="name" id="c-name" label="Your name" autocomplete="name" required />
                <x-ui.field name="email" id="c-email" label="Email" type="email" autocomplete="email" required />
                <x-ui.field name="phone" id="c-phone" label="Phone (optional)" type="tel" autocomplete="tel" />
                <x-ui.field name="company" id="c-company" label="Company (optional)" autocomplete="organization" />
                <x-ui.field name="gstin" id="c-gstin" label="GSTIN (optional)" placeholder="27ABCDE1234F1Z5" maxlength="15" autocapitalize="characters" input-class="uppercase" />
                <x-ui.field name="subject" id="c-subject" label="Subject" required />
            </div>

            <x-ui.field name="message" id="c-message" label="Message" type="textarea" rows="6" required class="mt-5 lg:flex-1 lg:grid-rows-[auto_1fr]"
                        placeholder="Tell us about your website, traffic or the problem you're seeing." />

            {{-- Honeypot: hidden from people and screen readers; bots fill it. --}}
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label for="c-website">Website</label>
                <input id="c-website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-line-sky pt-6">
                <x-ui.button variant="primary" size="lg" icon="send" class="w-full sm:w-auto">Send message</x-ui.button>
                <p class="text-sm">We use your details only to reply. See our <a href="{{ route('legal.privacy') }}" class="font-semibold text-cobalt hover:underline">privacy policy</a>.</p>
            </div>
        </form>

        {{-- Channels + office --}}
        <div class="space-y-6">
            <div class="tile tile-wash p-6 sm:p-7" style="--tile: var(--color-cobalt)"><span aria-hidden="true" class="absolute inset-x-0 top-0 h-1 bg-(--tile)"></span>
                <h2 class="font-display text-lg font-semibold text-ink">Need help right now?</h2>
                <ul class="mt-4 space-y-1">
                    <li>
                        <a href="{{ route('dashboard.tickets.create') }}" class="group -mx-2 flex items-start gap-3 rounded-lg p-2 transition-colors hover:bg-cloud">
                            <x-lucide name="ticket" class="mt-0.5 text-emerald" />
                            <span><span class="block font-semibold text-ink group-hover:underline">Open a 24/7 support ticket</span>{{ auth()->check() ? 'From your client area' : 'Sign in to your client area first' }}, answered in {{ $c['languages'] }}.</span>
                        </a>
                    </li>
                    @if ($c['whatsapp'])
                        <li>
                            <a href="{{ \App\Support\Phone::whatsapp($c['whatsapp'], 'Hello Support Team,') }}" target="_blank" rel="noopener" class="group -mx-2 flex items-start gap-3 rounded-lg p-2 transition-colors hover:bg-cloud">
                                <svg class="mt-0.5 size-5 shrink-0 text-emerald" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.4 14.2c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .1-3.2-.7-2.7-1.1-4.4-3.9-4.6-4.1-.1-.2-1.1-1.4-1.1-2.7s.7-1.9.9-2.2c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 1.9c.1.2.1.3 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.6.2.3.7 1.2 1.6 1.9 1.1 1 2 1.3 2.3 1.4.3.1.4.1.6-.1l.8-1c.2-.3.4-.2.6-.1l1.8.9c.3.1.4.2.5.3.1.2.1.6-.1 1.1Z"/></svg>
                                <span><span class="block font-semibold text-ink group-hover:underline">WhatsApp support</span>{{ \App\Support\Phone::display($c['whatsapp']) }}, {{ $c['chat_hours'] }}</span>
                            </a>
                        </li>
                    @endif
                    @if ($c['sales_whatsapp'])
                        <li>
                            <a href="{{ \App\Support\Phone::whatsapp($c['sales_whatsapp'], 'Hello Sales Team,') }}" target="_blank" rel="noopener" class="group -mx-2 flex items-start gap-3 rounded-lg p-2 transition-colors hover:bg-cloud">
                                <x-lucide name="messages-square" class="mt-0.5 text-rose" />
                                <span><span class="block font-semibold text-ink group-hover:underline">WhatsApp sales</span>{{ \App\Support\Phone::display($c['sales_whatsapp']) }}, {{ config('ambition.sales.hours') }}</span>
                            </a>
                        </li>
                    @endif
                    @if ($c['phone'])
                        <li>
                            <a href="tel:{{ preg_replace('/[^\d+]/', '', $c['phone']) }}" class="group -mx-2 flex items-start gap-3 rounded-lg p-2 transition-colors hover:bg-cloud">
                                <x-lucide name="phone" class="mt-0.5 text-cobalt" />
                                <span><span class="block font-semibold text-ink group-hover:underline">Call {{ $c['phone'] }}</span>9 am to 9 pm IST, Monday to Saturday</span>
                            </a>
                        </li>
                    @endif
                    <li>
                        <a href="{{ route('status') }}" class="group -mx-2 flex items-start gap-3 rounded-lg p-2 transition-colors hover:bg-cloud">
                            <x-lucide name="activity" class="mt-0.5 text-cobalt" />
                            <span><span class="block font-semibold text-ink group-hover:underline">Check service status</span>See if there's a known issue first.</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="group -mx-2 flex items-start gap-3 rounded-lg p-2 transition-colors hover:bg-cloud">
                            <x-lucide name="circle-user" class="mt-0.5 text-cobalt" />
                            <span><span class="block font-semibold text-ink group-hover:underline">Client area</span>Services, invoices and tickets.</span>
                        </a>
                    </li>
                </ul>
            </div>

            <div class="tile tile-wash p-6 sm:p-7" style="--tile: var(--color-violet)"><span aria-hidden="true" class="absolute inset-x-0 top-0 h-1 bg-(--tile)"></span>
                <h2 class="font-display text-lg font-semibold text-ink">Email a team directly</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    @foreach (['Sales' => $c['sales_email'], 'Support' => $c['support_email'], 'Billing' => $c['billing_email'], 'Abuse reports' => $c['abuse_email']] as $team => $email)
                        <div class="flex flex-wrap justify-between gap-x-4"><dt class="text-ink-soft">{{ $team }}</dt><dd><a href="mailto:{{ $email }}" class="font-semibold text-cobalt hover:underline">{{ $email }}</a></dd></div>
                    @endforeach
                </dl>
            </div>

            <div class="tile tile-wash p-6 sm:p-7" style="--tile: var(--color-emerald-strong)"><span aria-hidden="true" class="absolute inset-x-0 top-0 h-1 bg-(--tile)"></span>
                <h2 class="font-display text-lg font-semibold text-ink">Company & GST details</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-ink-soft">Registered name</dt><dd class="font-semibold text-ink">{{ config('ambition.legal_name') }}</dd></div>
                    <div><dt class="text-ink-soft">Office</dt><dd class="font-semibold text-ink">{{ config('ambition.address') }}</dd></div>
                    @if (config('ambition.gstin'))
                        <div><dt class="text-ink-soft">GSTIN</dt><dd class="font-mono font-semibold text-ink">{{ config('ambition.gstin') }}</dd></div>
                    @endif
                    <div><dt class="text-ink-soft">Invoices</dt><dd class="text-ink">GST invoices are issued for every INR payment. Add your GSTIN at checkout to claim input credit.</dd></div>
                </dl>
            </div>
        </div>
    </div>
</div>
</section>
@endsection
