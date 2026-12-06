{{-- DRAFT: have a lawyer review before launch. --}}
@extends('layouts.document', ['title' => 'Terms of service', 'updated' => '6 December 2026', 'intro' => 'The agreement between you and '.config('ambition.legal_name').' when you use our services.'])

@section('document')
<h2>1. Agreement</h2>
<p>By ordering or using any {{ config('ambition.brand') }} service you agree to these terms, our <a href="{{ route('legal.aup') }}">Acceptable use policy</a>, our <a href="{{ route('legal.privacy') }}">Privacy policy</a> and our <a href="{{ route('legal.refund') }}">Refund policy</a>. If you order on behalf of a business, you confirm you can bind that business.</p>

<h2>2. Your account</h2>
<p>You must give accurate contact and billing details, including a valid GSTIN if you want to claim input tax credit. You are responsible for keeping your login details secure and for all activity under your account.</p>

<h2>3. Billing and renewals</h2>
<ul>
    <li>Services are billed in advance for the billing period you choose. Prices shown exclude GST, which is added for customers in India.</li>
    <li>Services renew automatically at the renewal price shown when you ordered, unless you cancel before the renewal date.</li>
    <li>If an invoice is unpaid 7 days after its due date, we may suspend the service. Suspended services may be terminated after 30 days, and their data deleted.</li>
</ul>

<h2>4. Domains</h2>
<p>Domain registrations are subject to the rules of the relevant registry (for example NIXI for .in). You must renew domains before they expire; expired domains may enter a redemption period with an extra restore fee, or be released to the public.</p>

<h2>5. Service levels and backups</h2>
<p>We aim for the uptime published for each plan. Backups we provide are a convenience, not a guarantee; you are responsible for keeping your own copies of important data.</p>

<h2>6. Liability</h2>
<p>To the extent allowed by law, our total liability for any claim is limited to the fees you paid for the affected service in the 3 months before the claim. We are not liable for indirect or consequential losses such as lost profits or data.</p>

<h2>7. Termination</h2>
<p>You may cancel at any time from the client area. We may suspend or terminate services that breach these terms or the Acceptable use policy, with notice where reasonably possible.</p>

<h2>8. Governing law</h2>
<p>These terms are governed by the laws of India. Courts in our registered jurisdiction have exclusive jurisdiction over disputes.</p>

<h2>9. Contact</h2>
<p>Questions about these terms: <a href="mailto:{{ config('ambition.contact.support_email') }}">{{ config('ambition.contact.support_email') }}</a>.</p>
@endsection
