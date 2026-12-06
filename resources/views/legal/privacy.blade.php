{{-- DRAFT: have a lawyer review before launch (DPDP Act 2023). --}}
@extends('layouts.document', ['title' => 'Privacy policy', 'updated' => '6 December 2026', 'intro' => 'What personal data we collect, why, and the choices you have.'])

@section('document')
<h2>What we collect</h2>
<ul>
    <li><strong>Account and billing data:</strong> name, email, phone, billing address, GSTIN and order history.</li>
    <li><strong>Payment data:</strong> processed by our payment partners. We do not store full card numbers or UPI PINs.</li>
    <li><strong>Technical data:</strong> IP addresses, browser details and logs needed to run and secure our services.</li>
    <li><strong>Domain registration data:</strong> contact details that registries require for domain ownership.</li>
</ul>

<h2>Why we use it</h2>
<p>To provide and bill for your services, issue GST invoices, keep our network secure, answer support requests, meet legal obligations, and with your consent, send product updates. You can unsubscribe from marketing emails at any time.</p>

<h2>Where it is stored</h2>
<p>Customer data and hosted content are stored on servers in India. Some partners, such as payment gateways and domain registries, may process data in other countries under appropriate safeguards.</p>

<h2>How long we keep it</h2>
<p>We keep account data while your account is active, and billing records for as long as Indian tax law requires. Hosted content is deleted after a service is terminated.</p>

<h2>Your rights</h2>
<p>Under the Digital Personal Data Protection Act, 2023, you can ask to access, correct or erase your personal data, and to withdraw consent. Email <a href="mailto:{{ config('ambition.contact.support_email') }}">{{ config('ambition.contact.support_email') }}</a> and we'll respond within 30 days.</p>

<h2>Cookies</h2>
<p>We use essential cookies to keep you logged in, remember your cart and your currency choice. We do not sell personal data.</p>
@endsection
