@extends('layouts.app', ['title' => 'Two-factor sign-in', 'description' => 'Enter the code from your authenticator app to finish signing in.', 'noindex' => true])

@section('content')
<x-auth-shell title="Enter your sign-in code" icon="shield-check" :aside="false"
    :description="'Open your authenticator app and type the 6-digit code for '.config('ambition.brand').'. Lost your phone? Use one of your recovery codes instead.'">
    <x-flash class="mt-6" />

    <form method="POST" action="{{ route('two-factor.verify') }}" class="mt-7 grid gap-5" novalidate>
        @csrf
        <x-ui.field name="code" label="Code" inputmode="text" autocomplete="one-time-code" maxlength="20" required autofocus hint="6 digits, or a recovery code like abcde-12345."
                    class="[&_input]:h-12 [&_input]:text-center [&_input]:font-mono [&_input]:text-xl [&_input]:tracking-[0.3em]" />
        <x-ui.button variant="primary" size="lg" icon="shield-check" class="w-full">Verify and log in</x-ui.button>
    </form>

    <x-slot:footer><a href="{{ route('login') }}" class="font-semibold text-cobalt hover:underline">Start again</a></x-slot:footer>
</x-auth-shell>
@endsection
