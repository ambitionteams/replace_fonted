@extends('layouts.document', [
    'title' => 'About '.config('ambition.brand'),
    'intro' => 'We run fast, secure hosting from India for businesses that want a host they can actually talk to.',
    'cta' => 'about',
    'description' => config('ambition.brand').' is an Indian web hosting company serving 5,000+ websites from an Indian data center.',
])

@section('document')
<h2>Why we started</h2>
<p>Too many Indian businesses host their websites on servers on the other side of the world, pay in dollars, and wait days for support in a different time zone. We built {{ config('ambition.brand') }} to fix that: servers in India, prices in rupees, GST invoices, and engineers who answer.</p>

<h2>What we believe</h2>
<ul>
    <li><strong>Speed is a feature.</strong> Every plan runs on LiteSpeed and NVMe storage, because a fast site sells more.</li>
    <li><strong>Security is included, not upsold.</strong> Imunify360 protection and free SSL come with every hosting plan.</li>
    <li><strong>Prices should be honest.</strong> Renewal prices are shown next to the first-term price on every plan.</li>
    <li><strong>Support is people.</strong> Our support team is in India and works in your time zone.</li>
</ul>

<h2>Today</h2>
<p>More than {{ config('ambition.trust.clients') }} clients run websites, stores, apps and AI workloads on {{ config('ambition.brand') }}, from first-time bloggers to agencies managing hundreds of sites.</p>
<p>Want to work with us or have a question? <a href="{{ route('contact') }}">Get in touch</a>.</p>
@endsection
