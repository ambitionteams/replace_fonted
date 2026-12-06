@extends('layouts.app', ['title' => 'Two-factor sign-in', 'description' => 'Enter the code from your authenticator app to finish signing in.', 'noindex' => true])

@section('content')
<section class="hero-light relative overflow-hidden px-4 py-16 sm:py-20">
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="card relative mx-auto max-w-md p-6 sm:p-8">
        <span class="inline-flex size-11 items-center justify-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="shield-check" class="size-6" /></span>
        <h1 class="mt-4 text-3xl font-bold">Enter your sign-in code</h1>
        <p class="mt-2">Open your authenticator app and type the 6-digit code for {{ config('ambition.brand') }}. Lost your phone? Use one of your recovery codes instead.</p>

        <x-flash class="mt-6" />

        <form method="POST" action="{{ route('two-factor.verify') }}" class="mt-8 space-y-5" novalidate>
            @csrf
            <x-form.field name="code" label="Code" inputmode="text" autocomplete="one-time-code" maxlength="20" required autofocus hint="6 digits, or a recovery code like abcde-12345." />
            <button type="submit" class="btn-primary w-full">Verify and log in</button>
        </form>

        <p class="mt-8 border-t border-line pt-6 text-sm"><a href="{{ route('login') }}" class="font-semibold text-cobalt hover:underline">Start again</a></p>
    </div>
</section>
@endsection
