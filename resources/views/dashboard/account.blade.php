@extends('layouts.client', ['title' => 'Account'])

@section('client')
<h1 class="text-3xl font-bold">Account</h1>
<p class="mt-1">Your login, contact and billing details.</p>

<section id="support-pin" class="card mt-8 scroll-mt-24 p-6 sm:p-8" aria-labelledby="h-pin">
    <h2 id="h-pin" class="flex items-center gap-2 text-xl font-bold"><x-lucide name="key-round" class="size-5 text-cobalt" />Client ID and support PIN</h2>
    <p class="mt-1 max-w-2xl text-sm">Tell this PIN to our team on call or WhatsApp so we can verify you. We never ask for your password.</p>
    <dl class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div class="rounded-[var(--radius-control)] border border-line-sky bg-cloud px-4 py-3">
            <dt class="text-sm">Client ID</dt>
            <dd class="price mt-0.5 font-display text-2xl font-bold text-ink">{{ $user->clientLabel() ?? 'Not assigned' }}</dd>
        </div>
        <div class="rounded-[var(--radius-control)] border border-line-sky bg-cloud px-4 py-3">
            <dt class="text-sm">Support PIN</dt>
            <dd class="price mt-0.5 font-display text-2xl font-bold tracking-widest text-ink" data-support-pin>{{ $user->support_pin ?? 'None yet' }}</dd>
        </div>
    </dl>
    <form method="POST" action="{{ route('dashboard.account.pin') }}" class="mt-5" data-confirm="Create a new support PIN? The old one stops working.">
        @csrf
        <button class="btn-outline"><x-lucide name="refresh-cw" class="size-4" />{{ $user->support_pin ? 'Regenerate PIN' : 'Create PIN' }}</button>
    </form>
</section>

<form method="POST" action="{{ route('dashboard.account.update') }}" class="card mt-8 p-6 sm:p-8" novalidate>
    @csrf @method('PUT')
    <h2 class="text-xl font-bold">Profile and billing address</h2>
    <p class="mt-1 text-sm">New invoices use these details. Invoices already issued keep the address they were issued to.</p>
    <div class="mt-6 space-y-5">
        <x-form.field name="email" label="Email" type="email" :value="$user->email" autocomplete="email" required />
        <x-form.billing-fields :user="$user" />
    </div>
    <button class="btn-primary mt-8">Save details</button>
</form>

<form method="POST" action="{{ route('dashboard.account.password') }}" class="card mt-6 p-6 sm:p-8" novalidate>
    @csrf @method('PUT')
    <h2 class="text-xl font-bold">Change password</h2>
    <div class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-3">
        <x-form.field name="current_password" label="Current password" type="password" autocomplete="current-password" bag="password" required />
        <x-form.field name="password" label="New password" type="password" autocomplete="new-password" bag="password" id="f-new-password" hint="10+ characters, letters and numbers." required />
        <x-form.field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" bag="password" required />
    </div>
    <button class="btn-outline mt-8">Change password</button>
</form>
@endsection
