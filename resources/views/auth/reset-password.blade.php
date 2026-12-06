@extends('layouts.app', ['title' => 'Choose a new password', 'noindex' => true])

@section('content')
<section class="hero-light relative overflow-hidden px-4 py-16 sm:py-20">
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="card relative mx-auto max-w-md p-6 sm:p-8">
        <h1 class="text-3xl font-bold">Choose a new password</h1>

        <form method="POST" action="{{ route('password.update') }}" class="mt-8 space-y-5" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-form.field name="email" label="Email" type="email" :value="$email" autocomplete="email" required />
            <x-form.field name="password" label="New password" type="password" autocomplete="new-password" hint="At least 10 characters with letters and numbers." required />
            <x-form.field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
            <button type="submit" class="btn-primary w-full">Save new password</button>
        </form>
    </div>
</section>
@endsection
