@extends('layouts.app', ['title' => 'Create your account', 'description' => 'Create your '.config('ambition.brand').' account to order hosting and domains, pay by UPI or card and download GST invoices.', 'noindex' => true])

@php
    $dial = config('dial_codes');
    $countries = config('countries');
    $phoneCountry = old('phone_country', 'IN');
@endphp

@section('content')
<x-auth-shell title="Create your account" description="We’ll email you a 6-digit code to verify your address before checkout." icon="user-round-plus" size="lg" :aside="false">
    <form method="POST" action="{{ route('register.store') }}" class="group/acct mt-7 grid gap-5" novalidate>
        @csrf
        <fieldset>
            <legend class="text-sm font-semibold text-ink">Account type</legend>
            <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach (['personal' => ['user-round', 'Personal', 'For yourself'], 'business' => ['building-2', 'Business', 'For a company, with GST / VAT / Tax ID']] as $value => [$icon, $label, $text])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line-strong bg-paper p-4 shadow-xs transition-colors hover:border-cobalt/50 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint/60 has-[:checked]:ring-1 has-[:checked]:ring-cobalt has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/25">
                        <input type="radio" name="account_type" value="{{ $value }}" @class(['sr-only', 'acct-business' => $value === 'business']) @checked(old('account_type', 'personal') === $value)>
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt" aria-hidden="true"><x-lucide :name="$icon" class="size-5" /></span>
                        <span><span class="block font-semibold text-ink">{{ $label }}</span><span class="block text-sm">{{ $text }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('account_type')<p class="mt-2 flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
        </fieldset>

        <div class="hidden grid-cols-1 gap-5 rounded-xl border border-line-sky bg-cloud p-4 group-has-[.acct-business:checked]/acct:grid">
            <x-ui.field name="company" label="Company name" autocomplete="organization" />
            <x-ui.field name="tax_id" label="GSTIN / VAT / Tax ID (optional)" autocomplete="off" hint="GSTIN for Indian businesses (printed on your GST invoices); VAT or tax ID elsewhere." />
        </div>

        <div class="grid items-start gap-5 sm:grid-cols-2">
            <x-ui.field name="name" label="Your name" autocomplete="name" required />
            <x-ui.field name="email" label="Email address" type="email" autocomplete="email" required />
        </div>

        <div class="grid gap-2">
            <x-ui.label for="f-phone" required>Phone number</x-ui.label>
            <div class="grid grid-cols-[minmax(0,9.5rem)_minmax(0,1fr)] gap-2">
                <label for="f-phone-country" class="sr-only">Country code</label>
                <x-ui.select id="f-phone-country" name="phone_country" autocomplete="tel-country-code" :invalid="$errors->has('phone_country')">
                    @foreach ($dial as $iso => $code)
                        <option value="{{ $iso }}" @selected($phoneCountry === $iso)>{{ $code }} {{ $countries[$iso] ?? $iso }}</option>
                    @endforeach
                    <option value="OTHER" @selected($phoneCountry === 'OTHER')>Other (type +code)</option>
                </x-ui.select>
                <x-ui.input id="f-phone" name="phone" type="tel" :value="old('phone')" autocomplete="tel-national" inputmode="tel" placeholder="98765 43210" required
                            :aria-invalid="$errors->has('phone') ? 'true' : null" :aria-describedby="$errors->has('phone') ? 'f-phone-error' : 'f-phone-hint'" />
            </div>
            @error('phone')<p id="f-phone-error" class="flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@else<p id="f-phone-hint" class="text-sm text-ink-soft">Used for service and billing contact only. We do not send SMS codes.</p>@enderror
            @error('phone_country')<p class="flex items-center gap-1.5 text-sm font-medium text-danger"><x-lucide name="circle-alert" class="size-4" />{{ $message }}</p>@enderror
        </div>

        <div class="grid items-start gap-5 sm:grid-cols-2">
            <x-ui.field name="password" label="Create a password" type="password" autocomplete="new-password" aria-describedby="f-password-rules" required />
            <x-ui.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
            <x-password-checklist for="f-password" class="sm:col-span-2" />
        </div>

        <x-captcha />
        <x-ui.button variant="primary" size="lg" icon="user-round-plus" class="w-full">Create account</x-ui.button>
        <p class="text-center text-sm">By creating an account you agree to our <a href="{{ route('legal.terms') }}" class="font-semibold text-cobalt hover:underline">Terms</a> and <a href="{{ route('legal.privacy') }}" class="font-semibold text-cobalt hover:underline">Privacy Policy</a>.</p>
    </form>

    <x-slot:footer>Already have an account? <a href="{{ route('login') }}" class="font-semibold text-cobalt hover:underline">Log in</a></x-slot:footer>
</x-auth-shell>
@endsection
