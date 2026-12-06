<?php

/*
| Brand, trust signals, contact details and page copy used across the site.
| Edit here, never inline in Blade. Prices are NOT here: see config/ambition_pricing.php / PricingService.
*/

return [
    'brand' => 'AmbitionHost',
    'domain' => 'ambitionhost.in',
    'legal_name' => env('AMBITION_LEGAL_NAME', 'AmbitionHost'),
    'address' => env('AMBITION_ADDRESS', 'India'),
    'gstin' => env('AMBITION_GSTIN', ''),

    'trust' => [
        'clients' => '5,000+',
        'websites' => '5,000+ active websites',
        'datacenter' => 'Indian Data Center',
        'stack' => 'LiteSpeed + NVMe',
        'security' => 'Imunify360',
        'uptime' => '99.9% uptime',
        'payments' => ['UPI', 'RuPay', 'Visa', 'Mastercard', 'NetBanking'],
    ],

    'contact' => [
        'sales_email' => env('AMBITION_SALES_EMAIL', 'sales@ambitionhost.in'),
        'support_email' => env('AMBITION_SUPPORT_EMAIL', 'support@ambitionhost.in'),
        'billing_email' => env('AMBITION_BILLING_EMAIL', 'billing@ambitionhost.in'),
        'abuse_email' => env('AMBITION_ABUSE_EMAIL', 'abuse@ambitionhost.in'),
        'phone' => env('AMBITION_PHONE', ''),
        'whatsapp' => env('AMBITION_WHATSAPP', ''),
        'hours' => 'Support tickets 24/7. Phone and chat 9 am to 9 pm IST, Monday to Saturday.',
    ],

    'domains' => [
        // Availability driver: 'rdap' (free, public registry lookups). A registrar
        // API driver (ResellerClub / Namecheap / etc.) plugs into the same interface.
        'availability_driver' => env('DOMAIN_AVAILABILITY_DRIVER', 'rdap'),
        'rdap_endpoint' => env('DOMAIN_RDAP_ENDPOINT', 'https://rdap.org/domain/'),
        'cache_seconds' => 600,
        'timeout' => 6,
        'hero_tlds' => ['in', 'com', 'co.in'],
        'categories' => ['popular' => 'Popular', 'india' => 'India', 'tech' => 'Tech & AI', 'new' => 'New & offers'],
    ],

    /*
    | Service status shown in the footer and on /status.
    | state: operational | degraded | outage | maintenance.
    | Phase 5: replace with live checks from the WHM servers / monitoring.
    */
    'status' => [
        'uptime_30d' => env('AMBITION_UPTIME_30D', '99.99%'),
        'services' => [
            'Web hosting (LiteSpeed)' => 'operational',
            'Cloud & VPS' => 'operational',
            'AI Hosting' => 'operational',
            'Business email' => 'operational',
            'DNS' => 'operational',
            'Network & data center' => 'operational',
            'Billing & client area' => 'operational',
        ],
    ],

    // Labels for plan spec keys (comparison tables and plan cards).
    'spec_labels' => [
        'websites' => 'Websites', 'storage' => 'Storage', 'bandwidth' => 'Bandwidth', 'email' => 'Email accounts',
        'databases' => 'Databases', 'backups' => 'Backups', 'visits' => 'Monthly visits', 'staging' => 'Staging site',
        'cpu' => 'CPU', 'ram' => 'Memory', 'ip' => 'IP addresses', 'models' => 'Model size', 'accounts' => 'Client accounts',
        'whm' => 'WHM access', 'aliases' => 'Aliases', 'webmail' => 'Webmail', 'validation' => 'Validation',
        'domains' => 'Covers', 'warranty' => 'Warranty',
    ],

    /*
    | Copy for the data-driven product pages (/shared-hosting, /vps-hosting, ...).
    | Keys match config('ambition_pricing.groups'). AI Hosting has its own bespoke page.
    */
    'products' => [
        'shared' => [
            'menu' => 'Websites, blogs and small business sites',
            'headline' => 'Fast shared hosting for Indian businesses.',
            'intro' => 'LiteSpeed web servers, NVMe storage and Imunify360 security in an Indian data center. cPanel included, free SSL on every site.',
            'included' => ['Free SSL on every domain', 'cPanel control panel', '1-click WordPress and 400+ apps', 'Imunify360 malware protection', 'LiteSpeed Cache', 'Free migration from your current host'],
            'faq' => [
                ['Can you move my site from another host?', 'Yes. Our team migrates websites, databases and email for free on every plan. Most moves finish within 24 hours.'],
                ['Is there a setup fee?', 'No. You pay the plan price shown and nothing else. GST is added at checkout for Indian customers.'],
                ['Can I upgrade later?', 'Yes, upgrade from the client area at any time. You only pay the difference for the rest of your billing period.'],
            ],
        ],
        'wordpress' => [
            'menu' => 'Managed WordPress and WooCommerce',
            'headline' => 'Managed WordPress that stays fast and patched.',
            'intro' => 'We handle WordPress core updates, caching and malware cleanup, so you can work on your content and store.',
            'included' => ['Automatic WordPress core updates', 'LSCache + QUIC.cloud CDN', 'Staging site with one-click push', 'Daily backups with 1-click restore', 'Malware scan and cleanup', 'Free SSL'],
            'faq' => [
                ['Do I need to know WordPress to start?', 'No. WordPress is installed and ready when you log in, with a starter theme you can change in a click.'],
                ['Is WooCommerce supported?', 'Yes. WP Business and WP Pro add Redis object caching, which keeps product and checkout pages fast.'],
            ],
        ],
        'cloud' => [
            'menu' => 'Guaranteed resources, managed for you',
            'headline' => 'Cloud hosting with resources that are yours alone.',
            'intro' => 'Dedicated CPU and memory with a managed control panel. The power of a server without managing one.',
            'included' => ['Guaranteed CPU and RAM', 'LiteSpeed Enterprise', 'Dedicated IPv4', 'Daily backups', 'Free SSL', 'Managed security updates'],
            'faq' => [
                ['How is cloud different from shared hosting?', 'Shared plans share CPU and memory with other sites. Cloud plans reserve them for you, so traffic spikes elsewhere never slow your site.'],
                ['Do I need server skills?', 'No. Cloud plans are fully managed and come with a control panel. Choose VPS if you want root access.'],
            ],
        ],
        'vps' => [
            'menu' => 'Full root access on KVM',
            'headline' => 'KVM VPS with full root access, hosted in India.',
            'intro' => 'NVMe-backed virtual servers for apps, APIs, databases and bots. Pick your Linux distribution and deploy in minutes.',
            'included' => ['Full root access', 'KVM virtualisation', 'NVMe storage', 'Choice of Linux distribution', 'Snapshots', 'DDoS protection'],
            'faq' => [
                ['Which operating systems can I install?', 'Ubuntu, Debian, AlmaLinux and Rocky Linux are available on deploy. Contact support for custom ISOs.'],
                ['Is the VPS managed?', 'VPS plans are self-managed. Add a cPanel licence, or choose Cloud hosting if you want us to manage the server.'],
            ],
        ],
        'reseller' => [
            'menu' => 'Start your own hosting brand',
            'headline' => 'Reseller hosting to run your own hosting brand.',
            'intro' => 'WHM and cPanel accounts under your brand, with white-label nameservers and Indian infrastructure behind them.',
            'included' => ['WHM + cPanel', 'White-label nameservers', 'Free SSL on every account', 'Imunify360 on every account', 'LiteSpeed web server', 'Free migrations'],
            'faq' => [
                ['Will my clients see AmbitionHost?', 'No. Nameservers, control panel and emails can all carry your own brand.'],
                ['Can I bill my clients myself?', 'Yes. You set your own prices and invoice your clients directly.'],
            ],
        ],
        'email' => [
            'menu' => 'Professional email on your domain',
            'headline' => 'Business email that looks as professional as you are.',
            'intro' => 'Mailboxes on your own domain, with spam filtering and sync to every phone and laptop. Priced per mailbox.',
            'included' => ['Webmail, IMAP, POP and SMTP', 'Spam and virus filtering', 'Mobile and desktop sync', 'Aliases and forwarders', 'Hosted in India', '99.9% uptime'],
            'faq' => [
                ['Can I keep my website with another host?', 'Yes. Point only your MX records to us and your website keeps running where it is.'],
                ['How is the price calculated?', 'Plans are priced per mailbox per month. Add as many mailboxes as you need at checkout.'],
            ],
        ],
        'ssl' => [
            'menu' => 'DV, wildcard, OV and EV certificates',
            'headline' => 'SSL certificates for every level of trust.',
            'intro' => 'Every hosting plan already includes free SSL. Upgrade for wildcard coverage, organisation validation or the highest assurance for payments.',
            'included' => ['256-bit encryption', 'Trusted by all major browsers', 'Site seal', 'Installation help from our team', 'Reissue at no cost', 'Warranty included'],
            'faq' => [
                ['Do I need a paid SSL if hosting includes free SSL?', 'For most blogs and business sites, no. Paid certificates add wildcard coverage, business identity checks and warranty, which payment and finance sites often need.'],
                ['How long does issuance take?', 'Domain validated certificates are issued in minutes. OV and EV take 1 to 5 working days for identity checks.'],
            ],
        ],
    ],

    /*
    | Testimonials. Entries with 'sample' => true are PLACEHOLDERS and render with a visible
    | "Sample review" tag. Replace with real, permissioned customer reviews before launch.
    */
    'testimonials' => [
        ['quote' => 'We moved our WooCommerce store over a weekend and checkout pages now load in under a second for customers in India.', 'name' => 'Store owner', 'role' => 'E-commerce, Jaipur', 'sample' => true],
        ['quote' => 'The support team answered on a Sunday night and had our DNS fixed before our launch the next morning.', 'name' => 'Agency founder', 'role' => 'Web agency, Pune', 'sample' => true],
        ['quote' => 'Paying by UPI with a proper GST invoice made the switch an easy decision for our accounts team.', 'name' => 'Operations lead', 'role' => 'EdTech startup, Bengaluru', 'sample' => true],
    ],

    'home_faq' => [
        ['Where are your servers located?', 'In an Indian data center, so your visitors in India get lower latency and your data stays in the country.'],
        ['Which payment methods do you accept?', 'UPI, RuPay, Visa, Mastercard and net banking for INR payments, and international cards for USD. Every Indian payment comes with a GST invoice.'],
        ['Do you migrate websites for free?', 'Yes. Our team moves your files, databases and email from your current host at no cost on every hosting plan.'],
        ['Is there a money-back guarantee?', 'Yes. Hosting plans come with a 30-day money-back guarantee. Domain registrations are non-refundable once registered. See our refund policy for details.'],
        ['Can I pay in US dollars?', 'Yes. Use the currency switch at the top of any page and every price updates to USD.'],
    ],
];
