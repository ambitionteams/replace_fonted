@extends('layouts.app', ['title' => 'Choose a new password', 'noindex' => true])

@section('content')
<x-auth-shell title="Choose a new password" description="Use a password you don't use anywhere else." icon="lock-keyhole" :aside="false">
    <form method="POST" action="{{ route('password.update') }}" class="mt-7 grid gap-5" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-ui.field name="email" label="Email" type="email" :value="$email" autocomplete="email" required />
        <x-ui.field name="password" label="New password" type="password" autocomplete="new-password" hint="At least 10 characters with letters and numbers." required />
        <x-ui.field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
        <x-ui.button variant="primary" size="lg" icon="check" class="w-full">Save new password</x-ui.button>
    </form>

    <x-slot:footer><a href="{{ route('login') }}" class="font-semibold text-cobalt hover:underline">Back to login</a></x-slot:footer>
</x-auth-shell>
@endsection
