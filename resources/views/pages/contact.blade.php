@extends('layouts.app', ['title' => 'Contact Sales & Support', 'description' => 'Talk to AmbitionHost sales, support and billing. 24/7 support tickets, WhatsApp and phone, GST invoices for Indian businesses.'])

@php
    $c = config('ambition.contact');
    $departments = $c['departments'];
    $selected = old('department', request('department', 'sales'));
    $input = 'mt-1.5 w-full rounded-[var(--radius-control)] border border-line bg-paper px-4 py-3 text-ink placeholder:text-ink-soft/60 focus:border-cobalt focus:outline-none aria-invalid:border-danger';
@endphp

@section('content')
<x-page-hero title="Talk to a real person." :intro="$c['hours'].' '.$c['reply_time']" />

<section class="mx-auto max-w-7xl px-4 py-16">
    @if (session('inquiry_sent'))
        <div role="status" class="mb-10 flex gap-4 rounded-[var(--radius-panel)] border border-emerald/40 bg-emerald-tint p-6">
            <x-icon.check class="mt-0.5 size-6 shrink-0 text-emerald" />
            <div>
                <p class="font-display text-lg font-semibold text-ink">Thanks, {{ session('inquiry_sent') }}. Your message is with our team.</p>
                <p class="mt-1 text-emerald-strong">@if (session('inquiry_id'))Your reference is #{{ session('inquiry_id') }}. @endif{{ $c['reply_time'] }} We'll reply to the email you gave us.</p>
            </div>
        </div>
    @endif

    <div class="grid gap-10 lg:grid-cols-[1.5fr_1fr]">
        {{-- Enquiry form --}}
        <form method="POST" action="{{ route('contact.store') }}" class="card p-6 sm:p-8" novalidate>
            @csrf
            <h2 class="text-2xl font-bold">Send us a message</h2>
            @if ($errors->any())
                <p role="alert" class="mt-4 rounded-lg border border-danger/30 bg-red-50 px-4 py-3 text-sm font-medium text-danger">Please fix the {{ $errors->count() === 1 ? 'field' : $errors->count().' fields' }} marked below.</p>
            @endif

            <fieldset class="mt-6">
                <legend class="text-sm font-semibold text-ink">What can we help with?</legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach ($departments as $key => $label)
                        <label class="flex cursor-pointer items-center gap-3 rounded-[var(--radius-control)] border border-line px-4 py-3 text-ink has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-cobalt">
                            <input type="radio" name="department" value="{{ $key }}" class="size-4 accent-cobalt" @checked($selected === $key)>
                            <span class="font-medium">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('department')<p class="mt-1.5 text-sm font-medium text-danger">{{ $message }}</p>@enderror
            </fieldset>

            <div class="mt-6 grid gap-5 sm:grid-cols-2">
                @foreach ([
                    ['name', 'Your name', 'text', 'name', true],
                    ['email', 'Email', 'email', 'email', true],
                    ['phone', 'Phone (optional)', 'tel', 'tel', false],
                    ['company', 'Company (optional)', 'text', 'organization', false],
                ] as [$field, $label, $type, $auto, $required])
                    <div>
                        <label for="c-{{ $field }}" class="block text-sm font-semibold text-ink">{{ $label }}</label>
                        <input id="c-{{ $field }}" name="{{ $field }}" type="{{ $type }}" autocomplete="{{ $auto }}" value="{{ old($field) }}" @if ($required) required @endif
                               @error($field) aria-invalid="true" aria-describedby="c-{{ $field }}-error" @enderror class="{{ $input }}">
                        @error($field)<p id="c-{{ $field }}-error" class="mt-1.5 text-sm font-medium text-danger">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div>
                    <label for="c-gstin" class="block text-sm font-semibold text-ink">GSTIN (optional)</label>
                    <input id="c-gstin" name="gstin" type="text" value="{{ old('gstin') }}" placeholder="27ABCDE1234F1Z5" maxlength="15" autocapitalize="characters"
                           @error('gstin') aria-invalid="true" aria-describedby="c-gstin-error" @enderror class="{{ $input }} uppercase">
                    @error('gstin')<p id="c-gstin-error" class="mt-1.5 text-sm font-medium text-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="c-subject" class="block text-sm font-semibold text-ink">Subject</label>
                    <input id="c-subject" name="subject" type="text" value="{{ old('subject') }}" required
                           @error('subject') aria-invalid="true" aria-describedby="c-subject-error" @enderror class="{{ $input }}">
                    @error('subject')<p id="c-subject-error" class="mt-1.5 text-sm font-medium text-danger">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="mt-5">
                <label for="c-message" class="block text-sm font-semibold text-ink">Message</label>
                <textarea id="c-message" name="message" rows="6" required placeholder="Tell us about your website, traffic or the problem you're seeing."
                          @error('message') aria-invalid="true" aria-describedby="c-message-error" @enderror class="{{ $input }}">{{ old('message') }}</textarea>
                @error('message')<p id="c-message-error" class="mt-1.5 text-sm font-medium text-danger">{{ $message }}</p>@enderror
            </div>

            {{-- Honeypot: hidden from people and screen readers; bots fill it. --}}
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label for="c-website">Website</label>
                <input id="c-website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>

            <button type="submit" class="btn-primary mt-6 w-full sm:w-auto">Send message</button>
            <p class="mt-3 text-sm">We use your details only to reply. See our <a href="{{ route('legal.privacy') }}" class="font-semibold text-cobalt hover:underline">privacy policy</a>.</p>
        </form>

        {{-- Channels + office --}}
        <div class="space-y-6">
            <div class="on-dark rounded-[var(--radius-panel)] bg-midnight p-7">
                <h2 class="text-xl font-bold">Need help right now?</h2>
                <ul class="mt-5 space-y-4">
                    <li>
                        <a href="mailto:{{ $c['support_email'] }}?subject=Support%20ticket" class="group flex items-start gap-3">
                            <span class="status-dot mt-1.5" aria-hidden="true"></span>
                            <span><span class="block font-semibold text-paper group-hover:underline">Open a 24/7 support ticket</span>Email {{ $c['support_email'] }}. Every email becomes a tracked ticket.</span>
                        </a>
                    </li>
                    @if ($c['whatsapp'])
                        <li>
                            <a href="https://wa.me/{{ preg_replace('/\D+/', '', $c['whatsapp']) }}" rel="noopener" class="group flex items-start gap-3">
                                <svg class="mt-0.5 size-5 shrink-0 text-emerald-bright" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.4 14.2c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .1-3.2-.7-2.7-1.1-4.4-3.9-4.6-4.1-.1-.2-1.1-1.4-1.1-2.7s.7-1.9.9-2.2c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 1.9c.1.2.1.3 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.6.2.3.7 1.2 1.6 1.9 1.1 1 2 1.3 2.3 1.4.3.1.4.1.6-.1l.8-1c.2-.3.4-.2.6-.1l1.8.9c.3.1.4.2.5.3.1.2.1.6-.1 1.1Z"/></svg>
                                <span><span class="block font-semibold text-paper group-hover:underline">Chat on WhatsApp</span>{{ $c['whatsapp'] }}</span>
                            </a>
                        </li>
                    @endif
                    @if ($c['phone'])
                        <li>
                            <a href="tel:{{ preg_replace('/[^\d+]/', '', $c['phone']) }}" class="group flex items-start gap-3">
                                <svg class="mt-0.5 size-5 shrink-0 text-cobalt-bright" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/></svg>
                                <span><span class="block font-semibold text-paper group-hover:underline">Call {{ $c['phone'] }}</span>9 am to 9 pm IST, Monday to Saturday</span>
                            </a>
                        </li>
                    @endif
                    <li>
                        <a href="{{ route('status') }}" class="group flex items-start gap-3">
                            <svg class="mt-0.5 size-5 shrink-0 text-cobalt-bright" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg>
                            <span><span class="block font-semibold text-paper group-hover:underline">Check service status</span>See if there's a known issue first.</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="group flex items-start gap-3">
                            <svg class="mt-0.5 size-5 shrink-0 text-cobalt-bright" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                            <span><span class="block font-semibold text-paper group-hover:underline">Client area</span>Services, invoices and tickets.</span>
                        </a>
                    </li>
                </ul>
            </div>

            <div class="card p-7">
                <h2 class="text-xl font-bold">Email a team directly</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    @foreach (['Sales' => $c['sales_email'], 'Support' => $c['support_email'], 'Billing' => $c['billing_email'], 'Abuse reports' => $c['abuse_email']] as $team => $email)
                        <div class="flex flex-wrap justify-between gap-x-4"><dt class="text-ink-soft">{{ $team }}</dt><dd><a href="mailto:{{ $email }}" class="font-semibold text-cobalt hover:underline">{{ $email }}</a></dd></div>
                    @endforeach
                </dl>
            </div>

            <div class="card p-7">
                <h2 class="text-xl font-bold">Company & GST details</h2>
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
</section>
@endsection
