{{-- Wording copied as is from the live site (ambitionhost.in/terms.php). Brand and emails come from config. --}}
@extends('layouts.document', ['title' => 'Terms of Service', 'description' => 'The terms for using '.config('ambition.brand').' hosting, domains and VPS: your account, payments and billing, allowed content, backups and refunds.', 'updated' => '1 January 2027', 'art' => ['icon' => 'file-text', 'tone' => 'var(--color-cobalt)', 'points' => ['User agreement', 'Payments & billing', 'Prohibited content', 'Data & backups', 'Refund eligibility'], 'stamp' => '18+ to register', 'stampIcon' => 'user-check', 'note' => 'Read before you buy', 'noteIcon' => 'book-open-check'], 'intro' => 'Our commitment to transparency and fairness. Please read these terms carefully before using our services.'])

@php $brand = config('ambition.brand'); @endphp

@section('document')
<h2>Agreement Overview</h2>
<p>These Terms of Service Agreement are an agreement between {{ $brand }} and you. This agreement sets in place the terms and conditions for the use of any products and services set forth by {{ $brand }}. Please read carefully to ensure you understand our terms before purchasing any of our products or services.</p>
<p>Along with Terms of Service, the following general policies apply to all our Services:</p>
<ul>
    <li><a href="{{ route('legal.privacy') }}">Privacy Policy</a></li>
    <li><a href="{{ route('legal.refund') }}">Refund Policy</a></li>
</ul>

<h2>General Terms</h2>
<p>We make no representation that the domain name you wish to register is capable of being registered by or for you or that it will be registered in your name. You should not assume registration of your requested domain name(s) until you have been notified that it has been registered.</p>
<p>The registration and use of your domain names are subject to the terms and conditions of use applied by the relevant naming authority; ICANN in the case of .COM/.NET/.ORG and other regional domain authorities for the various country-specific domains. You shall ensure that you are aware of those terms and conditions and that you comply with them. You shall have no right to bring any claim against us in respect of refusal to register a domain name. Any administration charge paid by you to us shall be non-refundable in spite of refusal by the naming authority to register your desired name.</p>
<p>We shall have no liability in respect of the use by you of any domain name; any dispute between you and any other person must be resolved between the parties concerned in such dispute. If any such dispute arises, we shall be entitled, at our discretion and without giving any reason, to withhold, suspend or cancel the domain name. We shall also be entitled to make representations to the relevant naming authority but will not be obliged to take part in any such dispute.</p>
<p>We shall not release any domain to another provider unless full payment for that domain has been received by us. All charges payable by you for the Services shall be in accordance with the scale of charges and rates published from time to time by us on our web site and shall be due and payable in advance of our service provision.</p>
<p>Without prejudice to our other rights and remedies under this Agreement, if any sum payable is not paid on or before the due date, we shall be entitled to suspend the services provided to you.</p>
<p>You shall indemnify us and keep us indemnified and hold us harmless from and against any breach by you of these terms of business and any claim brought against us by a third party resulting from the provision of Services by us to you and your use of the Services.</p>
<p>If you fail to pay any sums due to us as they become due, we may suspend the Services and/or terminate this Agreement forthwith without notice to you.</p>
<p>If you break any of these terms and conditions and you fail to correct the breach within seven (7) days following written notice from us specifying the breach, we may terminate this Agreement forthwith.</p>
<p>If you are a company and you go into insolvent liquidation or suffer the appointment of an administrator or administrative receiver or enter into a voluntary arrangement with your creditors, we shall be entitled to terminate this Agreement forthwith.</p>
<p>On termination of this Agreement or suspension of the Services, we shall be entitled immediately to block your Web Site and to remove all data located on it. We shall be entitled to delete all such data but we may, at our discretion, hold such data for such period as we may decide to allow you to collect it at your expense, subject to payment in full of any amounts withstanding and payable to us.</p>
<p>{{ $brand }} is not responsible for any damages your business may suffer. {{ $brand }} does not make implied or written warranties for any of our services. {{ $brand }} denies any warranty or merchantability for a specific purpose. This includes loss of data resulting from delays, non-deliveries, wrong delivery, and any and all service interruptions caused by {{ $brand }}.</p>

<h2>Account Eligibility</h2>
<p>By registering for and using our services, you represent that you are at least 18 years of age. The Services are intended for use by users who are 18 years and older. Any registration, use of, or access to our services by anyone under 18 is a violation of this Agreement. If you use our services on behalf of another party, you agree that you are authorized to bind such other party to this Agreement and to act on such other party&apos;s behalf with respect to any actions you take in connection with the services.</p>
<p>Multiple Accounts for the same client are not allowed. If we found this, we can terminate your accounts without notice. It is your responsibility to provide accurate, complete, and current customer information on registration forms. The email address that you use to sign up must be different from the domain that you are signing up with.</p>
<p>If there is a reason for us to contact you, we will contact you using this email address. You agree to be fully responsible for all use of your account and for any actions that take place through your account. It is your responsibility to maintain the security of your account.</p>
<p>Any dedicated IP order is subject to IP justification. IP justification policies may change to comply with the Indian Registry for Internet Names and Numbers (IRINN), American Registry for Internet Numbers (ARIN), and Réseaux IP Européens Network Coordination Centre (RIPE). You agree that changing the main domain on an account will incur a fee of $10 for each time the main domain is changed.</p>

<h2>Website Migrations</h2>
<p>Our website migration service is provided as a courtesy. Our team will make every effort to help move your website to us, but we do not make any guarantees regarding the availability, possibility, or time required to transfer an account.</p>

<h2>User Content</h2>
<p>You may be able to upload, store, publish, display, and distribute information, text, photos, videos, and other content on or through our services (collectively referred to as, &quot;User Content&quot;). User Content includes any content posted by you or by users of any of your websites hosted by us. You are solely responsible for ensuring that User Content complies with this agreement.</p>
<p>{{ $brand }} exercises no control over and accepts no responsibility for, User Content or the content of any information passing through {{ $brand }} computers, networks, or points of presence. {{ $brand }} does not monitor User Content.</p>
<p>You agree and acknowledge that {{ $brand }} may take corrective action in {{ $brand }}&apos;s sole discretion, including without limitation removal of all or a portion of the User Content or User Websites, and suspend or terminate all Services without refund if you violate the terms of this Agreement. You hereby agree that {{ $brand }} will have no liability due to the corrective action that {{ $brand }} may take.</p>

<h2>Account Security and {{ $brand }} Systems</h2>
<p>It is your responsibility to ensure that scripts and programs installed under your account are secure and that permissions of directories and files are set properly, regardless of the installation method. Users are ultimately responsible for all actions taken under their account, including the compromise of credentials such as username and password.</p>
<p>The services, including all related equipment, networks, and network devices are provided only for authorized customer use. {{ $brand }} may, but is not obligated to, monitor our systems to ensure that use is authorized, to facilitate protection against unauthorized access, to verify security procedures, survivability, and operational security.</p>
<p>During monitoring, information may be examined, recorded, or copied and used for authorized purposes. By using our services, you consent to monitoring of network services for these purposes. Any account found connecting to a third party network or system without authorization from the third party is subject to suspension.</p>
<p>This includes but is not limited to denial of service attacks, brute force attacks, email spam, and webspam. Any account which causes us to receive an abuse report may be suspended or terminated. If you do not remove malicious content after being notified, we reserve the right to leave access to services disabled. We reserve the right to impose fees for verified abuse.</p>
<p>Payment must be made for the abuse of services prior to account re-activation. We reserve the right to deviate from our abuse schedule as we see fit.</p>
<h3>Abuse Fee Schedule</h3>
<ol>
    <li>First notice: No charge. (Service will be suspended if not entertained in 12 hours)</li>
    <li>Second notice: $5 penalty.</li>
    <li>Third notice: Account Termination.</li>
</ol>

<h2>Service Cancellation</h2>
<p>A Product or Service can be canceled either by the customer or {{ $brand }}. No third-party service, entity, or jurisdiction can request nor achieve service cancellation on a client&apos;s behalf.</p>
<h3>Service Cancellation by the Customer</h3>
<p>For a Product or a Service to be canceled by our customers, a proper cancellation request must be submitted. To submit a Cancellation Request the customer must use either the cancellation option from within the Client Dashboard or the customer should submit a Cancellation ticket explaining the reason for the cancellation in our Billing Department.</p>
<p>The customer agrees and acknowledges that there are exactly two types of service cancellation depending on the period chosen by the customer in their Cancellation Request:</p>
<p>The customer acknowledges and agrees that {{ $brand }} will not keep a copy of the Shared/Cloud Web Hosting account after the cancellation request becomes active and the Product or Service is canceled. That includes the whole Shared Web Hosting account as well as any backups generated for the same to be restored.</p>
<p>For VPS or Dedicated Server services, the data will be kept for no more than 24 hours after the cancellation of service becomes effective. After that period the whole server will be removed meaning that all data hosted on the same will be permanently deleted with no option for the same to be restored.</p>
<p>{{ $brand }} cannot be held responsible for any data loss due to Service suspension or termination. It is the customer&apos;s sole responsibility to keep the data of their Web Hosting accounts fully backed up remotely for any loss of data to be avoided.</p>
<h3>Service Cancellation by {{ $brand }}</h3>
<p>The customer agrees and acknowledges that any Product or Service offered by {{ $brand }} can be canceled anytime by {{ $brand }} with or without reason. Canceled by {{ $brand }} services are not subject to partial or full refund nor is {{ $brand }} obligated to give any prior notice to the customer. {{ $brand }} will not be held responsible for any loss of data in case the service is canceled by us.</p>
<p>The customer agrees that the reason for the cancellation of service by {{ $brand }} can be but is not limited to: Violation of {{ $brand }} Terms of Service. Involvement of the Web Hosting account in illegal or forbidden by the {{ $brand }} Terms of Use activities. If such a reason arises, {{ $brand }} will act according to the severity of the violation. In most cases, we will try to resolve it first before committing to the complete termination of service.</p>
<p>This means that we will open a Support Case with a complete description of the violated terms and give our customers respectful time to resolve the outstanding case:</p>
<ul>
    <li><strong>7 days</strong>: For Shared Web Hosting products</li>
    <li><strong>3 days</strong>: For VPS and Dedicated Servers</li>
</ul>
<p>The period starts immediately after a case is being opened in our ticketing system. The customer is solely responsible for being aware of the case as well as for resolving the case according to the provided time frame.</p>
<p>Immediately after the cancellation takes place {{ $brand }} will provide a backup archive to the customer containing all customer data hosted on the canceled/terminated service. The backup archive will be available for 7 calendar days after the same is made available for download. It is the customer&apos;s responsibility to ensure that the backup archive is being downloaded completely within the timeframe given by {{ $brand }} .Backup service is not available for cheap or unlimited hosting plans.</p>
<p>In case the reason for the cancellation of service by {{ $brand }} is different than a Terms of Service violation by the customer, {{ $brand }} will issue a prorated partial refund for the remaining months of service the Web Hosting product or service has been prepaid for. The amount of the refund is calculated on the following basis: the full prepaid amount minus the remaining months of service multiplied by the price per month of the canceled service.</p>
<p>{{ $brand }} will provide a few options for the customer to choose from when it comes to receiving a refund. In case PayPal is being used as a payment method, the refunded amount will be automatically sent to our customer&apos;s PayPal account.</p>

<h2>HIPAA Disclaimer</h2>
<p>We are not HIPAA compliant. Customers requiring secure storage of &quot;protected health information&quot; as defined under the federal Health Insurance Portability and Accountability Act (HIPAA) are expressly prohibited from using the services for such purposes.</p>

<h2>Billing and Payment Information</h2>
<p>It is your responsibility to ensure that your payment information is up to date and that all invoices are paid on time. You agree to pay for the services in advance of the time period during which such services are provided. Subject to applicable laws, rules, and regulations, payments received will be applied to the oldest outstanding invoice in your billing account first.</p>
<p>All invoices must be paid within 2 days of the service due date. Any invoice that is outstanding for more than 2 days may result in the suspension of your service..</p>
<p>Our services (domain, hosting &amp; email) may increase based on the inflation rate and maintenance costs associated with our infrastructure. The increase may be up to 30% every year.</p>
<p>Access to the account will not be restored until payment has been received. We reserve the right to charge a 10% late fee in addition to the invoice. It is a violation of this Agreement for you to misuse or fraudulently use credit cards, charge cards, electronic funds transfers, electronic checks, payment methods, or identities.</p>
<p>We may report misuse or fraudulent use to governmental and law enforcement authorities, credit reporting services, financial institutions, and credit card companies. Renewal invoices are not generated automatically. We send expiry reminders by email; to renew, customers renew the service from the client area or contact the support team or sales team.</p>
<p>If you don&apos;t pay the invoice after 7 days of the due date, your service will be terminated and all data will be deleted. You may dispute an invoice with {{ $brand }} prior to its due date. If you have any questions about a charge on your account, you may reach out to the billing department for assistance. Opening a dispute with your credit card company or initiating a chargeback is a violation of this agreement, and may incur an additional $75 chargeback fee.</p>

<h2>Refund Eligibility</h2>
<p>Refunds are available only for Shared (Premium &amp; Unlimited) and Cloud Hosting, for new customers only, as set out in our Refund Policy. VPS, Windows RDP, Residential VPS, Agency Hosting and domains are non-refundable once active.</p>
<ul>
    <li><strong>New customers</strong>: report the issue to our support team within 30 days of your first purchase. If we confirm it and are unable to resolve it within 72 hours of receiving your report, you are eligible for a refund.</li>
    <li>If there is no issue from our end, a refund request is not accepted.</li>
    <li>Abuse or misuse has not occurred on your service (see Account Security and {{ $brand }} Systems, CPU, Bandwidth, and Disk Usage).</li>
    <li>You have not initiated a dispute or chargeback.</li>
    <li>The refund applies only to yearly plans (the base hosting fee). Monthly, 3-month and 6-month plans are not refundable.</li>
    <li>You have not taken the free domain that comes with your yearly plan. Once the free domain is taken, the hosting plan is not refundable.</li>
</ul>
<p>Any violations of this agreement will waive your right to a refund.</p>

<h2>Refund Policy</h2>
<p>All refunds are at the sole discretion of {{ $brand }}, including fees associated with primary services, additional features, and any setup fees previously assessed. Refund process can take 5-7 days to be fully processed in your account.</p>

<h2>Condition On Domain Registration, Renewal, Transfer &amp; Management</h2>
<ol>
    <li value="1">Sometimes domain price varies according to internal system policy.</li>
    <li value="2">The above pricing is not valid on a premium domain. (Premium domains are short domains, often made up of just one word or 3-5 letters. They are also known as &quot;aftermarket&quot; or &quot;pre-registered&quot; domains. Most premium domains have a .com extension, but many end with .org, .net, .biz, etc.)</li>
    <li value="3">Once you register a domain or transfer it to another registrar, the domain will be locked for 60 days. During this period the domain cannot be transferred. It is part of the transfer policy from ICANN and applies to all registrars.</li>
    <li value="4">Once you register a domain or transfer it to {{ $brand }}, it cannot be replaced and you cannot request a refund for any domain service. Before making any domain payment, think twice about the domain name. (Fix domain name &amp; then make payment).</li>
    <li value="5">DNS Management: Currently, you can only change the name server at our site. For any other DNS configuration or connections, please contact our support. For more DNS configuration, we recommend using Cloudflare for free.</li>
    <li value="6">After the domain expiry, auth and domain unlocking is not available. You need to renew your domain with us, then you can transfer away.</li>
    <li value="7">The domain may not show in your account once it&apos;s expired as they went for a deletion process from the registry.</li>
    <li value="8">Once your domain expires, we are not responsible for your domain, however, we can try to attempt to renew the domain once we receive your payment.</li>
    <li value="9">Redemption or grace fee may be applied once the domain expires. Redemption or grace fee can be between ₹8,000 to ₹30,000 based on registrar to registrar.</li>
    <li value="11">Our domain management tool is in beta version. Sometimes it may give you errors. If it puts your site on hold or if any other issues arise, please contact us and we will try our best to solve the issue but do not give a guarantee for the solution.</li>
    <li value="12">We are not an ICANN accredited registrar. We are using a reseller panel, API, and other tools to manage domains from multiple registrars.</li>
    <li value="13">Real-time domain registration features are not available. Once we accept your order, normal domain activation time can be up to 48 hours, sometimes it will take even more.</li>
    <li value="14">Due to the unavailability of real-time domain registration, the domain can be ordered by multiple users and can be activated in multiple accounts, but final ownership will be given to the first user only who makes the first payment in our system. The first paid user can claim the domain anytime with us under the domain validity.</li>
    <li value="15">If multiple users make a payment for the same domain at the same time, then this case will go under ownership disputes.</li>
    <li value="16">Ownership Disputes: In the case of ownership disputes, we will make a group discussion. If users decide and agree on who will be the final owner, then it will be good, otherwise the domain will be deleted. No one can claim ownership with {{ $brand }}.</li>
    <li value="17">Domain can be deleted anytime if we find that it violates our terms of service or if we receive any kind of wrong activity report.</li>
    <li value="18">Country TLDs require extra eligibility criteria and documents according to their respective registry and government bodies. If you don&apos;t provide us with such documents &amp; information, your domain will be suspended anytime.</li>
    <li value="19">Free domains (.IN or .COM, as shown on the plan) come with the selected yearly plans only: one new registration per plan, free for the first year. Your domain will be free with your hosting plan. If you don&apos;t renew your hosting plan, then you need to renew your domain separately or you can transfer your domain anywhere.</li>
    <li value="20">Our domain search system is still in beta version and is not able to detect the price of premium domains. If any premium domain has been ordered, it will be canceled.</li>
    <li value="21">Domain can be canceled/held anytime with or without notice. As we are not a registrar and not able to control the domain fully, the domain can be canceled and deleted anytime. In this situation, we will offer you an alternative solution for free — we will give you a similar domain name and other TLDs for free.</li>
    <li value="22">The promotional price and promo code are valid on new domain registration only. If you use it on renewal or transfer orders, your order will be canceled and refunded.</li>
</ol>

<h2>Prohibited Uses</h2>
<p>The following uses are prohibited.</p>
<ul>
    <li>Using our services to infringe upon copyrighted material. If you believe your copyrighted content has been infringed upon, please contact <a href="mailto:{{ config('ambition.contact.support_email') }}">{{ config('ambition.contact.support_email') }}</a>.</li>
    <li>Using our services to host child pornography.</li>
    <li>Using our services to harm other networks or computers in any way, including but not limited to Denial of Service attacks, brute force attacks, et cetera.</li>
    <li>Using our services to send bulk amounts of email (defined as more than 1,000 emails per day), including but not limited to spam, spamming, or bulk mailing. If you plan on sending bulk mail, obtain permission first. Those who breach this section of the agreement will be referred to SpamHaus.</li>
</ul>

<h2>Prohibited Materials</h2>
<p>The following is a list of materials that are prohibited at all times on our servers:</p>
<ul class="sm:columns-2 sm:gap-10">
    <li>Topsites</li>
    <li>IRC Scripts and Bots</li>
    <li>IRCD (IRC servers)</li>
    <li>Proxy Scripts, Anonymizers (includes Shadowsocks)</li>
    <li>Image Hosting Scripts (similar to Photobucket or Tinypic)</li>
    <li>AutoSurf, PTC, PTS, PPC sites</li>
    <li>IP Scanners</li>
    <li>Bruteforce Programs, Scripts, and Applications</li>
    <li>Mail Bombers and Spam Scripts</li>
    <li>Banner Ad services (commercial banner ad rotation)</li>
    <li>File Dump and Mirror Scripts (similar to Rapidshare)</li>
    <li>Commercial Audio Streaming (more than one or two streams)</li>
    <li>Escrow and Bank Debentures</li>
    <li>High Yield Interest Programs (HYIP) or Related Sites</li>
    <li>Investment Sites (FOREX, E-Gold Exchange, Second Life or Linden Exchange, Ponzi, MLM, Pyramid Scheme)</li>
    <li>Sale or distribution of any controlled substance without prior proof of appropriate permit(s)</li>
    <li>Prime Banks Programs</li>
    <li>Lottery, Gambling Sites</li>
    <li>MUDs, RPGs, PBBGs</li>
    <li>Hacker focused sites, archives, programs</li>
    <li>Sites promoting illegal activities</li>
    <li>Forums and/or websites that distribute or link to warez, pirated, illegal content</li>
    <li>Bank Debentures, Bank Debenture Trading Programs</li>
    <li>Fraudulent Sites (including, but not limited to sites listed at aa419.org and escrow-fraud.com)</li>
    <li>Mailer Pro</li>
    <li>Push button mail scripts (permission required)</li>
    <li>Broadcast or Streaming of Live Sporting Events (UFC, NASCAR, FIFA, NFL, MLB, NBA, WWE, WWF, etc)</li>
    <li>Tell A Friend Scripts</li>
    <li>Anonymous or Bulk SMS Gateways</li>
    <li>Bitcoin or Any Virtual Currency Miners</li>
    <li>PayDay Loan Sites (including any site related to PayDay loans, PayDay loan affiliate programs, etc)</li>
</ul>
<h3>Downloadable File &amp; Storage Limits (Shared &amp; Cloud Hosting)</h3>
<ul>
    <li><strong>10 GB</strong>: Music, video or other multimedia files</li>
    <li><strong>10 GB</strong>: Archive and disk image files</li>
    <li><strong>10 GB</strong>: Databases and database dumps including .sql files</li>
    <li><strong>10 GB</strong>: Executable files and compiled programs</li>
    <li>File hosting is not permitted.</li>
    <li>Our Shared and Cloud Hosting Packages cannot be used for backup purposes.</li>
    <li>If your hosting account storage increases by more than 20GB, we can migrate your account to other servers with us, where we can fulfill your requirements.</li>
</ul>
<p>Under its sole discretion, {{ $brand }} reserves the right to determine any kind of unfair or inappropriate usage of any content which may result in immediate account suspension.</p>

<h2>Cancellation</h2>
<p>{{ $brand }} reserves the right to terminate service at any time. If an account is terminated for a policy violation there will be no refund. Customers can cancel service pursuant to the terms of their contract by email or through the portal. Only authorized contacts or individuals can cancel an account.</p>
<p>Unless the client specifies a termination date, accounts will be terminated upon notice. Unless otherwise specified in the terms of Client&apos;s contract and for all month-to-month services, cancellation notice must be received at least 7 days prior to scheduled service renewal date; furthermore, if service is canceled with less than 7 days remaining before scheduled service renewal, the service will renew for 1 additional month automatically.</p>
<p>Cancellation requests must be submitted via the {{ $brand }} client area by selecting &quot;Request Service Cancellation&quot; from the left navigation and submitting the cancellation form for the services being discontinued. Refund policies above strictly apply to all canceled accounts. If an account is canceled due to non-payment, {{ $brand }} reserves the right to delete contents without notice and re-provision the server.</p>

<h2>CPU, Bandwidth, and Disk Usage</h2>
<p>All use of hosting space provided by {{ $brand }} is subject to the terms of this agreement and the <a href="{{ route('legal.aup') }}">Acceptable Use Policy</a>.</p>
<p>Shared and premium hosting space may be used only for web files, active email, and content of user websites. Space may not be used for storage, including offsite storage of electronic files, email, or FTP hosting. We will review and notify you in the event of excessive CPU or disk usage. Excessive CPU usage is defined as such usage that significantly impacts other users&apos; ability to use their services.</p>
<p>Dedicated and VPS usage is limited by the resources allocated to the specific plan or server that has been purchased. Bandwidth usage is actively monitored.</p>

<h2>Uptime Guarantee</h2>
<p><strong>100% Uptime Guarantee</strong>: For shared and premium servers. Does not apply to planned maintenance or acts of God.</p>
<p>If your shared or premium server has a physical downtime that falls short of our 100% uptime guarantee, you may receive 1 month of credit on your account. This uptime guarantee does not apply to planned maintenance or acts of God.</p>
<p>Server uptime is defined as the reported uptime from the operating system and the webserver which may differ from the uptime reported by other services. To request an uptime credit, please open a ticket with our Billing department.</p>
<p>Please note that uptime guarantee requests must be submitted within 7 days of the actual downtime. Uptime guarantees for dedicated servers include only network uptime. Events including but not limited to failure of a part, a DDoS attack, or an act of God are exempt from the uptime guarantee.</p>

<h2>Backups and Data Loss</h2>
<p>Your use of our services is at your sole risk. Our backup service runs daily and saves backups. Only one week of backups is kept at a time. This service is provided as a courtesy and may be modified or terminated at our sole discretion. We make no guarantees about the availability of these backups.Backup service is not available for cheap or unlimited hosting plans. Once your hosting package expires, we are not able to provide these backups. In this situation, action is required from your end: renewal. After this, you can download the backup yourself.</p>

<h2>Limitation of Liability</h2>
<p>In no event will {{ $brand }}, its directors, employees, or agents be liable to you or any person for any direct, consequential, incidental, special, or punitive damages, including for any lost profits or lost data arising from your use of the services, or any user content, user websites, or any other materials accessed or downloaded through the services, even if {{ $brand }} is aware of the possibility of such damages.</p>

<h2>Affiliates Terms</h2>
<p>Affiliate Program is available for domains, shared and cloud hosting only. Affiliate Account must be approved by our team manually, otherwise, the payout will be declined. We will share up to 50% commission with you on shared and cloud hosting. Hosting Sales can be tracked by both promo codes and links.</p>
<p>Domain Sales can only be tracked by Promo code. In our system, Promocode is the primary thing, so if any user uses the Promocode then the affiliate commission will belong to the owner of that Promocode. Contact support to get this.</p>
<p>The payout for hosting sales will be given after 30 days of sale. The payout for domain sales will be given on the 1st of every month. You can take the payout in Paytm, PayPal, UPI, Bank Transfer.</p>

<h2>Indemnification</h2>
<p>You agree to indemnify, defend, and hold harmless {{ $brand }}, our affiliates, and our respective officers, directors, employees, and agents. The terms of this section shall survive any termination of this agreement.</p>
<h3>Key Highlights</h3>
<p><strong>User Agreement</strong>: By using our service, you agree to these terms. You must be 18+ to register.</p>
<p><strong>Payments &amp; Billing</strong>: Services are billed in advance. Late payment may lead to suspension.</p>
<p><strong>Prohibited Content</strong>: Illegal content, spamming tools, and high-risk financial schemes are not allowed.</p>
<p><strong>Data &amp; Backups</strong>: You are responsible for your data. Our backups are a courtesy, not a guarantee.</p>
<p><strong>Refunds</strong>: Shared &amp; Cloud Hosting yearly plans only, for new customers: issues reported within 30 days of the first purchase that we cannot resolve within 72 hours. No refund once the free domain of the plan is taken.</p>
@endsection
