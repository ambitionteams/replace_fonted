@extends('layouts.app', ['title' => 'Reset your password', 'description' => 'Get a link to reset your '.config('ambition.brand').' client area password.', 'noindex' => true])

@section('content')
<section class="hero-light relative overflow-hidden px-4 py-16 sm:py-20">
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="card relative mx-auto max-w-md p-6 sm:p-8">
        <h1 class="text-3xl font-bold">Forgot your password?</h1>
        <p class="mt-2">Enter the email you signed up with and we'll send you a link to choose a new one.</p>

        <x-flash class="mt-6" />

        <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-5" novalidate>
            @csrf
            <x-form.field name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <button type="submit" class="btn-primary w-full">Email me a reset link</button>
        </form>

        <p class="mt-8 border-t border-line pt-6 text-sm">Remembered it? <a href="{{ route('login') }}" class="font-semibold text-cobalt hover:underline">Back to login</a></p>
    </div>
</section>
@endsection
