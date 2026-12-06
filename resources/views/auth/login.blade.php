@extends('layouts.app', ['title' => 'Client login', 'description' => 'Log in to manage your hosting, domains, GST invoices and support tickets.', 'noindex' => true])

@section('content')
<section class="hero-light relative overflow-hidden px-4 py-16 sm:py-20">
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="card relative mx-auto max-w-md p-6 sm:p-8">
        <h1 class="text-3xl font-bold">Log in to your client area</h1>
        <p class="mt-2">Manage your services, domains, invoices and support tickets.</p>

        <x-flash class="mt-6" />

        <form method="POST" action="{{ route('login.store') }}" class="mt-8 space-y-5" novalidate>
            @csrf
            <x-form.field name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <div>
                <div class="flex items-baseline justify-between gap-3">
                    <label for="f-password" class="field-label">Password</label>
                    <a href="{{ route('password.request') }}" class="text-sm font-semibold text-cobalt hover:underline">Forgot password?</a>
                </div>
                <input id="f-password" name="password" type="password" autocomplete="current-password" required class="field">
                @error('password')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2 text-sm text-ink-soft">
                <input type="checkbox" name="remember" class="size-4 accent-cobalt"> Keep me logged in on this device
            </label>
            <button type="submit" class="btn-primary w-full">Log in</button>
        </form>

        <p class="mt-8 border-t border-line pt-6 text-sm">New to {{ config('ambition.brand') }}? <a href="{{ route('register') }}" class="font-semibold text-cobalt hover:underline">Create an account</a></p>
    </div>
</section>
@endsection
