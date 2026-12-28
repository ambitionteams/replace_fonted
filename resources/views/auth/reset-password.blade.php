@extends('layouts.app', ['title' => 'Choose a new password', 'noindex' => true])

@section('content')
<x-auth-shell title="Choose a new password" description="Enter the 6-digit code we emailed you, then a password you don't use anywhere else." icon="lock-keyhole" :aside="false">
    <x-flash class="mt-6" />

    <form method="POST" action="{{ route('password.update') }}" class="mt-7 grid gap-5" novalidate>
        @csrf
        <input type="hidden" name="email" value="{{ $email }}">
        <p class="text-sm">Code sent to <strong class="text-ink">{{ $email }}</strong>. <a href="{{ route('password.request') }}" class="font-semibold text-cobalt hover:underline">Use another email</a></p>
        <x-ui.field name="code" label="6-digit code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus input-class="price text-center text-lg tracking-[0.35em]" />
        <x-ui.field name="password" label="New password" type="password" autocomplete="new-password" aria-describedby="f-password-rules" required />
        <x-password-checklist for="f-password" class="-mt-2" />
        <x-ui.field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
        <x-captcha />
        <x-ui.button variant="primary" size="lg" icon="check" class="w-full">Save new password</x-ui.button>
    </form>

    <x-slot:footer>No code? Check spam, or <a href="{{ route('password.request') }}" class="font-semibold text-cobalt hover:underline">send a new one</a> after a minute.</x-slot:footer>
</x-auth-shell>
@endsection
