@extends('layouts.admin', ['title' => 'My profile'])

@section('admin')
<x-ui.page-header icon="user-round" tone="cobalt" title="My profile" description="Your own name and login email for the admin. Your role is set by an Administrator under Staff." />

<div class="grid max-w-3xl gap-6">
    <form method="POST" action="{{ route('admin.profile.update') }}" novalidate>
        @csrf @method('PUT')
        <x-ui.card :padding="false">
            <x-ui.card.header border>
                <x-ui.card.title>Your name</x-ui.card.title>
                <x-ui.card.description>Shown in the admin, on ticket replies and in the audit log.</x-ui.card.description>
            </x-ui.card.header>
            <div class="grid gap-4 p-6">
                <x-form.field name="name" id="p-name" label="Name" :value="$user->name" bag="profile" required autocomplete="name" />
            </div>
            <x-ui.card.footer><x-ui.button variant="primary" icon="check">Save name</x-ui.button></x-ui.card.footer>
        </x-ui.card>
    </form>

    <x-ui.card :padding="false" id="login-email" class="scroll-mt-24">
        <x-ui.card.header border>
            <x-ui.card.title>Login email</x-ui.card.title>
            <x-ui.card.description>You sign in with this address, and your sign-in codes and staff alerts go to it. Use a mailbox you can open.</x-ui.card.description>
        </x-ui.card.header>
        <div class="grid gap-4 p-6">
            <p class="text-sm text-ink-strong">Current login email: <span class="font-medium text-ink">{{ $user->email }}</span></p>

            @if ($pending)
                <x-ui.alert variant="info" icon="mail" title="Check {{ $pending }}">We sent a 6-digit code there. It works for 10 minutes. Your login email changes only after you enter it.</x-ui.alert>
                <form method="POST" action="{{ route('admin.profile.email.confirm') }}" class="grid gap-4" novalidate>
                    @csrf
                    <x-form.field name="code" id="p-code" label="6-digit code" bag="emailCode" required inputmode="numeric" autocomplete="one-time-code" maxlength="12" />
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button variant="primary" icon="check">Confirm new email</x-ui.button>
                    </div>
                </form>
                <form method="POST" action="{{ route('admin.profile.email.cancel') }}">
                    @csrf @method('DELETE')
                    <x-ui.button variant="outline" icon="x">Cancel the change</x-ui.button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.profile.email') }}" class="grid gap-4" novalidate>
                    @csrf
                    <x-form.field name="email" id="p-email" label="New login email" type="email" bag="email" required autocomplete="email"
                                  hint="We send a 6-digit code to this address to make sure it works." />
                    <x-form.field name="current_password" id="p-current-password" label="Your current password" type="password" bag="email" required autocomplete="current-password" />
                    <div><x-ui.button variant="primary" icon="send">Send code to new email</x-ui.button></div>
                </form>
            @endif
        </div>
    </x-ui.card>

    <x-ui.card :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title>Password and two-step sign-in</x-ui.card.title>
            <x-ui.card.description>Change your password, switch on the emailed sign-in code, or set up an authenticator app.</x-ui.card.description>
        </x-ui.card.header>
        <x-ui.card.footer><x-ui.button :href="route('dashboard.security')" variant="outline" icon="shield-check">Open password & two-step</x-ui.button></x-ui.card.footer>
    </x-ui.card>
</div>
@endsection
