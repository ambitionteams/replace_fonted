{{-- Wording copied as is from the live site (ambitionhost.in/privacy.php). Brand and emails come from config. --}}
@extends('layouts.document', ['title' => 'Privacy Policy', 'description' => 'How '.config('ambition.brand').' collects, uses and protects your personal data, how we use cookies, and how you stay in control of your information.', 'art' => ['icon' => 'shield-check', 'tone' => 'var(--color-violet)', 'points' => ['Personal data', 'Data security', 'Cookie usage', 'No third-party spam', 'Your control'], 'stamp' => 'SSL encrypted', 'stampIcon' => 'lock', 'note' => 'We never sell your data', 'noteIcon' => 'eye-off'], 'intro' => 'Your privacy is our priority. This policy outlines how we handle your data.'])

@php $brand = config('ambition.brand'); @endphp

@section('document')
<p>This Privacy Policy describes how your personal information is collected, used, and shared when you visit or make a purchase from {{ $brand }}. This policy has been compiled to better serve those who are concerned with how their Personally Identifiable Information(PII) is being used online. PII, as used in privacy law and information security, is information that can be used on its own or with other information to identify, contact, or locate a single person. Please read our privacy policy carefully to get a clear understanding of how we collect, use, protect, or otherwise handle your PII.</p>

<h2>What personal information do we collect?</h2>
<p>When ordering or registering on our site, as appropriate, you may be asked to enter your name, email address, mailing address, phone number, or other details to help you with your experience.</p>

<h2>When do we collect information?</h2>
<p>We collect information from you when you place an order, register on our site, or enter information on our site.</p>

<h2>How do we use your information?</h2>
<p>We may use the information we collect from you in the following ways:</p>
<ul>
    <li>To personalize your experience and to allow us to deliver the type of content and product offerings in which you are most interested.</li>
    <li>To quickly and securely process your transactions.</li>
    <li>To send periodic emails regarding your order or other products and services.</li>
    <li>To administer a service such as registration, email, or support forums.</li>
</ul>

<h2>How do we protect your information?</h2>
<p>Our website is scanned on a regular basis for security holes and known vulnerabilities in order to make your visit to our site as safe as possible. We use regular Malware Scanning. Your personal information is contained behind secured networks and is only accessible by a limited number of persons who have special access rights to such systems and are required to keep the information confidential. In addition, all sensitive/credit information you supply is encrypted via Secure Socket Layer (SSL) technology.</p>
<p>We implement a variety of security measures when a user places an order to maintain the safety of your personal information. All transactions are processed through a gateway provider and are not stored or processed on our servers.</p>

<h2>Do we use cookies?</h2>
<p>You can choose to have your computer warn you each time a cookie is being sent, or you can choose to turn off all cookies. You do this through your browser settings. Each browser is a little different, so look at your browser Help menu to learn the correct way to modify your cookies. If you disable cookies, some features may be disabled and some of our services may not function properly.</p>
<ul>
    <li>Help remember and process the items in your shopping cart.</li>
    <li>Understand and save your preferences for future visits.</li>
    <li>Compile aggregate data about site traffic and site interactions to offer better site experiences and tools in the future.</li>
</ul>

<h2>Log Files &amp; Analytics</h2>
<p>As is true of most websites, we gather certain information automatically and store it in log files. This information includes internet protocol (IP) addresses, browser type, internet service provider (ISP), referring/exit pages, operating system, and date/time stamp. We use this information, which does not identify individual users, to analyze trends, to administer the site, to track users&apos; movements around the site, and to gather demographic information about our user base as a whole.</p>
<p>We may tie IP addresses to personally identifiable information to prevent and block abusers from using our services if they violate our terms of service. We may also use trusted third-party services that track non-personally identifiable information on our behalf to help us understand visitor statistics.</p>

<h2>Third-Party Disclosure</h2>
<p>We do not sell, trade, or otherwise transfer to outside parties your Personally Identifiable Information unless we provide users with advance notice. This does not include website hosting partners and other parties who assist us in operating our website, conducting our business, or serving our users, so long as those parties agree to keep this information confidential. We may also release information when its release is appropriate to comply with the law, enforce our site policies, or protect ours or others&apos; rights, property, or safety.</p>
<p>However, non-personally identifiable visitor information may be provided to other parties for marketing, advertising, or other uses.</p>

<h2>Third-Party Links</h2>
<p>Occasionally, at our discretion, we may include or offer third-party products or services on our website. These third-party sites have separate and independent privacy policies. We, therefore, have no responsibility or liability for the content and activities of these linked sites. Nonetheless, we seek to protect the integrity of our site and welcome any feedback about these sites.</p>

<h2>Internal Surveys</h2>
<p>Upon using our services, you may be requested to participate in our periodic internal surveys that are conducted by {{ $brand }} to determine your interests. These surveys are strictly voluntary. The data collected through these surveys will only be used to improve our products and services and will never be sold to any third parties.</p>

<h2>CAN-SPAM Act</h2>
<p>The CAN-SPAM Act sets the rules for commercial email. We collect your email address to send information, respond to inquiries, and/or other requests or questions, and to market to our mailing list. We comply with this act by providing clear information and an easy way to unsubscribe from our marketing emails. If at any time you would like to unsubscribe from receiving future emails, you can email us, and we will promptly remove you from ALL correspondence.</p>

<h2>Changes to this Privacy Policy</h2>
<p>We reserve the right to modify this privacy statement at any time, so please review it frequently. If we decide to change our privacy policy, we will post those changes to this privacy statement, the home page, and other places we deem appropriate so that you are aware of what information we collect, how we use it, and under what circumstances, if any, we disclose it.</p>
<h3>Our Privacy Promise</h3>
<p><strong>Personal Data</strong>: We only collect essential information needed to provide our services to you.</p>
<p><strong>Data Security</strong>: We use SSL encryption and secure networks to protect your information at all times.</p>
<p><strong>Cookie Usage</strong>: We use cookies to improve your site experience, not to track you invasively.</p>
<p><strong>No Third-Party Spam</strong>: We will never sell your data to third parties for marketing purposes.</p>
<p><strong>Your Control</strong>: You can unsubscribe from our marketing communications at any time.</p>
@endsection
