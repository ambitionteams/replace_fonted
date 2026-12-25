@extends('layouts.admin', ['title' => 'Password & two-step'])

@section('admin')
<x-ui.page-header icon="shield-check" tone="cobalt" title="Password & two-step" description="Your own staff login: change your password and protect it with a second step at sign-in." />

<div class="grid max-w-4xl gap-6">
    <form method="POST" action="{{ route('admin.security.password') }}" novalidate>
        @csrf @method('PUT')
        <x-ui.card :padding="false" id="password" class="scroll-mt-24">
            <x-ui.card.header border>
                <x-ui.card.title class="flex items-center gap-3">
                    <span class="tile-chip" style="--tile: var(--color-amber-strong)"><x-lucide name="key-round" class="size-5" /></span>Change password
                </x-ui.card.title>
                <x-ui.card.description>Use a password you don't use anywhere else.</x-ui.card.description>
            </x-ui.card.header>
            <div class="grid gap-4 p-6 sm:grid-cols-3">
                <x-ui.field name="current_password" id="f-pw-current" label="Current password" type="password" autocomplete="current-password" bag="password" required />
                <x-ui.field name="password" id="f-pw-new" label="New password" type="password" autocomplete="new-password" bag="password" aria-describedby="f-pw-new-rules" required />
                <x-ui.field name="password_confirmation" id="f-pw-confirm" label="Repeat new password" type="password" autocomplete="new-password" bag="password" required />
                <x-password-checklist for="f-pw-new" class="sm:col-span-3" />
            </div>
            <x-ui.card.footer><x-ui.button variant="primary" icon="save">Change password</x-ui.button></x-ui.card.footer>
        </x-ui.card>
    </form>

    <div>@include('partials.security', ['routes' => 'admin.security'])</div>
</div>
@endsection
