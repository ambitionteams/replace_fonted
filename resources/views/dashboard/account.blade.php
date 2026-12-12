@extends('layouts.client', ['title' => 'Account'])

@section('client')
<x-ui.page-header icon="user-round" tone="cobalt" title="Account" description="Your login, contact and billing details." />

<div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="min-w-0 space-y-6">
        <form method="POST" action="{{ route('dashboard.account.update') }}" novalidate>
            @csrf @method('PUT')
            <x-ui.card as="section" aria-labelledby="h-profile">
                <x-ui.card.header border>
                    <x-ui.card.title id="h-profile">Profile and billing address</x-ui.card.title>
                    <x-ui.card.description>New invoices use these details. Invoices already issued keep the address they were issued to.</x-ui.card.description>
                </x-ui.card.header>
                <x-ui.card.content class="space-y-5 pt-6">
                    <div class="tile tile-wash flex flex-col gap-3 p-4 sm:flex-row sm:items-center" style="--tile: var(--color-cobalt)">
                        <span class="tile-chip"><x-lucide name="mail-check" class="size-5" /></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-ink">Login email</p>
                            <p class="truncate font-medium text-ink-strong">{{ $user->email }}</p>
                            <p class="mt-0.5 text-sm">For your security only our team can change it. Open a ticket with your support PIN to change it.</p>
                        </div>
                        <x-ui.button size="sm" variant="outline" icon="life-buoy" :href="route('dashboard.tickets.create')">Ask support</x-ui.button>
                    </div>
                    <x-form.billing-fields :user="$user" />
                </x-ui.card.content>
                <x-ui.card.footer class="justify-end">
                    <x-ui.button variant="primary" icon="save">Save details</x-ui.button>
                </x-ui.card.footer>
            </x-ui.card>
        </form>

        <form method="POST" action="{{ route('dashboard.account.password') }}" novalidate>
            @csrf @method('PUT')
            <x-ui.card as="section" aria-labelledby="h-password">
                <x-ui.card.header border>
                    <x-ui.card.title id="h-password">Change password</x-ui.card.title>
                    <x-ui.card.description>Use a password you don't use anywhere else.</x-ui.card.description>
                </x-ui.card.header>
                <x-ui.card.content class="pt-6">
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <x-ui.field name="current_password" label="Current password" type="password" autocomplete="current-password" bag="password" required class="sm:col-span-2 sm:max-w-[calc(50%-0.625rem)]" />
                        <x-ui.field name="password" label="New password" type="password" autocomplete="new-password" bag="password" id="f-new-password" hint="10+ characters, letters and numbers." required />
                        <x-ui.field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" bag="password" required />
                    </div>
                </x-ui.card.content>
                <x-ui.card.footer class="justify-end">
                    <x-ui.button variant="outline" icon="key-round">Change password</x-ui.button>
                </x-ui.card.footer>
            </x-ui.card>
        </form>
    </div>

    <aside class="min-w-0 space-y-6">
        <x-ui.card as="section" id="support-pin" class="scroll-mt-24" aria-labelledby="h-pin">
            <x-ui.card.header>
                <x-ui.card.title id="h-pin" class="flex items-center gap-2"><x-lucide name="key-round" class="size-5 text-cobalt" />Client ID and support PIN</x-ui.card.title>
                <x-ui.card.description>Tell this PIN to our team on call or WhatsApp so we can verify you. We never ask for your password.</x-ui.card.description>
            </x-ui.card.header>
            <x-ui.card.content>
                <dl class="grid grid-cols-1 gap-3">
                    <div class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3">
                        <dt class="text-sm">Client ID</dt>
                        <dd class="price mt-0.5 font-display text-2xl font-bold text-ink">{{ $user->clientLabel() ?? 'Not assigned' }}</dd>
                    </div>
                    <div class="rounded-lg border border-cobalt/20 bg-cobalt-tint/60 px-4 py-3">
                        <dt class="text-sm">Support PIN</dt>
                        <dd class="mt-0.5 flex items-center justify-between gap-3">
                            <span class="price font-display text-2xl font-bold tracking-widest text-ink" data-support-pin>{{ $user->support_pin ?? 'None yet' }}</span>
                            @if ($user->support_pin)<button type="button" hidden data-copy="{{ $user->support_pin }}" class="inline-flex items-center gap-1 rounded-md border border-line-strong bg-paper px-2 py-0.5 text-xs font-semibold text-ink-strong hover:border-cobalt hover:text-cobalt"><x-lucide name="copy" class="size-3.5" /><span data-copy-label>Copy</span><span class="sr-only"> support PIN</span></button>@endif
                        </dd>
                    </div>
                </dl>
            </x-ui.card.content>
            <x-ui.card.footer>
                <x-ui.button type="button" variant="outline" icon="refresh-cw" data-dialog-open="regen-pin" class="w-full">{{ $user->support_pin ? 'Regenerate PIN' : 'Create PIN' }}</x-ui.button>
            </x-ui.card.footer>
        </x-ui.card>

        <x-ui.card title="Security" description="Two-factor sign-in protects your account even if your password leaks.">
            <div class="flex items-center justify-between gap-3">
                <x-status :status="$user->hasTwoFactor() ? 'on' : 'off'" />
                <x-ui.button size="sm" variant="secondary" icon="shield-check" :href="route('dashboard.security')">Manage 2FA</x-ui.button>
            </div>
        </x-ui.card>
    </aside>
</div>

<x-ui.dialog.confirm id="regen-pin" :title="$user->support_pin ? 'Create a new support PIN?' : 'Create a support PIN?'" :action="route('dashboard.account.pin')"
                     :variant="$user->support_pin ? 'destructive' : 'primary'" icon="refresh-cw" :confirm="$user->support_pin ? 'Regenerate PIN' : 'Create PIN'">
    @if ($user->support_pin)The old PIN stops working straight away. Use the new one the next time you call or message us.@else We'll create a PIN you can quote on call or WhatsApp so our team can verify you.@endif
</x-ui.dialog.confirm>
@endsection
