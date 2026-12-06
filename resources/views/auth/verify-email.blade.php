@extends('layouts.app', ['title' => 'Verify your email', 'noindex' => true])

@section('content')
<section class="hero-light relative overflow-hidden px-4 py-14 sm:py-20">
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-md">
        <div class="card p-6 sm:p-8">
            <span class="grid size-12 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="mail-check" class="size-6" /></span>
            <h1 class="mt-5 text-3xl font-bold">Verify your email</h1>
            <p class="mt-2">Enter the 6-digit code we sent to <span class="break-all font-semibold text-ink">{{ $user->email }}</span>. It works for {{ \App\Services\Auth\EmailCode::TTL_MINUTES }} minutes.</p>
            <x-flash class="mt-5" />

            <form method="POST" action="{{ route('verify-email.check') }}" class="mt-6" novalidate>
                @csrf
                <x-form.field name="code" label="Verification code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" class="[&_input]:text-center [&_input]:font-mono [&_input]:text-2xl [&_input]:tracking-[0.4em]" required autofocus />
                <button class="btn-primary mt-5 w-full">Verify and continue</button>
            </form>

            <form method="POST" action="{{ route('verify-email.resend') }}" class="mt-6 border-t border-line pt-6 text-sm">
                @csrf
                <p>Didn't get it? Check spam, or
                    <button class="font-semibold text-cobalt hover:underline disabled:text-ink-soft disabled:no-underline" @disabled($wait > 0)>send a new code</button>@if ($wait > 0) <span>in {{ $wait }} seconds</span>@endif.
                </p>
            </form>
        </div>
    </div>
</section>
@endsection
