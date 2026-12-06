@extends('layouts.app', ['title' => 'Client login', 'noindex' => true])

@section('content')
<section class="bg-cloud px-4 py-20">
    <div class="card mx-auto max-w-md p-8">
        <h1 class="text-3xl font-bold">Log in to your client area</h1>
        <p class="mt-2">Manage your services, domains, invoices and support tickets.</p>

        <form method="POST" action="{{ route('login.store') }}" class="mt-8 space-y-5" novalidate>
            @csrf
            <div>
                <label for="email" class="block text-sm font-semibold text-ink">Email</label>
                <input id="email" name="email" type="email" autocomplete="email" required value="{{ old('email') }}"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                       class="mt-1.5 w-full rounded-[var(--radius-control)] border border-line bg-paper px-4 py-3 text-ink focus:border-cobalt focus:outline-none aria-invalid:border-danger">
                @error('email')<p id="email-error" class="mt-1.5 text-sm font-medium text-danger">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password" class="block text-sm font-semibold text-ink">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required
                       class="mt-1.5 w-full rounded-[var(--radius-control)] border border-line bg-paper px-4 py-3 text-ink focus:border-cobalt focus:outline-none">
                @error('password')<p class="mt-1.5 text-sm font-medium text-danger">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2 text-sm text-ink-soft">
                <input type="checkbox" name="remember" class="size-4 accent-cobalt"> Keep me logged in on this device
            </label>
            <button type="submit" class="btn-primary w-full">Log in</button>
        </form>

        <div class="mt-8 space-y-2 border-t border-line pt-6 text-sm">
            <p>Forgot your password? Email <a href="mailto:{{ config('ambition.contact.support_email') }}" class="font-semibold text-cobalt hover:underline">{{ config('ambition.contact.support_email') }}</a> and we'll reset it.</p>
            <p>New to AmbitionHost? <a href="{{ route('home') }}#plans" class="font-semibold text-cobalt hover:underline">Choose a hosting plan</a> and your account is created at checkout.</p>
        </div>
    </div>
</section>
@endsection
