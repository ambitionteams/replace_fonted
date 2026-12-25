@extends('layouts.admin', ['title' => 'Add new client'])

@php $canOrder = auth()->user()->hasPermission('orders.manage') && Route::has('admin.orders.create'); @endphp

@section('admin')
<x-ui.page-header icon="user-plus" tone="cobalt" title="Add new client" description="Open an account for a client who does not have one yet. The address is needed for the GST invoice.">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="arrow-left" :href="route('admin.clients')">Back to clients</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('admin.clients.store') }}" class="grid max-w-4xl gap-6" novalidate>
    @csrf
    <x-ui.card :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title>Login</x-ui.card.title>
            <x-ui.card.description>The client signs in with this email. Search Clients first, so the same person does not get two accounts.</x-ui.card.description>
        </x-ui.card.header>
        <div class="grid gap-5 p-6">
            <fieldset class="grid gap-2">
                <legend class="field-label">Account type</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.radio name="account_type" value="personal" label="Personal" description="A person or a small website." variant="card" :checked="old('account_type', 'personal') === 'personal'" />
                    <x-ui.radio name="account_type" value="business" label="Business" description="Company name on the invoice, GSTIN optional." variant="card" :checked="old('account_type') === 'business'" />
                </div>
                @error('account_type')<p class="field-error">{{ $message }}</p>@enderror
            </fieldset>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-form.field name="email" id="c-email" label="Login email" type="email" autocomplete="off" required />
                <x-form.field name="password" id="c-password" label="Password (optional)" type="password" autocomplete="new-password"
                              :hint="'Leave empty: the client sets their own with Forgot password on the login page.'" aria-describedby="c-password-rules" />
                <x-password-checklist for="c-password" class="sm:col-span-2" />
            </div>
        </div>
    </x-ui.card>

    <x-ui.card :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title>Name and billing address</x-ui.card.title>
            <x-ui.card.description>Indian addresses choose a state: it decides CGST + SGST or IGST on the invoice.</x-ui.card.description>
        </x-ui.card.header>
        <div class="p-6"><x-form.billing-fields /></div>
        <x-ui.card.footer class="flex flex-wrap items-center gap-3">
            <input type="hidden" name="welcome" value="0">
            <x-ui.checkbox name="welcome" value="1" id="c-welcome" label="Send the welcome email" description="Uses the Welcome email template. It has no links." :checked="old('welcome') === '1'" class="basis-full" />
            <x-ui.button variant="primary" icon="user-plus">Create client</x-ui.button>
            @if ($canOrder)
                <x-ui.button variant="secondary" icon="shopping-cart" name="then" value="order">Create and add an order</x-ui.button>
            @endif
        </x-ui.card.footer>
    </x-ui.card>
</form>
@endsection
