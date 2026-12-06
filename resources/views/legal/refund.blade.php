{{-- DRAFT: confirm the business policy (30-day window, exclusions) before launch. --}}
@extends('layouts.document', ['title' => 'Refund policy', 'updated' => '6 December 2026', 'intro' => 'When you can get your money back, and how.'])

@section('document')
<h2>30-day money-back guarantee</h2>
<p>If you cancel a new shared, WordPress, cloud or reseller hosting plan within 30 days of your first payment, we refund the hosting fee in full. Refunds go back to the original payment method within 7 to 10 working days.</p>

<h2>What isn't refundable</h2>
<ul>
    <li>Domain registrations, renewals and transfers, once submitted to the registry.</li>
    <li>SSL certificates, once issued.</li>
    <li>VPS and AI Hosting servers after 7 days, because they are dedicated resources.</li>
    <li>Renewals of any service, and accounts terminated for breaching our <a href="{{ route('legal.aup') }}">Acceptable use policy</a>.</li>
</ul>

<h2>How to request a refund</h2>
<p>Email <a href="mailto:{{ config('ambition.contact.billing_email') }}">{{ config('ambition.contact.billing_email') }}</a> from your account email with your invoice number. We'll confirm within 2 working days.</p>
@endsection
