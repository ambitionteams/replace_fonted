@extends('layouts.dashboard', ['title' => 'Security'])

@section('dashboard')
<h1 class="text-3xl font-bold">Security</h1>
<p class="mt-1">Protect your account with a second step at sign-in.</p>

<section class="card mt-8 p-6 sm:p-8" aria-labelledby="tfa-heading">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 id="tfa-heading" class="text-xl font-bold">Two-factor sign-in</h2>
            <p class="mt-1 max-w-xl text-sm">After your password, we ask for a code from an authenticator app such as Google Authenticator, Microsoft Authenticator or 1Password.</p>
        </div>
        <x-status :status="$user->hasTwoFactor() ? 'on' : 'off'" />
    </div>

    @if ($recoveryCodes)
        <div class="mt-6 rounded-xl border border-amber/40 bg-amber-tint p-5">
            <h3 class="font-semibold text-ink">Save your recovery codes</h3>
            <p class="mt-1 text-sm">Each code works once if you lose your phone. This is the only time we show them.</p>
            <ul class="mt-4 grid grid-cols-2 gap-2 font-mono text-sm text-ink sm:grid-cols-4">
                @foreach ($recoveryCodes as $code)
                    <li class="rounded-lg bg-paper px-3 py-2 text-center">{{ $code }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($user->hasTwoFactor())
        <p class="mt-6 text-sm">On since {{ $user->two_factor_confirmed_at->format('j M Y') }}. {{ $recoveryLeft }} recovery {{ \Illuminate\Support\Str::plural('code', $recoveryLeft) }} left.</p>
        <div class="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2">
            <form method="POST" action="{{ route('dashboard.security.recovery') }}" class="rounded-xl border border-line-sky p-5" novalidate>
                @csrf
                <h3 class="font-semibold text-ink">New recovery codes</h3>
                <p class="mt-1 text-sm">Replaces all existing codes.</p>
                <x-form.field class="mt-4" name="current_password" id="f-rc-password" label="Current password" type="password" autocomplete="current-password" bag="twoFactor" required />
                <button class="btn-outline mt-4">Create new codes</button>
            </form>
            <form method="POST" action="{{ route('dashboard.security.disable') }}" class="rounded-xl border border-line-sky p-5" data-confirm="Turn off two-factor sign-in?" novalidate>
                @csrf @method('DELETE')
                <h3 class="font-semibold text-ink">Turn off two-factor</h3>
                <p class="mt-1 text-sm">Your account will only need your password.</p>
                <x-form.field class="mt-4" name="current_password" id="f-off-password" label="Current password" type="password" autocomplete="current-password" bag="twoFactor" required />
                <button class="btn-outline mt-4 text-danger">Turn off</button>
            </form>
        </div>
    @elseif ($setup)
        <div class="mt-6 grid grid-cols-1 items-start gap-6 md:grid-cols-[auto_minmax(0,1fr)]">
            <figure class="w-fit rounded-xl border border-line-sky bg-paper p-3">
                <div class="size-48 [&>svg]:size-full" role="img" aria-label="QR code for your authenticator app">{!! $setup['qr'] !!}</div>
            </figure>
            <div class="min-w-0">
                <ol class="list-decimal space-y-2 pl-5 text-sm">
                    <li>Scan the QR code with your authenticator app.</li>
                    <li>Can't scan? Enter this key: <code class="break-all rounded bg-ice px-1.5 py-0.5 font-mono text-ink">{{ $setup['secret'] }}</code></li>
                    <li>Type the 6-digit code the app shows.</li>
                </ol>
                <form method="POST" action="{{ route('dashboard.security.confirm') }}" class="mt-5 flex flex-wrap items-end gap-3" novalidate>
                    @csrf
                    <x-form.field class="w-44" name="code" label="Code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required />
                    <button class="btn-primary">Turn on</button>
                </form>
            </div>
        </div>
    @else
        <form method="POST" action="{{ route('dashboard.security.start') }}" class="mt-6">
            @csrf
            <button class="btn-primary"><x-lucide name="smartphone" class="size-4.5" />Set up two-factor</button>
        </form>
    @endif
</section>
@endsection
