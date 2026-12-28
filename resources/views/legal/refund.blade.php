{{-- Two refund cases only (owner 2026-12-28): new customers 7 days, existing customers 30 days, Shared + Cloud. The rest is the live site's wording. --}}
@extends('layouts.document', ['title' => 'Refund & Cancellation Policy', 'description' => 'Refunds on shared and cloud hosting: 7 days for new and 30 days for existing customers, what is non-refundable, and how to cancel a service.', 'art' => ['title' => 'Refund policy', 'icon' => 'rotate-ccw', 'tone' => 'var(--color-emerald-strong)', 'points' => ['New customers: 7 days', 'Existing customers: 30 days', 'Non-refundable items', 'Cancellation requests', 'Processing time'], 'stamp' => 'Shared & Cloud hosting', 'stampIcon' => 'badge-check', 'note' => 'Refunds in 5-7 business days', 'noteIcon' => 'clock'], 'intro' => 'When we refund shared and cloud hosting, what is non-refundable, and how to cancel a service.'])

@php $brand = config('ambition.brand'); @endphp

@section('document')
<p>At {{ $brand }}, we are committed to customer satisfaction. We have crafted a straightforward and fair refund and cancellation policy to ensure you have confidence in our services. Please review the terms below carefully.</p>

<h2>Refunds on Shared &amp; Cloud Hosting</h2>
<p>We give refunds only for our Shared (Premium &amp; Unlimited) Hosting and Cloud Hosting accounts, in these two cases:</p>
<ul>
    <li><strong>New customers: 7 days.</strong> If you face an issue and you do not get help from our end, or the issue is not resolved, we refund you.</li>
    <li><strong>Existing customers: 30 days.</strong> If there is an issue from our end in the service we provided, and our team does not resolve it or does not contact you, we refund you.</li>
</ul>
<p><strong>If there is no issue from our end, a refund request is not accepted.</strong></p>
<p>To qualify for a refund, you must meet all of the following conditions:</p>
<ul>
    <li>Your account must not have been suspended or terminated for violating our Terms of Service.</li>
    <li>You must not have initiated a chargeback or dispute with your payment provider.</li>
    <li>Our support team must have had 1 free support resolution attempt.</li>
    <li>The refund applies only to yearly plans (the base hosting fee). Monthly, 3-month and 6-month plans are not refundable.</li>
</ul>
<p>Violating any part of our Terms of Service will automatically waive your right to a refund.</p>

<h2>General Refund Policy</h2>
<p>All refunds are granted at the sole discretion of {{ $brand }}. This includes fees associated with primary services, additional features, and any setup fees. Once a refund is approved, it may take 5-7 business days to be fully processed and appear in your account.</p>

<h2>Non-Refundable Services</h2>
<p>Please note that not all services are eligible for a refund. The following items are strictly non-refundable:</p>
<ul>
    <li><strong>VPS &amp; Agency Hosting</strong>: All services related to Virtual Private Servers (VPS) and Agency Hosting, including any associated add-ons, are strictly non-refundable once active.</li>
    <li><strong>Domain Name Registrations &amp; Renewals</strong>: Once a domain is active (registered, transferred, or renewed), the fee is non-refundable. Please double-check your domain name for typos before completing your purchase.</li>
    <li><strong>Setup Fees</strong>: Any one-time fees for account setup are non-refundable. Website migration to us is free.</li>
    <li><strong>Dedicated IP Addresses</strong>: The cost of a dedicated IP address is non-refundable.</li>
    <li><strong>Software Licenses</strong>: Any third-party software licenses (e.g., cPanel, LiteSpeed) are non-refundable.</li>
</ul>

<h2>Service Cancellation</h2>
<h3>Cancellation by Customer</h3>
<p>You may cancel your service at any time by submitting a cancellation request through your client area. To avoid being billed for the next period, you must submit your cancellation request at least 7 days before your service renewal date.</p>
<h3>Cancellation by {{ $brand }}</h3>
<p>{{ $brand }} reserves the right to suspend or terminate any account that violates our Terms of Service. In most cases, we will provide a notice period to allow you to rectify the issue. However, for severe violations, termination may be immediate and without a refund.</p>

<h2>Billing Disputes &amp; Chargebacks</h2>
<p>If you have any questions about a charge on your account, please contact our billing department for assistance. Initiating a chargeback or payment dispute with your credit card company or PayPal is a violation of our Terms of Service and will result in immediate account suspension and may incur an additional $75 chargeback fee.</p>
<h3>Key Points</h3>
<p><strong>New customers</strong>: 7 days on Shared &amp; Cloud Hosting, when you do not get help or the issue is not resolved.</p>
<p><strong>Existing customers</strong>: 30 days on Shared &amp; Cloud Hosting, when an issue from our end is not resolved or our team does not contact you. No issue from our end means no refund.</p>
<p><strong>Non-Refundable Items</strong>: VPS, Agency Hosting, domains, and other one-time fees are not eligible for refunds.</p>
<p><strong>Cancellation Requests</strong>: Submit cancellation requests from your client area 7 days before renewal.</p>
<p><strong>Processing Time</strong>: Approved refunds may take 5-7 business days to process.</p>
@endsection
