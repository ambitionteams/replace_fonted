@extends('layouts.app', ['title' => 'Two-step sign-in', 'description' => 'Enter your sign-in code to finish logging in.', 'noindex' => true])

@php
    $method ??= 'app';
    $byEmail = $method === 'email';
    $intro = $byEmail
        ? 'We emailed a 6-digit code to '.$maskedEmail.'. Enter it below to finish logging in. It works for '.\App\Services\Auth\OneTimeCode::TTL_MINUTES.' minutes.'
        : 'Open your authenticator app and type the 6-digit code for '.config('ambition.brand').'. Lost your phone? Use one of your recovery codes instead.';
@endphp

@section('content')
<x-auth-shell title="Enter your sign-in code" :icon="$byEmail ? 'mail-check' : 'shield-check'" :aside="false" :description="$intro">
    <x-flash class="mt-6" />

    <form method="POST" action="{{ route('two-factor.verify') }}" class="mt-7 grid gap-5" novalidate>
        @csrf
        @if ($byEmail)
            <x-ui.field name="code" label="6-digit code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus hint="Check your inbox and the spam folder."
                        class="[&_input]:h-12 [&_input]:text-center [&_input]:font-mono [&_input]:text-xl [&_input]:tracking-[0.4em]" />
        @else
            <x-ui.field name="code" label="Code" inputmode="text" autocomplete="one-time-code" maxlength="20" required autofocus hint="6 digits, or a recovery code like abcde-12345."
                        class="[&_input]:h-12 [&_input]:text-center [&_input]:font-mono [&_input]:text-xl [&_input]:tracking-[0.3em]" />
        @endif
        <x-ui.button variant="primary" size="lg" icon="shield-check" class="w-full">Verify and log in</x-ui.button>
    </form>

    @if ($byEmail)
        <form method="POST" action="{{ route('two-factor.resend') }}" class="mt-4 text-center">
            @csrf
            <button class="text-sm font-semibold text-cobalt hover:underline disabled:cursor-not-allowed disabled:text-ink-soft disabled:no-underline" @disabled($wait > 0)>
                {{ $wait > 0 ? "Send a new code in {$wait}s" : 'Didn\'t get it? Send a new code' }}
            </button>
        </form>
    @endif

    <x-slot:footer><a href="{{ route('login') }}" class="font-semibold text-cobalt hover:underline">Start again</a></x-slot:footer>
</x-auth-shell>
@endsection
