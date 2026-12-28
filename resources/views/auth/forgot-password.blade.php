@extends('layouts.app', ['title' => 'Reset your password', 'description' => 'Get a code to reset your '.config('ambition.brand').' client area password.', 'noindex' => true])

@section('content')
<x-auth-shell title="Forgot your password?" description="Enter the email you signed up with and we'll email you a 6-digit code to choose a new one." icon="key-round" :aside="false">
    <x-flash class="mt-6" />

    <form method="POST" action="{{ route('password.email') }}" class="mt-7 grid gap-5" novalidate>
        @csrf
        <x-ui.field name="email" label="Email" type="email" autocomplete="email" placeholder="you@example.com" required autofocus />
        <x-captcha />
        <x-ui.button variant="primary" size="lg" icon="mail" class="w-full">Email me a code</x-ui.button>
    </form>

    <x-slot:footer>Remembered it? <a href="{{ route('login') }}" class="font-semibold text-cobalt hover:underline">Back to login</a></x-slot:footer>
</x-auth-shell>
@endsection
