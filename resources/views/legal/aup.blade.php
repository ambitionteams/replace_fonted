{{-- DRAFT: have a lawyer review before launch. --}}
@extends('layouts.document', ['title' => 'Acceptable use policy', 'description' => 'What is not allowed on '.config('ambition.brand').' services: illegal content, phishing, spam, malware and anything that harms the shared servers or other customers.', 'art' => ['title' => 'Acceptable use', 'icon' => 'scale', 'tone' => 'var(--color-rose)', 'points' => ['Nothing illegal', 'No phishing or malware', 'No bulk email', 'No attacks on other systems', 'Fair use of resources'], 'stamp' => 'Safe network', 'stampIcon' => 'shield', 'note' => 'Report abuse by email', 'noteIcon' => 'flag'], 'updated' => '6 December 2026', 'intro' => 'What you may not use '.config('ambition.brand').' services for. It keeps our network fast and safe for everyone.'])

@section('document')
<h2>Not allowed</h2>
<ul>
    <li>Anything illegal under Indian law, including content that infringes copyright or trademarks.</li>
    <li>Phishing, malware, botnets, or hosting stolen credentials or data.</li>
    <li>Unsolicited bulk email, or sending email from purchased lists.</li>
    <li>Attacks on other systems, including port scanning, brute-forcing and denial-of-service.</li>
    <li>Cryptocurrency mining on shared, WordPress, cloud or reseller plans.</li>
    <li>Child sexual abuse material, which we report to the authorities.</li>
</ul>

<h2>Fair use of resources</h2>
<p>"Unmetered" bandwidth and "unlimited" features are for normal website use. If an account uses enough CPU, memory or I/O to affect other customers, we'll contact you to reduce usage or move to a suitable plan.</p>

<h2>Enforcement</h2>
<p>We may suspend services that breach this policy, with notice where possible, and immediately where there is a risk to our network or the law requires it.</p>

<h2>Report abuse</h2>
<p>Email <a href="mailto:{{ config('ambition.contact.support_email') }}">{{ config('ambition.contact.support_email') }}</a> with the URL or IP address and evidence. We review every report.</p>
@endsection
