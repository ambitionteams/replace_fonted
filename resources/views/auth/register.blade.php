@extends('layouts.app', ['title' => 'Create your account', 'description' => 'Create your '.config('ambition.brand').' account to order hosting and domains, pay by UPI or card and download GST invoices.', 'noindex' => true])

@php
    $dial = config('dial_codes');
    $countries = config('countries');
    $phoneCountry = old('phone_country', 'IN');
@endphp

@section('content')
<section class="hero-light relative overflow-hidden px-4 py-14 sm:py-20">
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-xl">
        <div class="card p-6 sm:p-8">
            <h1 class="text-3xl font-bold">Create your account</h1>
            <p class="mt-2">We’ll email you a 6-digit code to verify your address before checkout.</p>

            <form method="POST" action="{{ route('register.store') }}" class="group/acct mt-8 space-y-5" novalidate>
                @csrf
                <fieldset>
                    <legend class="field-label">Account type</legend>
                    <div class="mt-1 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach (['personal' => ['user-round', 'Personal', 'For yourself'], 'business' => ['building-2', 'Business', 'For a company, with GST / VAT / Tax ID']] as $value => [$icon, $label, $text])
                            <label class="flex cursor-pointer items-start gap-3 rounded-[var(--radius-control)] border border-line-strong bg-paper px-4 py-3 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-cobalt">
                                <input type="radio" name="account_type" value="{{ $value }}" @class(['sr-only', 'acct-business' => $value === 'business']) @checked(old('account_type', 'personal') === $value)>
                                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-5" /></span>
                                <span><span class="block font-semibold text-ink">{{ $label }}</span><span class="block text-sm">{{ $text }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    @error('account_type')<p class="field-error">{{ $message }}</p>@enderror
                </fieldset>

                <div class="hidden grid-cols-1 gap-5 rounded-[var(--radius-panel)] border border-line-sky bg-cloud p-4 group-has-[.acct-business:checked]/acct:grid">
                    <x-form.field name="company" label="Company name" autocomplete="organization" />
                    <x-form.field name="tax_id" label="GSTIN / VAT / Tax ID (optional)" autocomplete="off" hint="GSTIN for Indian businesses (printed on your GST invoices); VAT or tax ID elsewhere." />
                </div>

                <x-form.field name="name" label="Your name" autocomplete="name" required />
                <x-form.field name="email" label="Email address" type="email" autocomplete="email" required />

                <div>
                    <label for="f-phone" class="field-label">Phone number</label>
                    <div class="grid grid-cols-[minmax(0,9rem)_minmax(0,1fr)] gap-2">
                        <label for="f-phone-country" class="sr-only">Country code</label>
                        <select id="f-phone-country" name="phone_country" class="field py-2.5" autocomplete="tel-country-code">
                            @foreach ($dial as $iso => $code)
                                <option value="{{ $iso }}" @selected($phoneCountry === $iso)>{{ $code }} {{ $countries[$iso] ?? $iso }}</option>
                            @endforeach
                            <option value="OTHER" @selected($phoneCountry === 'OTHER')>Other (type +code)</option>
                        </select>
                        <input id="f-phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel-national" inputmode="tel" placeholder="98765 43210" class="field" required
                               @error('phone') aria-invalid="true" aria-describedby="f-phone-error" @else aria-describedby="f-phone-hint" @enderror>
                    </div>
                    @error('phone')<p id="f-phone-error" class="field-error">{{ $message }}</p>@else<p id="f-phone-hint" class="field-hint">Used for service and billing contact only. We do not send SMS codes.</p>@enderror
                    @error('phone_country')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <x-form.field name="password" label="Create a password" type="password" autocomplete="new-password" hint="8+ characters, letters and numbers." required />
                <x-form.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />

                <button type="submit" class="btn-primary w-full">Create account</button>
                <p class="text-center text-sm">By creating an account you agree to our <a href="{{ route('legal.terms') }}" class="font-semibold text-cobalt hover:underline">Terms</a> and <a href="{{ route('legal.privacy') }}" class="font-semibold text-cobalt hover:underline">Privacy Policy</a>.</p>
            </form>
            <p class="mt-8 border-t border-line pt-6 text-center text-sm">Already have an account? <a href="{{ route('login') }}" class="font-semibold text-cobalt hover:underline">Log in</a></p>
        </div>
    </div>
</section>
@endsection
