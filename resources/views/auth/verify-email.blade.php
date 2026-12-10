@extends('layouts.app', ['title' => 'Verify your email', 'noindex' => true])

@section('content')
<x-auth-shell title="Verify your email" icon="mail-check" :aside="false">
    <p class="mt-2 text-pretty">Enter the 6-digit code we sent to <span class="break-all font-semibold text-ink">{{ $user->email }}</span>. It works for {{ \App\Services\Auth\EmailCode::TTL_MINUTES }} minutes.</p>
    <x-flash class="mt-5" />

    <form method="POST" action="{{ route('verify-email.check') }}" class="mt-6 grid gap-5" novalidate>
        @csrf
        <x-ui.field name="code" label="Verification code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" required autofocus
                    class="[&_input]:h-14 [&_input]:text-center [&_input]:font-mono [&_input]:text-2xl [&_input]:tracking-[0.4em]" />
        <x-ui.button variant="primary" size="lg" icon="circle-check" class="w-full">Verify and continue</x-ui.button>
    </form>

    <x-slot:footer>
        <form method="POST" action="{{ route('verify-email.resend') }}">
            @csrf
            <p>Didn't get it? Check spam, or
                <button class="font-semibold text-cobalt hover:underline disabled:text-ink-soft disabled:no-underline" @disabled($wait > 0)>send a new code</button>@if ($wait > 0) <span>in {{ $wait }} seconds</span>@endif.
            </p>
        </form>
    </x-slot:footer>
</x-auth-shell>
@endsection
