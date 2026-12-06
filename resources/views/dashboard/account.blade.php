@extends('layouts.dashboard', ['title' => 'Account'])

@section('dashboard')
<h1 class="text-3xl font-bold">Account</h1>
<p class="mt-1">Your login, contact and billing details.</p>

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
