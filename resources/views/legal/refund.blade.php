{{-- Wording copied as is from the live site (ambitionhost.in/refund.php). Brand and emails come from config. --}}
@extends('layouts.document', ['title' => 'Refund & Cancellation Policy', 'description' => 'Our 30-day money-back guarantee on shared and cloud hosting, the services that are non-refundable, and how to cancel a service before it renews.', 'art' => ['title' => 'Refund policy', 'icon' => 'rotate-ccw', 'tone' => 'var(--color-emerald-strong)', 'points' => ['30-day guarantee', 'Eligibility is key', 'Non-refundable items', 'Cancellation requests', 'Processing time'], 'stamp' => '30-day money-back', 'stampIcon' => 'badge-check', 'note' => 'Refunds in 5-7 business days', 'noteIcon' => 'clock'], 'intro' => 'Our policy on refunds, cancellations, and our 30-day money-back guarantee.'])

@php $brand = config('ambition.brand'); @endphp

@section('document')
<p>At {{ $brand }}, we are committed to customer satisfaction. We have crafted a straightforward and fair refund and cancellation policy to ensure you have confidence in our services. Please review the terms below carefully.</p>

<h2>30-Day Money-Back Guarantee</h2>
<p>We proudly offer a 30-day money-back guarantee for our Shared (Premium &amp; Unlimited) Hosting and Cloud Hosting accounts. This allows you to try our services risk-free. To qualify for a refund under this guarantee, you must meet all of the following conditions:</p>
<ul>
    <li>You must be a new customer and have not previously held an account with {{ $brand }}.</li>
    <li>Your account must not have been suspended or terminated for violating our Terms of Service.</li>
    <li>You must not have initiated a chargeback or dispute with your payment provider.</li>
    <li>7-Day Refund on Shared/Cloud Hosting (After 1 Free Support Resolution Attempt; Domains &amp; VPS Non-Refundable).</li>
    <li>The guarantee applies only to the base hosting fee for yearly billing cycles.</li>
</ul>
<p>Violating any part of our Terms of Service will automatically waive your right to a refund under this guarantee.</p>

<h2>General Refund Policy</h2>
<p>All refunds, including those outside the 30-day guarantee, are granted at the sole discretion of {{ $brand }}. This includes fees associated with primary services, additional features, and any setup fees. Once a refund is approved, it may take 5-7 business days to be fully processed and appear in your account.</p>

<h2>Non-Refundable Services</h2>
<p>Please note that not all services are eligible for a refund. The following items are strictly non-refundable:</p>
<ul>
    <li><strong>VPS &amp; Agency Hosting</strong>: All services related to Virtual Private Servers (VPS) and Agency Hosting, including any associated add-ons, are strictly non-refundable.</li>
    <li><strong>Domain Name Registrations &amp; Renewals</strong>: Once a domain is registered, transferred, or renewed, the fee is non-refundable. Please double-check your domain name for typos before completing your purchase.</li>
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
<p><strong>30-Day Guarantee</strong>: Applies to Shared &amp; Cloud Hosting for new customers within 30 days.</p>
<p><strong>Eligibility is Key</strong>: The money-back guarantee has specific conditions. Please read them carefully.</p>
<p><strong>Non-Refundable Items</strong>: VPS, Agency Hosting, domains, and other one-time fees are not eligible for refunds.</p>
<p><strong>Cancellation Requests</strong>: Submit cancellation requests from your client area 7 days before renewal.</p>
<p><strong>Processing Time</strong>: Approved refunds may take 5-7 business days to process.</p>
@endsection
