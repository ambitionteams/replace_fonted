@extends('layouts.client', ['title' => 'Security'])

@php $disableError = $errors->getBag('twoFactor')->has('current_password') && old('_intent') === 'disable'; @endphp

@section('client')
<x-ui.page-header title="Security" icon="shield-check" description="Protect your account with a second step at sign-in." />

@php $emailOn = $user->hasEmailTwoFactor(); @endphp
<x-ui.card as="section" aria-labelledby="email-2fa-heading" class="mb-6">
    <x-ui.card.header border>
        <x-ui.card.title id="email-2fa-heading" class="flex items-center gap-3">
            <span class="tile-chip" style="--tile: var(--color-violet)"><x-lucide name="mail-check" class="size-5" /></span>Two-step sign-in with an email code
        </x-ui.card.title>
        <x-ui.card.description class="max-w-xl">When it is on, every login asks for a 6-digit code that we email to <strong class="text-ink-strong">{{ $user->email }}</strong>. Someone who learns your password still cannot get in.</x-ui.card.description>
        <x-ui.card.action><x-status :status="$emailOn ? 'on' : 'off'" /></x-ui.card.action>
    </x-ui.card.header>
    <x-ui.card.content class="pt-6">
        <form method="POST" action="{{ route('dashboard.security.email') }}" class="grid gap-5 md:grid-cols-[minmax(0,1fr)_minmax(0,18rem)] md:items-end" novalidate>
            @csrf @method('PUT')
            <input type="hidden" name="enabled" value="0">
            <div class="tile tile-wash p-4" style="--tile: var(--color-violet)">
                <x-ui.switch name="enabled" value="1" :checked="old('enabled', $emailOn ? '1' : '0') === '1'"
                    label="Ask for an email code at every login"
                    :description="$emailOn ? 'On since '.$user->email_two_factor_at->format('j M Y').'. Switch off and save to turn it off.' : 'Switch on and save to turn it on.'" />
            </div>
            <div class="grid gap-3">
                <x-ui.field name="current_password" id="f-email-2fa-password" label="Current password" type="password" autocomplete="current-password" bag="emailCode" required />
                <x-ui.button variant="primary" icon="save" class="w-full">Save</x-ui.button>
            </div>
        </form>
        <p class="mt-4 flex items-start gap-2 text-sm"><x-lucide name="info" class="mt-0.5 size-4 shrink-0 text-cobalt" />Lost access to this mailbox? Contact support with your support PIN: our team can switch two-step off and change your login email after checking it is you.</p>
    </x-ui.card.content>
</x-ui.card>

@if ($user->isStaff() || $user->hasTwoFactor())
<x-ui.card as="section" aria-labelledby="tfa-heading">
    <x-ui.card.header border>
        <x-ui.card.title id="tfa-heading" class="flex items-center gap-3"><span class="tile-chip" style="--tile: var(--color-cobalt)"><x-lucide name="smartphone" class="size-5" /></span>Authenticator app</x-ui.card.title>
        <x-ui.card.description class="max-w-xl">After your password, we ask for a code from an authenticator app such as Google Authenticator, Microsoft Authenticator or 1Password.</x-ui.card.description>
        <x-ui.card.action><x-status :status="$user->hasTwoFactor() ? 'on' : 'off'" /></x-ui.card.action>
    </x-ui.card.header>

    <x-ui.card.content class="space-y-6 pt-6">
        @if ($recoveryCodes)
            <x-ui.alert variant="warning" icon="life-buoy" title="Save your recovery codes">
                Each code works once if you lose your phone. This is the only time we show them.
                <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm text-ink no-underline sm:grid-cols-4" aria-label="Recovery codes">
                    @foreach ($recoveryCodes as $code)
                        <li class="rounded-lg border border-amber/30 bg-paper px-3 py-2 text-center">{{ $code }}</li>
                    @endforeach
                </ul>
                <x-ui.button type="button" size="sm" variant="outline" icon="copy" class="mt-3" hidden :data-copy="implode(PHP_EOL, $recoveryCodes)"><span data-copy-label>Copy all codes</span></x-ui.button>
            </x-ui.alert>
        @endif

        @if ($user->hasTwoFactor())
            <p class="flex items-center gap-2 text-sm"><x-lucide name="circle-check" class="size-4.5 text-emerald" />On since {{ $user->two_factor_confirmed_at->format('j M Y') }}. {{ $recoveryLeft }} recovery {{ \Illuminate\Support\Str::plural('code', $recoveryLeft) }} left.</p>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <form method="POST" action="{{ route('dashboard.security.recovery') }}" class="flex flex-col rounded-xl border border-line-sky p-5" novalidate>
                    @csrf
                    <h3 class="font-semibold text-ink">New recovery codes</h3>
                    <p class="mt-1 text-sm">Replaces all existing codes.</p>
                    <x-ui.field class="mt-4" name="current_password" id="f-rc-password" label="Current password" type="password" autocomplete="current-password" bag="twoFactor" required />
                    <x-ui.button variant="outline" icon="refresh-cw" class="mt-4 self-start">Create new codes</x-ui.button>
                </form>
                <div class="flex flex-col rounded-xl border border-danger/20 p-5">
                    <h3 class="font-semibold text-ink">Turn off two-factor</h3>
                    <p class="mt-1 text-sm">Your account will only need your password.</p>
                    <x-ui.button type="button" variant="destructive-outline" icon="shield-off" class="mt-4 self-start" data-dialog-open="tfa-off">Turn off</x-ui.button>
                </div>
            </div>

            <x-ui.dialog id="tfa-off" title="Turn off two-factor sign-in?" description="Enter your current password to confirm. You can turn it back on any time." size="sm" :open="$disableError">
                <form method="POST" action="{{ route('dashboard.security.disable') }}" class="space-y-5" novalidate>
                    @csrf @method('DELETE')
                    <input type="hidden" name="_intent" value="disable">
                    <x-ui.field name="current_password" id="f-off-password" label="Current password" type="password" autocomplete="current-password" bag="twoFactor" required />
                    <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <x-ui.button type="button" variant="outline" data-dialog-close>Cancel</x-ui.button>
                        <x-ui.button variant="destructive" icon="shield-off">Turn off</x-ui.button>
                    </div>
                </form>
            </x-ui.dialog>
        @elseif ($setup)
            <div class="grid grid-cols-1 items-start gap-6 md:grid-cols-[auto_minmax(0,1fr)]">
                <figure class="w-fit rounded-xl border border-line-sky bg-paper p-3 shadow-xs">
                    <div class="size-48 [&>svg]:size-full" role="img" aria-label="QR code for your authenticator app">{!! $setup['qr'] !!}</div>
                </figure>
                <div class="min-w-0">
                    <ol class="space-y-3 text-sm">
                        @foreach (['Scan the QR code with your authenticator app.', null, 'Type the 6-digit code the app shows.'] as $step)
                            <li class="flex items-start gap-3">
                                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-cobalt-tint text-xs font-semibold text-cobalt">{{ $loop->iteration }}</span>
                                <span class="min-w-0 pt-0.5">@if ($step){{ $step }}@else Can't scan? Enter this key: <x-copy :value="$setup['secret']" class="align-middle" />@endif</span>
                            </li>
                        @endforeach
                    </ol>
                    <form method="POST" action="{{ route('dashboard.security.confirm') }}" class="mt-5 flex flex-wrap items-end gap-3" novalidate>
                        @csrf
                        <x-ui.field class="w-44" name="code" label="Code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required input-class="price tracking-widest" />
                        <x-ui.button variant="primary" icon="shield-check">Turn on</x-ui.button>
                    </form>
                </div>
            </div>
        @else
            <div class="flex flex-col gap-4 rounded-xl border border-dashed border-line-strong bg-ice/50 p-5 sm:flex-row sm:items-center">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="shield-alert" class="size-5" /></span>
                <p class="flex-1 text-sm">Two-factor sign-in is off. It takes about a minute to set up and blocks almost every account takeover.</p>
                <form method="POST" action="{{ route('dashboard.security.start') }}">
                    @csrf
                    <x-ui.button variant="primary" icon="smartphone">Set up two-factor</x-ui.button>
                </form>
            </div>
        @endif
    </x-ui.card.content>
</x-ui.card>
@endif
@endsection
