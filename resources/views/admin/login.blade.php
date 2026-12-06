{{--
    Staff sign-in on the admin path (config admin.path, changeable at Admin > Brand > Admin URL). Standalone page:
    no marketing header or footer. Clients cannot sign in here (LoginController::adminStore).
--}}
@php
    $title = 'Staff sign in';
    $description = 'Staff sign-in for the '.config('ambition.brand').' admin panel.';
    $noindex = true;
    $modules = [
        ['users', 'Clients and wallet', 'Accounts, top-ups with transaction ID, notes'],
        ['receipt-indian-rupee', 'Invoices and payments', 'GST invoices, offline payments, coupons'],
        ['life-buoy', 'Support tickets', 'Reply, assign and close by department'],
        ['server', 'Services and servers', 'Provisioning, domains, VPS nodes'],
    ];
@endphp
<!DOCTYPE html>
<html lang="en-IN">
<head>
    @include('layouts.partials.head')
</head>
<body class="min-h-screen bg-cloud font-sans text-ink-soft">
<main id="main" class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
    {{-- Brand side (large screens): what the panel is for. --}}
    <section class="hero-light relative hidden overflow-hidden border-r border-line-sky lg:flex lg:flex-col lg:justify-between lg:p-12 xl:p-16" aria-label="About the admin panel">
        <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
        <a href="{{ route('home') }}" class="relative w-fit" aria-label="{{ config('ambition.brand') }} website"><x-logo /></a>

        <div class="relative max-w-lg">
            <h2 class="text-4xl font-bold leading-tight xl:text-5xl">Your control center for every client.</h2>
            <p class="mt-4 text-lg">Billing, domains, servers and support for the whole team, in one place.</p>
            <ul class="mt-10 space-y-3">
                @foreach ($modules as [$icon, $name, $text])
                    <li class="flex items-center gap-4 rounded-[var(--radius-panel)] border border-line-sky bg-paper/80 p-4 shadow-[var(--shadow-card)] backdrop-blur">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                        <span><span class="block font-semibold text-ink">{{ $name }}</span><span class="block text-sm">{{ $text }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>

        <p class="relative flex items-center gap-2 text-sm"><x-lucide name="shield-check" class="size-4 text-emerald" />Protected area. Every sign-in and staff action is recorded in the audit log.</p>
    </section>

    {{-- Sign-in form. --}}
    <section class="flex flex-col px-4 py-10 sm:px-8">
        <div class="flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="lg:invisible" aria-label="{{ config('ambition.brand') }} website"><x-logo /></a>
            <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-ink-strong hover:text-cobalt"><x-lucide name="arrow-left" class="size-4" />Back to website</a>
        </div>

        <div class="flex flex-1 items-center justify-center py-10">
            <div class="card w-full max-w-md p-6 sm:p-9">
                <span class="inline-flex items-center gap-2 rounded-full bg-indigo-tint px-3 py-1 text-sm font-semibold text-indigo"><x-lucide name="shield-check" class="size-4" />Staff portal</span>
                <h1 class="mt-4 text-3xl font-bold">Sign in to the admin panel</h1>
                <p class="mt-2">For {{ config('ambition.brand') }} team members. Use the email your admin set up for you.</p>

                <x-flash class="mt-6" />

                <form method="POST" action="{{ route('admin.login.store') }}" class="mt-7 space-y-5" novalidate>
                    @csrf
                    <div>
                        <label for="s-email" class="field-label">Work email</label>
                        <div class="relative">
                            <x-lucide name="mail" class="pointer-events-none absolute left-3.5 top-1/2 size-5 -translate-y-1/2 text-ink-soft" />
                            <input id="s-email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus class="field pl-11"
                                   @error('email') aria-invalid="true" aria-describedby="s-email-error" @enderror>
                        </div>
                        @error('email')<p id="s-email-error" class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="s-password" class="field-label">Password</label>
                        <div class="relative">
                            <x-lucide name="key-round" class="pointer-events-none absolute left-3.5 top-1/2 size-5 -translate-y-1/2 text-ink-soft" />
                            <input id="s-password" name="password" type="password" autocomplete="current-password" required class="field px-11"
                                   @error('password') aria-invalid="true" aria-describedby="s-password-error" @enderror>
                            <button type="button" data-reveal="s-password" aria-label="Show password" aria-pressed="false"
                                    class="absolute right-1.5 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-lg text-ink-soft hover:bg-ice hover:text-ink">
                                <x-lucide name="eye" class="size-5" />
                            </button>
                        </div>
                        @error('password')<p id="s-password-error" class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <label class="flex items-center gap-2 text-sm text-ink-soft">
                            <input type="checkbox" name="remember" class="size-4 accent-cobalt"> Keep me signed in
                        </label>
                        <a href="{{ route('password.request') }}" class="text-sm font-semibold text-cobalt hover:underline">Forgot password?</a>
                    </div>
                    <button type="submit" class="btn-primary w-full">Sign in<x-lucide name="arrow-right" class="size-4" /></button>
                </form>

                <p class="mt-7 border-t border-line pt-5 text-sm">Not a team member? <a href="{{ route('login') }}" class="font-semibold text-cobalt hover:underline">Go to the client login</a></p>
            </div>
        </div>

        <p class="text-center text-sm">&copy; {{ date('Y') }} {{ config('ambition.legal_name') ?: config('ambition.brand') }}. Need access? Ask an admin to give your account a staff role.</p>
    </section>
</main>
<script>
    document.querySelectorAll('[data-reveal]').forEach((b) => b.addEventListener('click', () => {
        const input = document.getElementById(b.dataset.reveal);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        b.setAttribute('aria-pressed', String(show));
        b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    }));
</script>
</body>
</html>
