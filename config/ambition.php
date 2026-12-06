<?php

/*
| Brand, trust signals, contact details and page copy used across the site.
| Edit here, never inline in Blade. Prices are NOT here: see config/ambition_pricing.php / PricingService.
*/

return [
    // White-label defaults. /admin/settings (site_settings table, BrandService) overrides every one of these at runtime.
    'brand' => env('AMBITION_BRAND', 'AmbitionHost'),
    'tagline' => env('AMBITION_TAGLINE', 'Web, cloud and AI hosting on LiteSpeed and NVMe servers in an Indian Data Center, with support from people who answer.'),
    'logo_url' => env('AMBITION_LOGO_URL'),
    'theme' => env('AMBITION_THEME', 'default'),   // slug of a theme in resources/themes or storage/app/themes (ThemeManager, /admin/themes)
    'domain' => 'ambitionhost.in',
    'legal_name' => env('AMBITION_LEGAL_NAME', 'AmbitionHost'),
    'address' => env('AMBITION_ADDRESS', 'India'),
    'gstin' => env('AMBITION_GSTIN', ''),

    'seo' => [
        'description' => 'Fast LiteSpeed NVMe web, cloud and AI hosting from an Indian data center. Free SSL, Imunify360 security, UPI payments and GST invoices.',
        'og_image' => 'images/og-default.png',   // 1200x630, relative to /public
        'twitter' => env('AMBITION_TWITTER', ''), // e.g. @ambitionhost
        'same_as' => array_values(array_filter(explode(',', (string) env('AMBITION_SOCIAL_URLS', '')))), // comma-separated profile URLs
    ],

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
        'reply_time' => 'We reply to sales enquiries within 4 working hours.',
        // Where new contact-form enquiries are emailed (they are always stored in the `inquiries` table).
        'inquiry_recipient' => env('AMBITION_INQUIRY_EMAIL', env('AMBITION_SALES_EMAIL', 'sales@ambitionhost.in')),
        'languages' => 'Hindi and English',
        'departments' => ['sales' => 'Sales & plan advice', 'support' => 'Technical support', 'billing' => 'Billing & GST invoices', 'partnership' => 'Reseller & partnerships'],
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
    | Labels for the "See full server specs" drawer and the resources rows of comparison tables
    | (keys of `resources` on each plan in config/ambition_pricing.php / hosting_plans.resources).
    | Each entry: [label, lucide icon name, short explanation shown under the label].
    */
    'resource_labels' => [
        'cpu' => ['CPU', 'cpu', 'Guaranteed processor share'],
        'ram' => ['RAM', 'memory-stick', 'Physical memory for PHP and MySQL'],
        'storage' => ['Storage', 'hard-drive', 'Enterprise NVMe Gen4 SSD'],
        'io' => ['Disk I/O', 'gauge', 'CloudLinux LVE throughput limit'],
        'iops' => ['IOPS', 'activity', 'CloudLinux LVE operations per second'],
        'ep' => ['Entry processes', 'git-branch', 'Simultaneous PHP/CGI connections'],
        'nproc' => ['Processes (NPROC)', 'layers', 'Total processes for your account'],
        'php_workers' => ['PHP workers', 'zap', 'Uncached requests served in parallel'],
        'inodes' => ['Inodes', 'files', 'Files and folders you can store'],
        'php' => ['PHP versions', 'code', 'Switch per site from cPanel'],
        'network' => ['Network', 'network', 'Indian upstream carriers'],
        'ipv6' => ['IPv6', 'globe', 'Routed to your server'],
        'virt' => ['Virtualisation', 'box', 'Your own kernel'],
        'inference' => ['Inference', 'brain', 'Open-source models, on your server'],
        'backups' => ['Backups', 'archive-restore', 'Self-service restore from cPanel or panel'],
        'security' => ['Security', 'shield-check', 'Malware, WAF and brute-force protection'],
        'ddos' => ['DDoS protection', 'shield', 'Network-level filtering'],
    ],

    /*
    | Copy for the product pages (/hosting/shared, /hosting/vps, /email, ...).
    | Keys match config('ambition_pricing.groups'). Prices are NEVER here (PricingService).
    | 'compare' rows: [label, [value per plan, in the plan order of the group]]; true/false render as check/cross.
    */
    'products' => [
        'shared' => [
            'menu' => 'Websites, blogs and small business sites',
            'seo_title' => 'Shared Hosting in India: LiteSpeed NVMe, Free SSL',
            'headline' => 'Shared hosting that is fast where your customers are.',
            'intro' => 'LiteSpeed web servers on NVMe storage, in an Indian data center, protected by Imunify360. cPanel and free SSL on every site, and we move your existing site for free.',
            'architecture' => [
                ['Imunify360', 'Real-time malware scanning, web application firewall and proactive defence on every account.', 'shield-check'],
                ['LiteSpeed Enterprise + LSCache', 'Event-driven web server that serves cached pages without waking PHP. A drop-in replacement for Apache with .htaccess support.', 'zap'],
                ['PHP 7.4 to 8.3, MariaDB, Redis', 'Pick your PHP version per site from cPanel. Redis object cache on Business and Pro.', 'code'],
                ['CloudLinux isolation', 'Each account gets its own guaranteed slice of CPU and memory, so a noisy neighbour cannot slow you down.', 'boxes'],
                ['NVMe Gen4 SSD in RAID-10', 'Around 10x the random-read IOPS of SATA SSD, mirrored so a failed drive never takes your site down.', 'hard-drive'],
                ['Indian data center', 'Tier III facility with redundant power and multiple upstream carriers. Lower latency for visitors in India.', 'building-2'],
            ],
            'compare' => [
                ['Free SSL', [true, true, true]],
                ['LiteSpeed Cache', [true, true, true]],
                ['Imunify360 security', [true, true, true]],
                ['Free domain for 1 year', [false, '.in', '.com']],
                ['Redis object cache', [false, true, true]],
                ['Daily backups', [false, true, true]],
                ['Dedicated IP', [false, false, true]],
                ['Priority support', [false, false, true]],
            ],
            'steps_title' => 'Free migration in three steps',
            'steps' => [
                ['Choose a plan', 'Pick any shared plan. Your account is ready in a minute.', 'mouse-pointer-click'],
                ['Send us your old host login', 'Share it from the client area. We copy files, databases and email while your old site keeps running.', 'key-round'],
                ['Point your domain', 'We check everything works on a preview link, then you update nameservers. No downtime.', 'globe'],
            ],
            'faq' => [
                ['Can you move my site from another host?', 'Yes. Our team migrates websites, databases and email for free on every plan. Most moves finish within 24 hours.'],
                ['Is there a setup fee?', 'No. You pay the plan price shown and nothing else. GST is added at checkout for Indian customers.'],
                ['What does "unmetered bandwidth" mean?', 'We do not charge for traffic. Normal website use is covered; see our acceptable use policy for fair-use limits on CPU and memory.'],
                ['Can I upgrade later?', 'Yes, upgrade from the client area at any time. You only pay the difference for the rest of your billing period.'],
            ],
        ],
        'wordpress' => [
            'menu' => 'Managed WordPress and WooCommerce',
            'seo_title' => 'Managed WordPress Hosting in India: LiteSpeed Cache, Staging',
            'headline' => 'Managed WordPress that stays fast, patched and backed up.',
            'intro' => 'LiteSpeed Cache tuned for WordPress, one-click staging, and automatic updates that roll back if something breaks. You write and sell; we keep it running.',
            'pillars' => [
                ['LiteSpeed Cache, preconfigured', 'Full-page cache, image optimisation, CSS/JS minification and QUIC.cloud CDN are switched on and tuned when your site is created. Logged-in WooCommerce carts stay uncached and correct.', 'gauge'],
                ['Staging with one-click push', 'Clone your live site to a private staging copy, test a theme or plugin update, then push files, database or both back to live.', 'git-branch'],
                ['Safe automatic updates', 'Core and plugin security releases install automatically. We take a snapshot first and roll back if the site returns errors afterwards.', 'refresh-cw'],
                ['Malware scan and cleanup', 'Imunify360 scans every upload. If something gets through, we clean it at no cost.', 'shield-check'],
            ],
            'dashboard' => [
                ['LiteSpeed Cache', 'Active, 94% cache hit rate', 'zap'],
                ['Staging site', 'staging.mybrand.in, in sync', 'git-branch'],
                ['Auto-updates', 'WordPress 6.x, 14 plugins up to date', 'refresh-cw'],
                ['Last backup', 'Today, 02:00 IST', 'archive-restore'],
                ['Malware scan', 'Clean', 'shield-check'],
            ],
            'compare' => [
                ['Managed core updates', [true, true, true]],
                ['LSCache + QUIC.cloud CDN', [true, true, true]],
                ['Redis object cache', [false, true, true]],
                ['WooCommerce optimised', [false, true, true]],
                ['Free domain for 1 year', [false, '.in', '.in']],
                ['On-demand backups', [false, false, true]],
                ['White-label client reports', [false, false, true]],
            ],
            'steps_title' => 'Ship changes without breaking your live site',
            'steps' => [
                ['Create a staging copy', 'One click from the WordPress Toolkit. It is private and hidden from search engines.', 'copy'],
                ['Test your change', 'Update plugins, try a new theme or edit code on staging.', 'flask-conical'],
                ['Push to live', 'Push files, database or both. A snapshot of the live site is taken first, so you can undo.', 'upload'],
            ],
            'faq' => [
                ['Do I need to know WordPress to start?', 'No. WordPress is installed and ready when you log in, with a starter theme you can change in a click.'],
                ['Is WooCommerce supported?', 'Yes. WP Business and WP Pro add Redis object caching, which keeps product, cart and checkout pages fast.'],
                ['Can I install any plugin?', 'Almost all of them. A small list of plugins that duplicate our caching or backups, or are known to be insecure, is blocked for your safety.'],
                ['Will you migrate my WordPress site?', 'Yes, free, with zero downtime. We test it on a preview link before you switch DNS.'],
            ],
        ],
        'cloud' => [
            'menu' => 'Guaranteed resources, managed for you',
            'headline' => 'Managed cloud',
            'intro' => 'Dedicated CPU and memory with cPanel and our team managing the server. The power of a server without managing one.',
            'faq' => [],
        ],
        'vps' => [
            'menu' => 'Full root access on KVM',
            'seo_title' => 'Cloud & VPS Hosting in India: KVM, NVMe, Full Root Access',
            'headline' => 'KVM VPS and managed cloud, hosted in India.',
            'intro' => 'NVMe-backed virtual servers with full root access for apps, APIs and databases. Or let us manage it: cloud plans add cPanel and our engineers.',
            'os' => [
                ['ubuntu', 'Ubuntu', '24.04 LTS', 'apt'],
                ['debian', 'Debian', '12', 'apt'],
                ['almalinux', 'AlmaLinux', '9', 'dnf'],
                ['rocky', 'Rocky Linux', '9', 'dnf'],
            ],
            'kvm_specs' => [
                ['Virtualisation', 'KVM, full hardware virtualisation with your own kernel', 'box'],
                ['Processor', 'Dedicated vCPU threads on AMD EPYC, DDR5 ECC memory', 'cpu'],
                ['Storage', 'NVMe Gen4 SSD in RAID-10', 'hard-drive'],
                ['Network', '1 Gbps port, IPv4 + IPv6', 'network'],
                ['Protection', 'Always-on network DDoS mitigation', 'shield'],
                ['Access', 'Full root, SSH keys, browser VNC console, rescue mode', 'terminal'],
                ['Snapshots', 'Weekly on VPS 1–2, daily on VPS 4–8', 'history'],
                ['Location', 'Indian data center', 'map-pin'],
            ],
            'managed_compare' => [
                ['Root access', 'Yes', 'No (cPanel access)'],
                ['Control panel', 'Optional cPanel licence', 'cPanel included'],
                ['OS & security updates', 'You', 'Our team'],
                ['Web server tuning', 'You', 'LiteSpeed Enterprise, tuned by us'],
                ['Backups', 'Snapshots', 'Daily backups + snapshots'],
                ['Best for', 'Developers, custom stacks, bots, game servers', 'Businesses that want server power without sysadmin work'],
            ],
            'faq' => [
                ['Which operating systems can I install?', 'Ubuntu, Debian, AlmaLinux and Rocky Linux are one-click on deploy, and you can reinstall any time. Contact support for a custom ISO.'],
                ['What is the difference between VPS and Cloud?', 'VPS is self-managed with full root access. Cloud is managed by us with cPanel and LiteSpeed Enterprise. See the comparison above.'],
                ['How fast is provisioning?', 'VPS servers are usually ready within 5 minutes of payment.'],
                ['Can I upgrade without migrating?', 'Yes. Resize CPU, memory and storage from the client area; a reboot applies the change.'],
            ],
        ],
        'reseller' => [
            'menu' => 'Start your own hosting brand',
            'seo_title' => 'White-label Reseller Hosting in India: WHM & cPanel',
            'headline' => 'Run your own hosting brand. We run the servers.',
            'intro' => 'WHM and cPanel accounts under your name, white-label nameservers, and LiteSpeed + Imunify360 behind every client site. You set the prices and keep the margin.',
            // Starting values for the profit calculator, per currency (a business input, not our price).
            'calculator' => ['clients' => 20, 'charge' => ['INR' => 299, 'USD' => 5]],
            'agency' => [
                ['White-label everything', 'Private nameservers (ns1.youragency.in), your logo in cPanel, and no AmbitionHost branding anywhere your clients look.', 'badge-check'],
                ['WHM account control', 'Create packages, set resource limits, suspend and unsuspend accounts, and reset passwords from WHM.', 'sliders-horizontal'],
                ['Free migrations for your clients', 'Bring every client over from your old host. We move them at no cost.', 'truck'],
                ['Security on every account', 'Imunify360 and free SSL on every cPanel account, so one hacked client site never spreads.', 'shield-check'],
                ['Billing is yours', 'Invoice your clients directly in your own currency and keep 100% of what you charge.', 'receipt-indian-rupee'],
                ['Partner support', 'Our engineers answer your technical tickets; you stay the face your clients know.', 'headset'],
            ],
            'architecture' => [
                ['WHM + cPanel', 'Industry-standard control panels your clients already know.', 'layout-dashboard'],
                ['LiteSpeed Enterprise', 'Faster sites for your clients, fewer support tickets for you.', 'zap'],
                ['CloudLinux + Imunify360', 'Every account isolated and protected.', 'shield-check'],
                ['NVMe SSD, Indian data center', 'Fast storage, close to Indian visitors.', 'hard-drive'],
            ],
            'compare' => [
                ['White-label nameservers', [true, true, true]],
                ['Free SSL on every account', [true, true, true]],
                ['Imunify360', [true, true, true]],
                ['Daily backups', [false, true, true]],
                ['Dedicated IP', [false, false, true]],
                ['Account manager', [false, false, true]],
            ],
            'faq' => [
                ['Will my clients see AmbitionHost?', 'No. Nameservers, control panel branding and emails can all carry your own brand.'],
                ['Can I bill my clients myself?', 'Yes. You set your own prices and invoice your clients directly.'],
                ['What happens if I outgrow my plan?', 'Upgrade to the next reseller plan from the client area. Your client accounts move with you, with no downtime.'],
                ['Do you support my clients directly?', 'No. Your clients contact you, and you can escalate anything technical to our partner support team.'],
            ],
        ],
        'email' => [
            'menu' => 'Professional email on your domain',
            'seo_title' => 'Business Email Hosting in India: Your Domain, Per Mailbox',
            'headline' => 'Email on your own domain, delivered to the inbox.',
            'intro' => 'Professional mailboxes like you@yourbrand.in with spam filtering, SPF, DKIM and DMARC set up for you, and sync to every phone and laptop. Priced per mailbox.',
            'dns' => [
                ['MX', '@', 'mx1.ambitionhost.in', '10'],
                ['MX', '@', 'mx2.ambitionhost.in', '20'],
                ['TXT', '@', 'v=spf1 include:_spf.ambitionhost.in ~all', ''],
                ['TXT', 'default._domainkey', 'v=DKIM1; k=rsa; p=MIIBIjANBg…', ''],
                ['TXT', '_dmarc', 'v=DMARC1; p=quarantine; rua=mailto:dmarc@yourbrand.in', ''],
            ],
            'deliverability' => [
                ['SPF, DKIM and DMARC', 'Signed and authenticated so Gmail and Outlook trust your mail.', 'mail-check'],
                ['Spam & virus filtering', 'Inbound mail is filtered before it reaches your inbox.', 'shield-alert'],
                ['Works everywhere', 'Webmail, plus IMAP, POP and SMTP for Outlook, Apple Mail, Thunderbird, Android and iPhone.', 'smartphone'],
                ['Hosted in India', 'Your mail is stored on servers in India.', 'map-pin'],
            ],
            'compare' => [
                ['Webmail, IMAP, POP, SMTP', [true, true, true]],
                ['Spam & virus filtering', [true, true, true]],
                ['Calendar & contacts sync', [false, true, true]],
                ['Email archiving', [false, true, true]],
                ['Retention policies', [false, false, true]],
            ],
            'faq' => [
                ['Can I keep my website with another host?', 'Yes. Point only your MX and TXT records to us and your website keeps running where it is.'],
                ['How is the price calculated?', 'Plans are priced per mailbox per month. Use the calculator above, then choose the number of mailboxes at checkout.'],
                ['Can you move my existing email?', 'Yes. We import mail from Gmail, Google Workspace, Microsoft 365 or any IMAP server for free.'],
            ],
        ],
        'ssl' => [
            'menu' => 'DV, wildcard, OV and EV certificates',
            'seo_title' => 'SSL Certificates in India: DV, Wildcard, OV, EV',
            'headline' => 'SSL certificates for every level of trust.',
            'intro' => 'Every hosting plan already includes free SSL. Upgrade for wildcard coverage, verified business identity, or the highest assurance for payments.',
            'validation' => [
                ['What we check', 'You control the domain', 'You control the domain', 'Your business is registered and reachable', 'Full legal, physical and operational checks'],
                ['Issued in', 'Minutes', 'Minutes', '1–3 working days', '3–5 working days'],
                ['Shown in certificate', 'Domain name', 'Domain and all subdomains', 'Domain + company name', 'Domain + verified company name'],
                ['Best for', 'Blogs, portfolios, small sites', 'Sites with many subdomains', 'Business and lead-gen sites', 'Banks, fintech, large stores'],
            ],
            'faq' => [
                ['Do I need a paid SSL if hosting includes free SSL?', 'For most blogs and business sites, no. Paid certificates add wildcard coverage, business identity checks and warranty, which payment and finance sites often need.'],
                ['Will you install it for me?', 'Yes. If your site is hosted with us we install it automatically. Elsewhere, our team will help you install it.'],
                ['Can I reissue the certificate?', 'Yes, as many times as you like during its validity, for example after moving servers.'],
            ],
        ],
    ],

    /*
    | Domain transfers (/domains/transfer).
    */
    'transfer' => [
        'steps' => [
            ['Unlock your domain', 'At your current registrar, turn off the transfer lock (sometimes called "registrar lock").', 'lock-open'],
            ['Get the EPP code', 'Request the authorisation (EPP) code from your current registrar. It usually arrives by email.', 'key-round'],
            ['Start the transfer here', 'Enter your domain and EPP code in the form on this page and pay the transfer fee, which adds one year to your registration.', 'shopping-cart'],
            ['Approve the request', 'Approve the confirmation email sent to the domain\'s admin contact. Some registries skip this step.', 'mail-check'],
            ['Done in 5 to 7 days', 'The transfer completes automatically. Your nameservers and DNS do not change, so your website and email stay online throughout.', 'circle-check'],
        ],
        'faq' => [
            ['Will my website go down during the transfer?', 'No. A transfer changes who manages the registration, not your nameservers or DNS records, so your site and email keep working.'],
            ['Do I lose the time left on my registration?', 'No. The remaining time carries over and the transfer adds one more year.'],
            ['Why was my transfer refused?', 'Usually because the domain is still locked, the EPP code is wrong, or it was registered or transferred in the last 60 days. We will email you the reason and how to fix it.'],
            ['Can I transfer a .in domain?', 'Yes. .in, .co.in and other .in domains are transferred through NIXI-accredited registrars, usually within 5 days.'],
        ],
    ],

    /*
    | Testimonials. Entries with 'sample' => true are PLACEHOLDERS and render with a visible
    | "Sample review" tag. Replace with real, permissioned customer reviews before launch.
    */
    /*
    | Reviews. Only REAL, permissioned reviews go here: nothing renders until data is added.
    | rating: an aggregate score from a public review platform (Google, Trustpilot, ...), shown as a
    | badge in the hero only when AMBITION_RATING_SCORE and AMBITION_RATING_URL are set.
    | items: ['quote' => ..., 'name' => ..., 'role' => ..., 'source' => 'Google'] for customers who agreed to be quoted.
    */
    'reviews' => [
        'rating' => [
            'source' => env('AMBITION_RATING_SOURCE', 'Google'),
            'score' => env('AMBITION_RATING_SCORE'),
            'count' => env('AMBITION_RATING_COUNT'),
            'url' => env('AMBITION_RATING_URL'),
        ],
        'items' => [],
    ],

    /*
    | Homepage content.
    */
    'home' => [
        'ticker_tlds' => ['in', 'com', 'co.in', 'net', 'org', 'io', 'ai', 'store', 'online', 'tech', 'xyz', 'app'],
        // Speed model in the hero: an ILLUSTRATIVE estimate for a typical WordPress page, labelled as such on the page.
        // baseline = time to first byte (ms) on a typical budget host (US server, Apache, SATA, no page cache).
        'speed' => [
            'baseline' => 860,
            'floor' => 60,
            'layers' => [
                ['Server in India', 'map-pin', 220, 'Shorter round trip than a US server'],
                ['LiteSpeed Enterprise', 'zap', 90, 'Event-driven, instead of Apache'],
                ['LSCache full-page cache', 'layers', 380, 'Serves HTML without running PHP'],
                ['NVMe Gen4 storage', 'hard-drive', 60, 'Faster database reads than SATA'],
                ['HTTP/3 (QUIC)', 'radio-tower', 30, 'Quicker connections on mobile data'],
            ],
        ],
        'showcase' => [
            ['wordpress', '1-click WordPress', 'download', 'WordPress installed in under a minute', 'Pick a domain, name your site and click install. LiteSpeed Cache, security hardening and automatic updates are switched on for you.'],
            ['cpanel', 'cPanel control panel', 'layout-dashboard', 'Everything in one familiar panel', 'Email accounts, databases, files, PHP versions, SSL and JetBackup restores. The cPanel you already know, on faster hardware.'],
            ['migration', 'Free migration', 'truck', 'Moved for free, with zero downtime', 'Our engineers copy your files, databases and email while your old site keeps running. You check a preview link before anything changes.'],
            ['support', '24/7 support', 'headset', 'Engineers who answer in Hindi and English', 'Tickets around the clock from people who run the servers. Explain the problem in the language you are comfortable with.'],
        ],
        'datacenter' => [
            ['Tier III facility', 'building-2', 'N+1 power and cooling, on-site security'],
            ['Multiple upstream carriers', 'network', 'Automatic failover between networks'],
            ['Always-on DDoS filtering', 'shield', 'Attacks filtered before they reach your server'],
            ['Data stays in India', 'map-pin', 'Your files, databases and email stored in India'],
        ],
        'metros' => ['Delhi NCR', 'Mumbai', 'Bengaluru', 'Chennai', 'Kolkata', 'Hyderabad', 'Pune', 'Ahmedabad'],
    ],

    'home_faq' => [
        ['Where are your servers located?', 'In an Indian data center, so your visitors in India get lower latency and your data stays in the country.'],
        ['Which payment methods do you accept?', 'UPI, RuPay, Visa, Mastercard and net banking for INR payments, and international cards for USD. Every Indian payment comes with a GST invoice.'],
        ['Do you migrate websites for free?', 'Yes. Our team moves your files, databases and email from your current host at no cost on every hosting plan.'],
        ['Is there a money-back guarantee?', 'Yes. Hosting plans come with a 30-day money-back guarantee. Domain registrations are non-refundable once registered. See our refund policy for details.'],
        ['Can I pay in US dollars?', 'Yes. Use the currency switch at the top of any page and every price updates to USD.'],
    ],
];
