@extends('layouts.app', ['title' => 'Client login', 'description' => 'Log in to manage your hosting, domains, invoices and support tickets.', 'noindex' => true])

@section('content')
<x-auth-shell title="Log in to your client area" description="Manage your services, domains, invoices and support tickets." icon="circle-user-round" :aside="false">
    <x-flash class="mt-6" />

    <form method="POST" action="{{ route('login.store') }}" class="mt-7 grid gap-5" novalidate>
        @csrf
        <x-ui.field name="email" label="Email" type="email" autocomplete="email" placeholder="you@example.com" required autofocus />
        <div class="grid gap-2">
            <div class="flex items-baseline justify-between gap-3">
                <x-ui.label for="f-password">Password</x-ui.label>
                <a href="{{ route('password.request') }}" class="text-sm font-semibold text-cobalt hover:underline">Forgot password?</a>
            </div>
            <x-ui.input id="f-password" name="password" type="password" autocomplete="current-password" required
                        :aria-invalid="$errors->has('password') ? 'true' : null" :aria-describedby="$errors->has('password') ? 'f-password-error' : null" />
            @error('password')<p id="f-password-error" class="flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
        </div>
        <x-ui.checkbox name="remember" value="1" id="f-remember" label="Keep me logged in on this device" />
        <x-captcha />
        <x-ui.button variant="primary" size="lg" icon="log-in" class="w-full">Log in</x-ui.button>
    </form>

    <x-slot:footer>New to {{ config('ambition.brand') }}? <a href="{{ route('register') }}" class="font-semibold text-cobalt hover:underline">Create an account</a></x-slot:footer>
</x-auth-shell>
@endsection
