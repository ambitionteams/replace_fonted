@extends('layouts.app', ['title' => 'Create your account', 'description' => 'Create your '.config('ambition.brand').' account to order hosting and domains, pay by UPI or card and download GST invoices.', 'noindex' => true])

@section('content')
<section class="hero-light relative overflow-hidden px-4 py-14 sm:py-20">
    <div class="hero-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>
    <div class="relative mx-auto grid max-w-5xl grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <div class="card p-6 sm:p-8">
            <h1 class="text-3xl font-bold">Create your account</h1>
            <p class="mt-2">One account for your hosting, domains, invoices and support.</p>

            <form method="POST" action="{{ route('register.store') }}" class="mt-8" novalidate>
                @csrf
                <h2 class="text-lg font-bold">Login details</h2>
                <div class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <x-form.field name="email" label="Email" type="email" autocomplete="email" class="sm:col-span-2" required />
                    <x-form.field name="password" label="Password" type="password" autocomplete="new-password" hint="At least 10 characters with letters and numbers." required />
                    <x-form.field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
                </div>

                <h2 class="mt-10 text-lg font-bold">Billing details</h2>
                <p class="mt-1 text-sm">Printed on your invoices. Your state decides how GST is split.</p>
                <div class="mt-4"><x-form.billing-fields /></div>

                <label class="mt-8 flex items-start gap-3 text-sm text-ink-soft">
                    <input type="checkbox" name="terms" value="1" class="mt-0.5 size-4 shrink-0 accent-cobalt" @checked(old('terms'))>
                    <span>I agree to the <a href="{{ route('legal.terms') }}" class="font-semibold text-cobalt hover:underline">terms of service</a>, <a href="{{ route('legal.aup') }}" class="font-semibold text-cobalt hover:underline">acceptable use policy</a> and <a href="{{ route('legal.privacy') }}" class="font-semibold text-cobalt hover:underline">privacy policy</a>.</span>
                </label>
                @error('terms')<p class="field-error">{{ $message }}</p>@enderror

                <button type="submit" class="btn-primary mt-8 w-full sm:w-auto">Create account</button>
            </form>
            <p class="mt-8 border-t border-line pt-6 text-sm">Already have an account? <a href="{{ route('login') }}" class="font-semibold text-cobalt hover:underline">Log in</a></p>
        </div>

        <aside class="space-y-4 self-start text-sm">
            @foreach ([
                ['receipt-indian-rupee', 'GST invoices', 'Every payment gets a tax invoice with CGST/SGST or IGST shown. Add your GSTIN to claim input credit.'],
                ['wallet', 'Pay your way', 'UPI, RuPay, cards and net banking in rupees. International cards in US dollars.'],
                ['life-buoy', 'Real support', 'Open a ticket from your dashboard any time, day or night.'],
            ] as [$icon, $h, $p])
                <div class="rounded-[var(--radius-panel)] border border-line-sky bg-paper/70 p-5 backdrop-blur">
                    <span class="grid size-9 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$icon" class="size-5" /></span>
                    <h2 class="mt-3 font-bold text-ink">{{ $h }}</h2>
                    <p class="mt-1">{{ $p }}</p>
                </div>
            @endforeach
        </aside>
    </div>
</section>
@endsection
