{{-- Staff sign-in on the admin path (config admin.path, changeable at Admin > Brand). Clients cannot sign in here. --}}
@extends('layouts.app', ['title' => 'Staff sign in', 'description' => 'Staff sign-in for the admin area.', 'noindex' => true])

@section('content')
<section class="hero-light relative overflow-hidden px-4 py-16 sm:py-20">
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="card relative mx-auto max-w-md p-6 sm:p-8">
        <span class="inline-flex size-11 items-center justify-center rounded-xl bg-indigo-tint text-indigo" aria-hidden="true"><x-lucide name="shield-check" class="size-6" /></span>
        <h1 class="mt-4 text-3xl font-bold">Staff sign in</h1>
        <p class="mt-2">Admin area of {{ config('ambition.brand') }}. Only staff accounts can sign in here.</p>

        <x-flash class="mt-6" />

        <form method="POST" action="{{ route('admin.login.store') }}" class="mt-8 space-y-5" novalidate>
            @csrf
            <x-form.field name="email" label="Staff email" type="email" autocomplete="username" required autofocus />
            <div>
                <label for="f-password" class="field-label">Password</label>
                <input id="f-password" name="password" type="password" autocomplete="current-password" required class="field">
                @error('password')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2 text-sm text-ink-soft">
                <input type="checkbox" name="remember" class="size-4 accent-cobalt"> Keep me signed in on this device
            </label>
            <button type="submit" class="btn-primary w-full">Sign in to admin</button>
        </form>

        <p class="mt-8 border-t border-line pt-6 text-sm">Forgot your password? <a href="{{ route('password.request') }}" class="font-semibold text-cobalt hover:underline">Reset it by email</a></p>
    </div>
</section>
@endsection
