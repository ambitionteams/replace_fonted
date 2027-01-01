<?php

/*
| Brand, trust signals, contact details and page copy used across the site.
| Edit here, never inline in Blade. Prices are NOT here: see config/ambition_pricing.php / PricingService.
*/

return [
    // White-label defaults. /admin/settings (site_settings table, BrandService) overrides every one of these at runtime.
    'brand' => env('AMBITION_BRAND', 'AmbitionHost'),
    'tagline' => env('AMBITION_TAGLINE', 'Web, cloud and VPS hosting on LiteSpeed and NVMe servers in an Indian Data Center, with support from people who answer.'),
    'logo_url' => env('AMBITION_LOGO_URL'),
    'theme' => env('AMBITION_THEME', 'default'),   // slug of a theme in resources/themes or storage/app/themes (ThemeManager, /admin/themes)
    'domain' => 'ambitionhost.com',
    'footer_note' => 'Passionate about hosting since 2018.', // last line of the footer, after the copyright (owner 2026-12-26)
    'legal_name' => env('AMBITION_LEGAL_NAME', 'AmbitionHost'),
    'address' => env('AMBITION_ADDRESS', 'India'),
    'gstin' => env('AMBITION_GSTIN', ''),
    'invoice_address' => env('AMBITION_INVOICE_ADDRESS', ''), // on invoices of clients without a GSTIN; the three above are for GST invoices only

    'seo' => [
        'description' => 'Fast LiteSpeed NVMe web, cloud and VPS hosting from an Indian data center. Free SSL, Imunify360 security, UPI payments and simple invoices.',
        'og_image' => 'images/og-default.png',   // 1200x630, relative to /public
        'twitter' => env('AMBITION_TWITTER', ''), // e.g. @ambitionhost
        'same_as' => array_values(array_filter(explode(',', (string) env('AMBITION_SOCIAL_URLS', '')))), // comma-separated profile URLs
    ],

    'trust' => [
        'clients' => '10,000+',
        'websites' => '10,000+ active websites',
        'datacenter' => 'Indian Data Center',
        'stack' => 'LiteSpeed + NVMe',
        'security' => 'Imunify360',
        'uptime' => '99.9% uptime',
        'payments' => ['UPI', 'RuPay', 'Visa', 'Mastercard', 'NetBanking'],
    ],

    // Utility bar above the header (like the live site). :com = best .COM bulk price, :in = .IN first-year price, both from
    // ambition_pricing.domain_offers. Links to the offers page (#special-offers). Empty text = no bar.
    'offer_bar' => [
        'text' => env('AMBITION_OFFER_BAR', 'Flash Sale: Grab .COM at :com & .IN domain at :in'),
        'cta' => 'Get now',
    ],

    // Server location badge on cart items. Confirm with the data center before launch.
    'server_location' => env('AMBITION_SERVER_LOCATION', 'Mumbai, India'),

    // Lucide icon per product group (cart items, menus). Unknown groups fall back to "server".
    /*
    | One-click app setup links on plan cards, per pricing group (live: ambitionhost.in/agent-hosting, read 2026-12-10).
    | The AI Agent VPS cards link each plan size to DeveloperJet, where the app is installed for the client and
    | DeveloperJet's own price, billing and terms apply. size = plan slug without the `prefix`. apps: label => [[path, sizes, anchors?]].
    | Link: {base}/{path}?{utm}&utm_content={app}-{size}&plan={anchor or path-size}#plan-{same}.
    */
    'setup_links' => [
        'agent' => [
            'partner' => 'DeveloperJet',
            'base' => 'https://developerjet.com',
            'utm' => 'utm_source=ambitionhost&utm_medium=referral&utm_campaign=agent_vps',
            'prefix' => 'agent-',
            'note' => 'One-click setup on DeveloperJet; their price, billing and terms apply.',
            'get_on_partner' => true, // "Get {plan}" opens the same plan size on DeveloperJet, not our cart (owner, 2026-12-18)
            'apps' => [
                'n8n' => [['n8n', ['maple', 'aurora', 'edge', 'rise', 'boost', 'prime', 'power']]],
                'Hermes' => [['hermes-cli', ['maple', 'aurora', 'edge', 'rise', 'boost']], ['hermes-workspace', ['aurora', 'edge', 'rise', 'boost', 'prime', 'power']]],
                'OpenClaw' => [['openclaw', ['maple', 'aurora', 'edge', 'rise', 'boost', 'prime']]],
                'AI Bundle' => [['ai-complete-bundle', ['prime', 'power', 'ultra'], ['prime' => 'ai-complete-bundle-prime', 'power' => 'ai-complete-bundle', 'ultra' => 'ai-complete-bundle-ultra']]],
            ],
            'fallback' => ['See DeveloperJet plans', '/plans'],
        ],
    ],

    'group_icons' => [
        'unlimited' => 'infinity', 'shared' => 'zap', 'wordpress' => 'layout-template', 'cloud' => 'cloud',
        'vps' => 'terminal', 'vps-managed' => 'server-cog', 'workspace' => 'mail-check', 'ai' => 'brain', 'agent' => 'bot', 'agency' => 'briefcase', 'rdp' => 'monitor', 'residential' => 'house-wifi',
        'email' => 'mail', 'ssl' => 'lock', 'domains' => 'globe',
    ],

    // /offers: manual domain deals ordered through the sales team (prices live in ambition_pricing.offers).
    'offers' => [
        'headline' => 'Domain deals, ordered through our sales team.',
        'intro' => 'Grab premium .in and .com domains at special prices. Check availability, then send the names to our sales team to claim the offer.',
        'steps' => [
            ['search', 'Search your domain', 'Use the search to check the name is available.'],
            ['message-circle', 'Message our sales team', 'Send the available names and your email address.'],
            ['credit-card', 'Make the payment', 'Pay securely as our team guides you.'],
            ['badge-check', 'Get registered', 'The domain is registered to your email address.'],
        ],
        'faq' => [
            ['Why is KYC needed for .in domains?', 'The .in registry (NIXI) requires the registrant\'s identity to be verified, which keeps .in domains secure and compliant.'],
            ['How long does registration take?', 'Usually 10 to 15 minutes after you share the names and complete the payment.'],
            ['Do I get full control of the domain?', 'Yes. It is registered under your email address and you manage DNS and settings from your client area.'],
            ['What does renewal cost?', 'Offer prices apply to the first year. Renewals are charged at our standard rates, listed on the domain pricing page.'],
        ],
    ],

    // /sales: talk to the sales team.
    'sales' => [
        'headline' => 'Talk to our sales team.',
        'intro' => 'Personal offers and discounts on hosting, VPS and domains. WhatsApp is the fastest way to reach us.',
        'hours' => 'Monday to Saturday, 9 am to 6 pm IST',
        'notes' => [
            ['zap', 'WhatsApp is fastest', 'Message us during business hours for the quickest reply.'],
            ['badge-check', 'Offers are activated by our team', 'Special offers are processed directly by the sales team.'],
            ['tag', 'Product eligibility', 'Discounts apply to specific products; we confirm before you pay.'],
            ['layers', 'No stacking', 'Special offers cannot be combined with other promotions or coupons.'],
            ['clock', 'Reply time', 'We aim to reply within 30 minutes during business hours.'],
        ],
        // Example chat on the /sales hero (labelled "Example"): [who (you|team), text].
        'chat' => [
            ['you', 'Hi, I need hosting for 3 business websites.'],
            ['team', 'Happy to help! Cloud hosting fits that well. Monthly or yearly?'],
            ['you', 'Yearly, with an invoice please.'],
            ['team', 'Sure. I will share your offer and payment link here.'],
        ],
    ],

    // About page (/about). Story, reasons and the since-year follow the live ambitionhost.in/about page.
    // :brand, :clients and :uptime are filled in by the view.
    'about' => [
        'since_label' => 'Powering websites since 2021',
        'locations' => ['India', 'USA', 'Canada', 'Europe'],
        'story' => [
            'Striving for an impressive, uninterrupted online presence? You have come to the right place.',
            ':brand gives you an interruption-free digital presence: fast SSD storage and an easy control panel that lets you manage your hosting the way you want.',
            'In more than four years in the industry, we have hosted websites for businesses, creators and agencies across many industries.',
            'We are committed to lightning-fast performance and a dependable network.',
        ],
        'facts' => [
            ['calendar-check', '2021', 'Serving clients since'],
            ['users', ':clients', 'Clients and websites'],
            ['activity', ':uptime', 'Uptime target'],
            ['headset', '24/7', 'Support tickets'],
        ],
        'reasons' => [
            ['indian-rupee', 'Best pricing deals', 'Honest prices and a free domain on selected yearly plans, for real value from day one.'],
            ['mouse-pointer-click', 'Super easy to use', 'Set up your website and hosting in a few clicks with an easy control panel.'],
            ['headset', 'Dedicated support', 'Our team supports every customer 24/7, in Hindi and English.'],
            ['lock', 'Free SSL certificate', 'Every web hosting plan comes with a free SSL certificate.'],
            ['database-backup', 'Regular backups', 'Your website is backed up automatically on eligible plans, for peace of mind.'],
            ['hard-drive', 'Fast SSD storage', 'SSD storage on every hosting plan, and faster NVMe on Premium, WordPress and Cloud plans.'],
        ],
        'values' => [
            ['zap', 'Speed is a feature.', 'LiteSpeed servers with NVMe storage on Premium, WordPress and Cloud plans, because a fast site sells more.'],
            ['shield-check', 'Security is included, not upsold.', 'Free SSL comes with every hosting plan, and Imunify360 protection with Premium, WordPress and Cloud.'],
            ['scale', 'Prices should be honest.', 'Renewal prices are shown next to the first-term price on every plan.'],
            ['users', 'Support is people.', 'Our support team is in India and works in your time zone.'],
        ],
    ],

    // Cart trust strip (copy only; the payment marks come from <x-payment-badges>).
    'cart_trust' => [
        ['shield-check', '30-day refund for new customers', 'Yearly Shared and Cloud plans, if we cannot resolve your issue within 72 hours'],
        ['zap', 'Instant setup', 'Most services are live as soon as payment clears'],
        ['credit-card', 'Pay your way', 'UPI, RuPay, cards and net banking'],
    ],

    'contact' => [
        // Owner 2026-12-16: two addresses only, both on .com: sales for sales, support for everything else
        // (invoices, billing questions, abuse). There is no separate billing email any more.
        'sales_email' => env('AMBITION_SALES_EMAIL', 'sales@ambitionhost.com'),
        'support_email' => env('AMBITION_SUPPORT_EMAIL', 'support@ambitionhost.com'),
        'phone' => env('AMBITION_PHONE', ''),
        // Support and sales WhatsApp (international format, digits only), as on the live site; editable at /admin/settings.
        'whatsapp' => env('AMBITION_WHATSAPP') ?: '918696518872',
        'sales_whatsapp' => env('AMBITION_SALES_WHATSAPP') ?: '917688855600',
        // Live chat hours (ambitionhost.in/support).
        'chat_hours' => '9:00 am to 11:59 pm IST',
        'hours' => 'Support tickets 24/7. WhatsApp support 9:00 am to 11:59 pm IST; sales Monday to Saturday, 9 am to 6 pm IST.',
        // Same as the live sales page: 30 minutes during business hours.
        'reply_time' => 'We aim to reply within 30 minutes during business hours.',
        // Where new contact-form enquiries are emailed (they are always stored in the `inquiries` table).
        'inquiry_recipient' => env('AMBITION_INQUIRY_EMAIL', env('AMBITION_SALES_EMAIL', 'sales@ambitionhost.com')),
        'languages' => 'Hindi and English',
        'departments' => ['sales' => 'Sales & plan advice', 'support' => 'Technical support', 'billing' => 'Billing & invoices', 'partnership' => 'Reseller & partnerships'],
    ],

    'domains' => [
        // Availability driver: 'rdap' (free, public registry lookups). A registrar
        // API driver (ResellerClub / Namecheap / etc.) plugs into the same interface.
        'availability_driver' => env('DOMAIN_AVAILABILITY_DRIVER', 'rdap'),
        'rdap_endpoint' => env('DOMAIN_RDAP_ENDPOINT', 'https://rdap.org/domain/'),
        // IANA list of registry RDAP servers: names go straight to their registry (rdap_endpoint only as a retry). Empty = off.
        'rdap_bootstrap' => env('DOMAIN_RDAP_BOOTSTRAP', 'https://data.iana.org/rdap/dns.json'),
        // Registries without an RDAP server: their own WHOIS (port 43) answers. rdap.org says 404 for these, which means "no such server", not "free".
        'whois' => ['io' => 'whois.nic.io', 'me' => 'whois.nic.me', 'co' => 'whois.registry.co', 'us' => 'whois.nic.us', 'it' => 'whois.nic.it'],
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
        'domains' => 'Covers', 'warranty' => 'Warranty', 'subdomains' => 'Subdomains', 'sending' => 'Sending limit',
        'location' => 'Location', 'apps' => 'Apps', 'os' => 'System', 'ip_type' => 'IP address',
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
        'management' => ['Management', 'wrench', 'Setup, security updates, monitoring and fixes'],
    ],

    /*
    | Copy for the product pages (/hosting/premium, /hosting/vps, /business-email, ...).
    | Keys match config('ambition_pricing.groups'). Prices are NEVER here (PricingService).
    | 'compare' rows: [label, [value per plan, in the plan order of the group]]; true/false render as check/cross.
    */
    /*
    | Old URLs of the live WHMCS-era site, 301-redirected so bookmarks and search rankings carry over:
    | [path, route name]. Inbound only: nothing links to them.
    */
    'live_redirects' => [
        // Our own earlier addresses, before they followed the page names (owner 2026-12-26).
        ['/hosting/shared', 'hosting.shared'],
        ['/email/google-workspace', 'email.workspace'],
        ['/index.php', 'home'],
        ['/domains.php', 'domains.index'],
        ['/pricings.php', 'domains.pricing'],
        ['/transfer.php', 'domains.transfer'],
        ['/shared-hosting.php', 'hosting.shared'],
        ['/unlimited-shared-hosting.php', 'hosting.unlimited'],
        ['/cloud-hosting.php', 'hosting.cloud'],
        ['/vps-hosting.php', 'hosting.vps'],
        ['/optimised-vps.php', 'hosting.vps'],
        ['/hosting/optimised-vps', 'hosting.vps'],
        ['/fully-managed-vps.php', 'hosting.managed-vps'],
        ['/agency.php', 'hosting.agency'],
        ['/hosting/reseller', 'hosting.cloud'],
        ['/ssl', 'home'],
        ['/ssl-certificates', 'home'],
        ['/reseller-hosting', 'hosting.cloud'],
        ['/business-email.php', 'email'],
        ['/gmail.php', 'email.workspace'],
        ['/offers.php', 'offers'],
        ['/about.php', 'about'],
        ['/support.php', 'contact'],
        ['/sales.php', 'sales'],
        ['/terms.php', 'legal.terms'],
        ['/privacy.php', 'legal.privacy'],
        ['/refund.php', 'legal.refund'],
        ['/refund', 'legal.refund'],
    ],

    /*
    | The old WHMCS client area lived under /user/. Page (or page?action=...) => route name, 301; index.php?rp=/page and
    | anything below a page count too. viewinvoice.php has its own route; whatever is not here goes to the client login.
    */
    'old_client_pages' => [
        'login' => 'login',
        'login.php' => 'login',
        'dologin.php' => 'login',
        'register' => 'register',
        'register.php' => 'register',
        'password/reset' => 'password.request',
        'pwreset.php' => 'password.request',
        'clientarea.php' => 'dashboard',
        'clientarea.php?action=invoices' => 'dashboard.invoices',
        'clientarea.php?action=masspay' => 'dashboard.invoices',
        'clientarea.php?action=quotes' => 'dashboard.quotes',
        'clientarea.php?action=services' => 'dashboard.services',
        'clientarea.php?action=products' => 'dashboard.services',
        'clientarea.php?action=productdetails' => 'dashboard.services',
        'clientarea.php?action=domains' => 'dashboard.domains',
        'clientarea.php?action=domaindetails' => 'dashboard.domains',
        'clientarea.php?action=addfunds' => 'dashboard.wallet',
        'clientarea.php?action=details' => 'dashboard.account',
        'clientarea.php?action=changepw' => 'dashboard.account',
        'clientarea.php?action=security' => 'dashboard.security',
        'supporttickets.php' => 'dashboard.tickets',
        'viewticket.php' => 'dashboard.tickets',
        'submitticket.php' => 'dashboard.tickets.create',
        'cart.php' => 'cart.index',
        'domainchecker.php' => 'domains.index',
        'contact.php' => 'contact',
        'knowledgebase' => 'docs',
        'knowledgebase.php' => 'docs',
        'announcements' => 'docs',
        'announcements.php' => 'docs',
        'serverstatus.php' => 'status',
    ],

    'products' => [
        'shared' => [
            'use_cases' => [
                ['briefcase', 'Business websites', 'Company sites that need to load fast for customers across India.'],
                ['shopping-bag', 'Online stores', 'WooCommerce and other carts, with free SSL for safe checkouts.'],
                ['pen-line', 'Blogs and portfolios', 'Write, publish and show your work on a quick, secure site.'],
                ['users', 'Freelancers and agencies', 'Host several client sites, each with its own email and SSL.'],
            ],
            'menu' => 'NVMe, LiteSpeed and CloudLinux for business sites',
            'seo_title' => 'Premium Web Hosting in India: LiteSpeed, NVMe, Free SSL',
            'headline' => 'Premium hosting that is fast where your customers are.',
            'intro' => 'LiteSpeed web servers on NVMe storage, in an Indian data center, protected by Imunify360. cPanel and free SSL on every site, and we move your existing site for free.',
            'architecture' => [
                ['Imunify360', 'Real-time malware scanning, web application firewall and proactive defence on every account.', 'shield-check'],
                ['LiteSpeed Enterprise + LSCache', 'Event-driven web server that serves cached pages without waking PHP. A drop-in replacement for Apache with .htaccess support.', 'zap'],
                ['PHP 7.4 to 8.3 and MariaDB', 'Pick your PHP version per site from the control panel.', 'code'],
                ['CloudLinux isolation', 'Each account gets its own guaranteed slice of CPU and memory, so a noisy neighbour cannot slow you down.', 'boxes'],
                ['NVMe Gen4 SSD in RAID-10', 'Around 10x the random-read IOPS of SATA SSD, mirrored so a failed drive never takes your site down.', 'hard-drive'],
                ['Indian data center', 'Tier III facility with redundant power and multiple upstream carriers. Lower latency for visitors in India.', 'building-2'],
            ],
            'compare' => [
                ['Free SSL', [true, true, true, true]],
                ['LiteSpeed web server', [true, true, true, true]],
                ['CloudLinux isolation', [true, true, true, true]],
                ['Imunify360 security', [true, true, true, true]],
                ['Free domain on yearly plans', [false, false, '.in', '.com']],
            ],
            'steps_title' => 'Free migration in three steps',
            'steps' => [
                ['Choose a plan', 'Pick any shared plan. Your account is ready in a minute.', 'mouse-pointer-click'],
                ['Send us your old host login', 'Share it from the client area. We copy files, databases and email while your old site keeps running.', 'key-round'],
                ['Point your domain', 'We check everything works on a preview link, then you update nameservers. No downtime.', 'globe'],
            ],
            'faq' => [
                ['Can you move my site from another host?', 'Yes. Our team migrates websites, databases and email for free on every plan. Most moves finish within 24 hours.'],
                ['Is there a setup fee?', 'No. You pay the plan price shown and nothing else.'],
                ['What does "unmetered bandwidth" mean?', 'We do not charge for traffic. Normal website use is covered; see our acceptable use policy for fair-use limits on CPU and memory.'],
                ['Can I upgrade later?', 'Yes, upgrade from the client area at any time. You only pay the difference for the rest of your billing period.'],
            ],
        ],
        'wordpress' => [
            'use_cases' => [
                ['pen-line', 'Bloggers and creators', 'Fast pages and safe updates, so you can focus on writing.'],
                ['shopping-bag', 'WooCommerce stores', 'Caching that keeps carts and checkouts quick on busy days.'],
                ['users', 'Agencies', 'Staging sites to show clients changes before they go live.'],
                ['newspaper', 'News and magazines', 'LiteSpeed Cache handles traffic spikes when a story takes off.'],
            ],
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
        'unlimited' => [
            'use_cases' => [
                ['user', 'Personal websites', 'Your first website, a resume or a family blog at the lowest cost.'],
                ['store', 'Small business sites', 'A clean site with your own email for a local shop or service.'],
                ['megaphone', 'Landing pages', 'Pages for a campaign, an event or a product launch.'],
                ['graduation-cap', 'Learning and testing', 'Try WordPress, PHP or a new idea without spending much.'],
            ],
            'menu' => 'Unlimited SSD and bandwidth from a tiny price',
            'seo_title' => 'Unlimited Web Hosting in India: Unlimited SSD and Bandwidth',
            'headline' => 'Unlimited hosting for the price of a cup of tea.',
            'intro' => 'Unlimited SSD storage and bandwidth with free SSL and a control panel. Start with one site, grow to unlimited websites, and get a free .com on yearly Apex.',
            'compare' => [
                ['Free SSL', [true, true, true, true]],
                ['Control panel', [true, true, true, true]],
                ['Free .com domain on yearly plans', [false, false, false, true]],
            ],
            'faq' => [
                ['What does "unlimited" cover?', 'Storage and bandwidth are not metered for normal website use. Fair-use limits on CPU and memory keep every site on the server fast; see our acceptable use policy.'],
                ['Which plan includes a free domain?', 'Apex includes a free .com domain when you pay yearly.'],
                ['Can I move up to Premium or Cloud hosting later?', 'Yes. Upgrade from the client area at any time and pay only the difference for the rest of your term.'],
                ['Is there a setup fee?', 'No. You pay the plan price shown and nothing else.'],
            ],
        ],
        'cloud' => [
            'use_cases' => [
                ['trending-up', 'Growing stores', 'More memory and CPU when your store outgrows shared hosting.'],
                ['users', 'Agencies with many sites', 'Room for dozens of client sites on one fast plan.'],
                ['activity', 'High-traffic sites', 'Resources reserved for you, so busy hours stay smooth.'],
                ['layout-dashboard', 'Web apps and portals', 'PHP apps, CRMs and dashboards without managing a server.'],
            ],
            'menu' => 'More memory for busy sites, free domain on yearly plans',
            'seo_title' => 'Cloud Hosting in India: 4 GB RAM, NVMe, Free Domain',
            'headline' => 'Cloud hosting with room for traffic spikes.',
            'intro' => '4 GB of memory and NVMe storage on every plan, unlimited bandwidth, email and subdomains, and a free domain when you pay yearly.',
            'compare' => [
                ['Free SSL', [true, true, true]],
                ['Unlimited subdomains', [true, true, true]],
                ['Unlimited email accounts', [true, true, true]],
                ['Free domain on yearly plans', ['.in', '.com', '.com']],
            ],
            'faq' => [
                ['How is cloud hosting different from Premium hosting?', 'Cloud plans give every account 4 GB of memory, so busy stores and portals stay quick when traffic jumps. You still manage your sites from a control panel, not a server.'],
                ['Does the price go up when I renew?', 'No. Each plan renews at the same rate as the term you choose.'],
                ['Which domain do I get free?', 'Power includes a free .in domain and Advanced and Ultra a free .com, when you pay yearly.'],
                ['Can you move my site here?', 'Yes. Our team migrates websites, databases and email for free.'],
            ],
        ],
        'vps-managed' => [
            'use_cases' => [
                ['code', 'Web developers', 'Hand off server care and spend your time on client work.'],
                ['shopping-bag', 'E-commerce', 'Stores that need speed, security and a team on call.'],
                ['newspaper', 'High-traffic blogs', 'A tuned LiteSpeed server for big audiences.'],
                ['building-2', 'CRM and ERP hosting', 'Business software on a secure, monitored server.'],
            ],
            'menu' => 'Our server team runs your VPS',
            'seo_title' => 'Fully Managed VPS Hosting: cPanel, LiteSpeed, Server Team',
            'seo_description' => 'Add a management plan to any VPS: our server team installs cPanel & WHM with LiteSpeed, applies security updates and watches your server.',
            'headline' => 'Managed VPS hosting, worry-free.',
            'intro' => 'Managed VPS is not a separate server: pick any of our VPS plans and add a management plan. Our server team installs cPanel & WHM with LiteSpeed, sets everything up, applies security updates and watches the server for you.',
            'includes' => [
                ['layout-dashboard', 'cPanel & WHM with LiteSpeed', 'Installed on your VPS with every management plan, for easy site management and fast pages.'],
                ['shield-check', 'Security patches', 'We apply OS and software updates for you.'],
                ['history', 'Backups', 'Advanced Managed includes 50 GB of free backup space.'],
                ['activity', 'Monitoring', 'Our team watches your server and often fixes issues before you notice.'],
                ['truck', 'Free website migration', 'We move your existing sites to your managed VPS.'],
                ['headset', 'Server team support', 'Help from the people who run the servers, by chat and ticket.'],
            ],
            'faq' => [
                ['What does managed VPS mean?', 'We handle the server administration for you: initial setup, OS updates, security patches, monitoring and troubleshooting, so you can focus on your business.'],
                ['Do I buy a VPS separately?', 'Yes. Pick any VPS (Developer, Canada, Europe, Business SSD or Business NVMe), then add a management plan in the same order, or later for a VPS you already have. Every management plan is valid on all our VPS servers.'],
                ['Can I just get cPanel or WHM on my VPS?', 'Yes. Every management plan includes the control panel installed and set up by our team. Basic Managed is the simplest way to get cPanel & WHM on a VPS.'],
                ['Which plan should I choose?', 'Basic covers setup, a control panel, LiteSpeed and server team support. Standard adds Imunify360 and Softaculous. Advanced adds CloudLinux, a weekly report and 50 GB of backup.'],
                ['Can I scale my server later?', 'Yes. Grow CPU, memory and NVMe storage as you need; contact sales to plan the upgrade.'],
            ],
        ],
        'workspace' => [
            'menu' => 'Gmail on your domain with Google Workspace',
            'seo_title' => 'Business Gmail: Google Workspace Business Email in India',
            'headline' => 'Professional Gmail for your business.',
            'intro' => 'Google Workspace on your own domain: Gmail, Google Meet, Drive, Docs, Calendar and Google security, set up by our team.',
            // Spotlight next to the plan card: everything in the plan (follows the plan's features in ambition_pricing).
            'included' => [
                ['mail', 'Gmail on your domain', 'you@yourcompany.com, with Google spam and phishing filters.'],
                ['video', 'Google Meet', 'Video meetings and screen sharing from any device.'],
                ['calendar-days', 'Google Calendar', 'Shared calendars and easy meeting scheduling.'],
                ['messages-square', 'Google Chat & Keep', 'Team chat and shared notes.'],
                ['file-text', 'Docs, Sheets, Slides & Forms', 'Create and edit together in real time.'],
                ['hard-drive', '30 GB per user', 'Cloud storage in Drive for mail and files.'],
                ['smartphone', 'Mobile & desktop', 'Android, iPhone, tablets and any browser.'],
                ['shield-check', 'Security & admin controls', 'Add users, reset passwords and manage devices.'],
            ],
            'uses_title' => 'Built for the way businesses work',
            'uses_intro' => 'One login for email, meetings, files and documents, on your own brand.',
            'use_cases' => [
                ['badge-check', 'A professional identity', 'info@, sales@ and support@ on your domain build trust with every email you send.'],
                ['users', 'Teams that work together', 'Share files and edit the same document at the same time, no attachments flying around.'],
                ['video', 'Meetings without extra apps', 'Start a Meet call from Gmail or Calendar and invite clients with a link.'],
                ['lock', 'Control when people leave', 'Staff accounts belong to the business: suspend a user and keep their mail and files.'],
            ],
            'steps_title' => 'Set up for you in three steps',
            'steps_intro' => 'You place the order; we do the technical work.',
            'steps' => [
                ['Order your users', 'Choose how many mailboxes you need and pay with UPI, cards or net banking. Invoice included.', 'shopping-cart'],
                ['We connect your domain', 'Our team verifies your domain and sets the MX, SPF and DKIM records, then activates Workspace.', 'globe'],
                ['Move your old email', 'We migrate your existing mailbox for free, so nothing is lost when you switch.', 'mail-check'],
            ],
            'compare_title' => 'Business Gmail vs free Gmail',
            'compare' => [
                // [feature, free gmail.com, Google Workspace]
                ['Email address', 'name@gmail.com', 'you@yourcompany.com'],
                ['Storage', '15 GB shared', '30 GB per user'],
                ['Ads in Gmail', 'Yes', 'No'],
                ['Admin console for your team', 'No', 'Yes'],
                ['Accounts owned by the business', 'No', 'Yes'],
                ['Setup and migration by our team', 'No', 'Yes, free'],
                ['Invoice for your business', 'No', 'Yes'],
            ],
            'faq' => [
                ['What is Google Workspace?', 'Google\'s business email and productivity suite, with Gmail, Meet, Drive, Docs and more.'],
                ['Will I get email on my own domain?', 'Yes. Create addresses like info@yourdomain.com or support@yourdomain.com.'],
                ['Do you help with setup?', 'Yes. Our team handles DNS, activation and email configuration, and can migrate your old email for free.'],
                ['Can I use it on my phone?', 'Yes. Google Workspace works on Android, iPhone, desktop and tablets.'],
            ],
        ],
        'vps' => [
            'use_cases' => [
                ['globe', 'Websites and portfolios', 'Host sites with your own stack and full control.'],
                ['workflow', 'Automations and APIs', 'Bots, scripts, cron jobs and APIs that run around the clock.'],
                ['building-2', 'Business applications', 'ERP, CRM, accounting and internal tools on a private server.'],
                ['code', 'Development and testing', 'Docker, CI runners and staging environments with root access.'],
            ],
            'menu' => '53 Linux VPS plans in USA, India, Canada and Europe',
            'seo_title' => 'Cloud VPS Hosting: 53 Linux VPS Plans in 4 Locations',
            'headline' => 'Cloud power, your way.',
            'intro' => 'From small development projects to demanding cloud workloads: 53 Linux VPS plans across USA, India, Canada and Europe, from 1 vCPU and 2 GB to 20 vCPU and 96 GB.',
            // Plan sections of /hosting/vps, in the live order. 'options' = slug prefix => toggle label (one option = no toggle).
            'series' => [
                'developer' => [
                    'title' => 'Developer Cloud VPS', 'icon' => 'code',
                    'intro' => 'Practical Linux VPS plans for personal projects, test environments, small websites and applications. Choose USA or India; SSD plans start at 2 GB RAM.',
                    'options' => ['vps-dev-usa-' => 'USA', 'vps-dev-in-' => 'India'],
                    'note' => null,
                ],
                'canada' => [
                    'title' => 'Canada Cloud VPS', 'icon' => 'map-pin',
                    'intro' => 'Simple Linux VPS options hosted in Canada: three SSD plans with straightforward monthly pricing.',
                    'options' => ['vps-ca-' => 'Canada'],
                    'note' => 'Bandwidth and additional IPs for Canada plans are confirmed by our team before setup.',
                ],
                'europe' => [
                    'title' => 'Europe Cloud VPS', 'icon' => 'globe',
                    'intro' => 'Pick your tier: Standard is the accessible entry point, Pro gives larger NVMe configurations for heavier workloads. Six Linux plans in each.',
                    'options' => ['vps-eu-std-' => 'Standard', 'vps-eu-pro-' => 'Pro'],
                    'note' => 'The entry Standard 8 GB plan uses SSD; every other Standard and every Pro plan uses NVMe.',
                ],
                'business' => [
                    'title' => 'Business NVMe VPS', 'icon' => 'briefcase',
                    'intro' => 'Higher-memory Linux VPS with NVMe storage for production apps, multiple services and demanding projects. Pick USA or India.',
                    'options' => ['vps-biz-usa-' => 'USA', 'vps-biz-in-' => 'India'],
                    'note' => 'All 7 plans include NVMe storage and a 1 Gbps network port.',
                ],
                'business-ssd' => [
                    'title' => 'Business SSD VPS', 'icon' => 'hard-drive',
                    'intro' => 'The same higher-memory sizes as Business NVMe on SSD storage, for a lower monthly price. Pick USA or India.',
                    'options' => ['vps-bizssd-usa-' => 'USA', 'vps-bizssd-in-' => 'India'],
                    'note' => 'All 7 plans include SSD storage and a 1 Gbps network port.',
                ],
            ],
            // Every VPS is self-managed. The vps-managed plans add a control panel and our server team to any VPS.
            'panel_addon' => [
                'title' => 'Want cPanel & WHM on your VPS?',
                'intro' => 'Every VPS above is self-managed: you get full root access and install what you like. Add a management plan to any VPS and our server team installs cPanel & WHM with LiteSpeed, sets the server up and looks after it for you.',
            ],
            'os' => [
                ['ubuntu', 'Ubuntu', '24.04 LTS', 'apt'],
                ['debian', 'Debian', '12', 'apt'],
                ['almalinux', 'AlmaLinux', '9', 'dnf'],
                ['rocky', 'Rocky Linux', '9', 'dnf'],
            ],
            'kvm_specs' => [
                ['Virtualisation', 'Linux VPS with full root access and your own resources', 'box'],
                ['Processor', 'vCPU cores as listed on each plan', 'cpu'],
                ['Storage', 'SSD or NVMe, listed on each plan', 'hard-drive'],
                ['Network', 'Monthly transfer as listed on the plan; 1 Gbps port on Business SSD and NVMe', 'network'],
                ['Access', 'Full root, choice of Linux OS; Windows on request', 'terminal'],
                ['Locations', 'USA, India, Canada and Europe; more on request', 'map-pin'],
            ],
            'managed_compare' => [
                ['Root access', 'Yes', 'Yes, with our team managing the server'],
                ['Control panel', 'Install your own', 'cPanel & WHM, set up for you'],
                ['OS & security updates', 'You', 'Our team'],
                ['Web server', 'Your choice', 'LiteSpeed, tuned by us'],
                ['Setup and migration', 'You', 'Done by our server team'],
                ['Best for', 'Developers, custom stacks, bots, game servers', 'Businesses that want server power without sysadmin work'],
            ],
            'faq' => [
                ['Which operating systems can I install?', 'Ubuntu, Debian, AlmaLinux and Rocky Linux are one-click on deploy, and you can reinstall any time. Contact support for a custom ISO.'],
                ['What is the difference between self-managed and fully managed?', 'A self-managed VPS is a clean server with full root access. Add a management plan and our server team sets up a control panel and LiteSpeed, applies updates and monitors it. See the comparison above.'],
                ['Can I change the server location?', 'Developer Cloud and Business plans come in USA or India. Canada Cloud is hosted in Canada and Europe Cloud in Europe, with Standard and Pro tiers. Ask sales about other locations.'],
                ['Are SSD and NVMe the same?', 'No. NVMe is faster. Each plan lists its storage type, so check the card of the plan before you order.'],
                ['Are Windows VPS plans available?', 'Yes. Windows RDP is a ready Windows 10 computer, and Residential VPS runs Linux or Windows; both are in the VPS menu. Ask our sales team for larger configurations.'],
                ['How fast is provisioning?', 'VPS servers are usually ready within 5 minutes of payment.'],
                ['Can I upgrade without migrating?', 'Yes. Resize CPU, memory and storage from the client area; a reboot applies the change.'],
            ],
        ],
        // /hosting/agency (owner, 2026-12-10): cPanel accounts for an agency's clients; plans + prices in ambition_pricing (group agency).
        'agency' => [
            'menu' => 'cPanel accounts for every client site',
            'seo_title' => 'Agency Hosting: cPanel for Every Client, NVMe, WHM',
            'headline' => 'Agency hosting for every client you take on.',
            'intro' => 'Give each client their own cPanel account with guaranteed CPU and memory, on fast NVMe storage. Start with 20 to 160 accounts and add more as your agency grows.',
            'plans_intro' => 'Every plan includes the cPanel accounts shown, with a paid upgrade up to the listed total. Billed monthly; prices update with the currency you choose.',
            'features' => [
                ['users', 'A cPanel account per client', 'Separate logins, files, email and databases for every client site.'],
                ['gauge', 'Guaranteed resources', 'Each account gets its own CPU cores and memory, so one busy site cannot slow the others.'],
                ['hard-drive', 'NVMe storage pool', 'Fast NVMe storage shared across your accounts the way you need it.'],
                ['trending-up', 'Grow when you are ready', 'Add paid accounts up to your plan\'s total, or move to the next plan.'],
                ['truck', 'Free migrations', 'Our team moves your client sites from any provider.'],
                ['headset', '24/7 expert support', 'Hosting engineers by ticket at any hour, and on WhatsApp from 9:00 am to 11:59 pm IST.'],
            ],
            'faq' => [
                ['How many client sites can I host?', 'Each plan includes a set number of cPanel accounts (20, 40, 80 or 160). You can buy more accounts up to the total shown on the plan, or move to a bigger plan.'],
                ['Are resources really separate for each account?', 'Yes. Every cPanel account has its own CPU and memory allocation, so a traffic spike on one client site does not slow down the rest.'],
                ['Can you move my existing client sites?', 'Yes. Migrations are free: share your current host details and our team moves the sites and email with no downtime.'],
                ['Can I pay in USD or EUR?', 'Yes. Choose your currency at the top of the page or at checkout.'],
            ],
        ],
        // /agent-hosting (live: ambitionhost.in/agent-hosting). Self-managed VPS sized for AI agent and workflow tools.
        // The tools are independent open-source projects: their names show compatible use, not a partnership.
        'agent' => [
            'menu' => 'Your own VPS for n8n, Hermes Agent and OpenClaw',
            'seo_title' => 'AI Agent VPS Hosting: Run n8n, Hermes Agent and OpenClaw',
            'seo_description' => 'Self-managed Linux VPS with full root access for AI agents and automation: run n8n, Hermes Agent or OpenClaw on servers sized for them.',
            'eyebrow' => 'Infrastructure for your next idea',
            'headline' => 'Your agents. Your workflows. Your own VPS.',
            'intro' => 'Self-managed Linux VPS plans with full root access, sized for AI agents and automation tools like n8n, Hermes Agent and OpenClaw. Pick the CPU, memory and storage you need and install the stack you choose.',
            'plans_intro' => 'Ten self-managed plans, from 2 vCPU and 4 GB to 20 vCPU and 96 GB. Prices are per month.',
            'plans_note' => 'Maple to Infinity, billed monthly',
            'tools_title' => 'Bring the tools you love',
            'tools_intro' => 'These open-source projects run well on a VPS like ours. Each is a separate project with its own documentation and license; we provide the server.',
            // [lucide icon, name, what it does, documentation URL]
            'tools' => [
                ['workflow', 'n8n', 'Workflow automation that connects AI models to your apps, sheets, inboxes and APIs.', 'https://docs.n8n.io/hosting/'],
                ['bot', 'Hermes Agent', 'An open-source AI agent you can run and extend on your own server.', 'https://hermes-agent.nousresearch.com/docs'],
                ['messages-square', 'OpenClaw', 'A self-hosted AI assistant you can reach from the chat apps you already use.', 'https://docs.openclaw.ai'],
            ],
            'bundle' => [
                'title' => 'AI Bundle: Hermes Agent + n8n',
                'text' => 'Running an agent and your workflows side by side? The Prime plan and above give both room to work on one server.',
                'from' => 'agent-prime',
            ],
            'choices_title' => 'Built around your choices',
            'choices' => [
                ['terminal', 'Full root access', 'Install any tool, runtime or database. The server is yours to configure.'],
                ['layers', 'Your own stack', 'Docker, Node.js, Python or plain systemd services: run them the way you like.'],
                ['key-round', 'Your AI providers', 'Connect the model APIs you prefer with your own keys. Usage is billed by the provider.'],
                ['trending-up', 'Room to grow', 'Start small and move to a larger plan as your agents and workflows grow.'],
            ],
            'use_cases_title' => 'From idea to workflow',
            'use_cases' => [
                ['mail', 'Inbox and support helpers', 'Sort, summarise and draft replies to customer messages around the clock.'],
                ['workflow', 'Business automations', 'Move data between your CRM, sheets and apps with n8n workflows.'],
                ['bot', 'Personal agents', 'Run an assistant that works through tasks and remembers your context.'],
                ['code', 'Prototypes and APIs', 'Test agent ideas, webhooks and small services on a server you control.'],
            ],
            'steps_title' => 'Choose. Configure. Connect.',
            'steps_intro' => 'The path from an empty server to a running workflow.',
            'steps' => [
                ['Choose a plan', 'Pick the CPU, memory and storage your tools need. The button opens the same plan on DeveloperJet.', 'mouse-pointer-click'],
                ['Get your server', 'Complete the order on DeveloperJet. Your Linux VPS is set up with full root access.', 'server'],
                ['Install your tools', 'Follow each project\'s documentation to install n8n, Hermes Agent, OpenClaw or your own stack.', 'download'],
                ['Connect your apps', 'Add your AI provider keys and link the apps your workflows use.', 'plug'],
            ],
            'faq' => [
                ['Am I buying an AI agent or a VPS?', 'A VPS. You get the server infrastructure; n8n, Hermes Agent and OpenClaw are separate open-source projects. Their names show compatible use cases, not a partnership.'],
                ['Are installation and AI model usage included?', 'No. You install and run the tools yourself. If your workflows call an external AI API, its usage is billed by that provider.'],
                ['Which plan should I choose?', 'Start from what your tools need. A single workflow tool runs on the smaller plans; running an agent and n8n together, or many workflows at once, is more comfortable on Prime or above. You can move to a larger plan later.'],
                ['Can these plans run local AI models?', 'They have no GPU. Small models can run on the CPU, but local inference may be slow. Most agents call a hosted model API instead.'],
                ['Is every tool open source and free?', 'Each tool has its own license, so check it before you use it commercially. For example, self-hosted n8n uses the Sustainable Use License.'],
                ['Are prices monthly?', 'Yes, prices are per month. You order and pay on DeveloperJet, where their price, billing and terms apply.'],
            ],
        ],
        // /windows-rdp and /residential-vps (owner 2027-01-01, his page files pc.html and residential-vps.html). Never state storage,
        // bandwidth or a delivery time: they were not given.
        'rdp' => [
            'menu' => 'A ready Windows 10 computer in the cloud',
            'seo_title' => 'Windows RDP in India: Windows 10 Cloud Computer',
            'seo_description' => 'A ready Windows 10 computer in the cloud, located in India. Open it with Remote Desktop from your own PC or Mac, with full admin access.',
            'badge' => 'Remote Desktop (RDP)',
            'headline' => 'Upgrade your PC anytime, in the cloud.',
            'intro' => 'Get high performance without buying a new computer: up to 16 cores and 32 GB of memory, with Windows 10 ready to use. Automate your tasks and keep them running 24/7, even when your own PC is off.',
            'plans_intro' => 'The same Windows 10 computer in three sizes. Pay month by month; it renews at the same price.',
            'get_title' => 'What you get',
            'get' => [
                ['app-window', 'Windows 10, ready', 'Already installed, so there is nothing to set up. Need Linux instead? Tell us and we set it up for you.'],
                ['shield-check', 'Full admin access', 'Install your software and change settings, like on your own computer.'],
                ['map-pin', 'Located in India', 'Your cloud computer is based in India.'],
                ['mouse-pointer-click', 'Remote control', 'Use it from your own PC or Mac over the internet.'],
            ],
            'steps_title' => 'How it works',
            'steps_intro' => 'RDP means Remote Desktop Protocol: you see the cloud computer in a window and use it with your own keyboard and mouse.',
            'steps' => [
                ['Message us on WhatsApp', 'Press Order on WhatsApp on the plan you want. The message is already written for you.', 'message-circle'],
                ['Pay and send the screenshot', 'We tell you how to pay on WhatsApp. Send the payment screenshot in the same chat.', 'receipt'],
                ['Receive login details', 'Our team sets up the computer and puts its address, username and password in your client account. No account yet? We create one for you.', 'key-round'],
                ['Connect', 'Open Remote Desktop on your PC or Mac, sign in and start working.', 'monitor-check'],
            ],
            'connect' => [
                ['laptop', 'From a Windows PC', ['Open the Start menu and search for Remote Desktop Connection.', 'Type the computer address we sent you.', 'Click Connect.', 'Enter your username and password.']],
                ['laptop-minimal', 'From a Mac', ['Install the Windows App by Microsoft from the Mac App Store.', 'Open it, click + and choose Add PC.', 'Type the computer address we sent you and save.', 'Open the saved PC and enter your username and password.']],
            ],
            'fits' => [
                'It runs in the cloud, so programs keep running after you switch off your own computer.',
                'You see the same desktop from home, the office or while travelling.',
                'You install the Windows software you are licensed to use.',
            ],
            'limits' => [
                'It needs an internet connection: without one you cannot see the desktop.',
                'The plans on this page come with Windows 10. For a Linux desktop, send us your requirement with the form below.',
                'No spam, phishing, hacking, fraud or any illegal activity.',
            ],
            'linux' => [
                'title' => 'Need Linux instead?',
                'intro' => 'We can give you Linux too. Tell us your requirement and our team replies with what fits.',
                'points' => [
                    ['terminal', 'Your choice of Linux', 'Name the system you want, such as Ubuntu or Debian, or ask us which one fits.'],
                    ['cpu', 'Your size', 'Tell us the CPU, RAM and storage you need, and what you will run on it.'],
                    ['headset', 'A person answers', 'Send the form, or talk to our sales or support team on WhatsApp.'],
                ],
            ],
            'use_cases' => [
                ['house', 'Work from anywhere', 'Open the same desktop from home or while travelling.'],
                ['clock', 'Round-the-clock software', 'Let programs keep running after you switch off your own computer.'],
                ['graduation-cap', 'Students', 'Practise and learn Windows software on a separate computer.'],
                ['building-2', 'Small businesses', 'Keep business software on a computer your team member can reach remotely.'],
            ],
            'faq' => [
                ['Do I need technical skills?', 'No. If you can use a Windows computer, you can use this. Our support team can help you connect.'],
                ['Can I choose another operating system?', 'The plans here come with Windows 10. If you need Linux, we can give you that too: send the form on this page with your requirement, or talk to our sales or support team.'],
                ['Can I install my own software?', 'Yes, you have full admin access. Use software you are licensed to use.'],
                ['Can I use a Mac?', 'Yes. Connect with the Windows App by Microsoft.'],
                ['How do I order and pay?', 'On WhatsApp, with our sales or support team: they tell you how to pay, and you send the payment screenshot in the same chat. These plans are not sold in the website cart.'],
                ['Do I need an account?', 'Your login details and invoice are kept in a client account. If you have none, our sales team creates it for you.'],
                ['What about storage, bandwidth or refunds?', 'Ask our sales team about storage and bandwidth before you order. Servers are non-refundable once active; the full rules are in our refund policy.'],
            ],
        ],
        'residential' => [
            'menu' => 'Indian ISP IP, Linux or Windows',
            'seo_title' => 'Residential VPS in India: ISP IP, Linux or Windows',
            'seo_description' => 'A server in India with a genuine ISP residential IP and full root or admin access. Run Ubuntu, Debian, AlmaLinux and more, or Windows.',
            'badge' => 'ISP residential IP',
            'headline' => 'Get the benefit of a residential IP.',
            'intro' => 'Your own server in India with a genuine ISP residential IP and full root or admin access. Run Linux or Windows, and automate your tasks 24/7.',
            'plans_intro' => 'Every plan has the residential IP and your choice of system. Pay month by month; it renews at the same price.',
            'get_title' => 'Key benefits',
            'get' => [
                ['house-wifi', 'Genuine residential IP', 'Your server uses a real ISP residential IP address.'],
                ['map-pin', 'Located in India', 'Work with an Indian location for your projects and testing.'],
                ['key-round', 'Full control', 'Root or admin access. Install and configure what you need.'],
                ['layers', 'Linux or Windows', 'Pick the system that suits your software.'],
            ],
            'os_title' => 'Choose your operating system',
            'os_intro' => 'Tell us your choice on WhatsApp when you order.',
            'os' => [['Ubuntu', 'Linux'], ['Debian', 'Linux'], ['AlmaLinux', 'Linux'], ['Rocky Linux', 'Linux'], ['Fedora', 'Linux'], ['CentOS Stream', 'Linux'], ['Windows', 'Admin access']],
            'steps_title' => 'How to order',
            'steps_intro' => null,
            'steps' => [
                ['Message us on WhatsApp', 'Press Order on WhatsApp on the plan you want, and name the Linux system you need, or Windows.', 'message-circle'],
                ['Pay and send the screenshot', 'We tell you how to pay on WhatsApp. Send the payment screenshot in the same chat.', 'receipt'],
                ['Receive login details', 'They appear in your client account; if you have none, we create it. Connect with SSH for Linux or Remote Desktop for Windows.', 'key-round'],
            ],
            'fits' => [
                'Your server reaches the internet through an IP address issued by an Indian internet provider, not a data centre range.',
                'You can open your own websites and ads the way a visitor in India sees them.',
                'You host apps and bots that follow the rules of the services they use.',
            ],
            'limits' => [
                'Websites make their own decisions: a residential IP does not guarantee that every site or app accepts it.',
                'Do not click your own ads, create fake traffic or break the rules of another service.',
                'No spam, phishing, hacking, fraud or any illegal activity. We suspend servers used for it.',
            ],
            'use_cases' => [
                ['code', 'Development and testing', 'Build and test software on a separate machine.'],
                ['bot', 'Apps and bots', 'Host your applications and rule-abiding bots.'],
                ['search-check', 'Check your sites and ads', 'View your own sites and ads as a user in India would.'],
                ['laptop', 'Remote work', 'Reach your work environment from your own computer.'],
            ],
            'faq' => [
                ['What is a residential IP?', 'It is an IP address issued by an internet service provider for residential connections, rather than a typical data centre range.'],
                ['Do I get full access?', 'Yes. You get root access on Linux or admin access on Windows.'],
                ['How do I connect?', 'Linux servers are usually managed with SSH. For Windows, use the login details with a remote desktop app.'],
                ['How do I order and pay?', 'On WhatsApp, with our sales or support team: they tell you how to pay, and you send the payment screenshot in the same chat. These plans are not sold in the website cart.'],
                ['Do I need an account?', 'Your login details and invoice are kept in a client account. If you have none, our sales team creates it for you.'],
                ['When is support available?', 'Support tickets are open 24/7, in Hindi and English.'],
                ['What about storage, bandwidth or refunds?', 'Ask our sales team about storage and bandwidth before you order. Servers are non-refundable once active; the full rules are in our refund policy.'],
            ],
        ],
        'email' => [
            'use_cases' => [
                ['rocket', 'Startups', 'Look established from the first email you send.'],
                ['handshake', 'Sales teams', 'Shared contacts and a mailbox for every person on the team.'],
                ['school', 'Schools and clinics', 'Separate addresses for staff and departments.'],
                ['users', 'Agencies', 'Professional email for every client you build a site for.'],
            ],
            'menu' => 'Professional email on your domain',
            'seo_title' => 'Business Email Hosting in India: Your Domain, Per Mailbox',
            'headline' => 'Email on your own domain, delivered to the inbox.',
            'intro' => 'Professional mailboxes like you@yourbrand.in with spam filtering, SPF, DKIM and DMARC set up for you, and sync to every phone and laptop. Priced per mailbox.',
            'dns' => [
                ['MX', '@', 'mx1.ambitionhost.com', '10'],
                ['MX', '@', 'mx2.ambitionhost.com', '20'],
                ['TXT', '@', 'v=spf1 include:_spf.ambitionhost.com ~all', ''],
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
            ],
            'faq' => [
                ['Can I keep my website with another host?', 'Yes. Point only your MX and TXT records to us and your website keeps running where it is.'],
                ['How is the price calculated?', 'Plans are priced per mailbox per month. Use the calculator above, then choose the number of mailboxes in the cart.'],
                ['Can you move my existing email?', 'Yes. We import mail from Gmail, Google Workspace, Microsoft 365 or any IMAP server for free.'],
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
    /*
    | Closing call-to-action band, one per page (components/cta-band, copy="{key}").
    | key => [title, text, primary button, secondary button]. Links are set by the page; prices never go here.
    */
    'cta' => [
        'home' => ['Launch your website today.', 'Free migration from your current host and an invoice with every payment.', 'See hosting plans', 'Talk to sales'],
        'shared' => ['Move your site to faster hosting today.', 'Our engineers migrate your site for free, and new customers on a yearly plan get a 30-day refund policy if we cannot resolve an issue within 72 hours.', 'See premium plans', 'Talk to sales'],
        'unlimited' => ['Get your first website online today.', 'Pick a plan, add a domain and start building. Upgrade to premium hosting any time.', 'See unlimited plans', 'Talk to sales'],
        'wordpress' => ['Give your WordPress site a faster home.', 'LiteSpeed Cache, staging and daily backups from day one, and a free move from your current host.', 'See WordPress plans', 'Talk to sales'],
        'cloud' => ['Room to grow, without running a server.', 'Guaranteed CPU and memory with cPanel, managed by our team. We move your site for free.', 'See cloud plans', 'Talk to sales'],
        'vps' => ['Your server, ready in minutes.', 'Pick a series and a location, choose your OS and get full root access. Add management whenever you like.', 'Find your VPS', 'Talk to sales'],
        'vps-managed' => ['Let our server team run your VPS.', 'cPanel & WHM installed, patched and monitored, with engineers on call for your server.', 'See management plans', 'Talk to sales'],
        'agency' => ['Host every client site on one plan.', 'cPanel accounts for each client, guaranteed CPU and memory per account, and a free move from your current host.', 'See agency plans', 'Talk to sales'],
        'agent' => ['Run your agents on a server you control.', 'A self-managed Linux VPS with full root access for your agent and workflow tools.', 'See agent VPS plans', 'Talk to sales'],
        'rdp' => ['Your cloud computer is a few clicks away.', 'Choose a plan and order it on WhatsApp, or ask us which one suits you.', 'Choose a plan', 'Talk to sales'],
        'residential' => ['Ready to set up your server?', 'Pick a plan and order it on WhatsApp, or ask us which one fits your work.', 'Choose a plan', 'Talk to sales'],
        'ai' => ['Run your own AI, on servers in India.', 'Open models, n8n and a vector database, preinstalled. Your prompts and documents stay on your server.', 'See AI plans', 'Talk to an engineer'],
        'email' => ['Email that matches your brand.', 'Mailboxes on your domain, DNS set up for you and a free import from your old provider.', 'See email plans', 'Talk to sales'],
        'workspace' => ['Bring Gmail and Meet to your domain.', 'We set up DNS and activation, and move your old email across for free.', 'See the plan', 'Talk to sales'],
        'domains' => ['Your name is waiting.', 'Search once and see every extension with its renewal price. Add hosting and email on the same invoice.', 'Search domains', 'See domain offers'],
        'transfer' => ['Bring your domain home.', 'Zero downtime, one year added, and renewal prices shown up front.', 'Start a transfer', 'Talk to sales'],
        'offers' => ['Claim your domain deal.', 'Message our sales team with the name you want; we confirm the price before you pay.', 'Claim an offer', 'Check availability'],
        'sales' => ['Not sure which plan fits?', 'Tell us about your site or app and we will suggest the right plan, with no obligation.', 'Send us a message', 'See current offers'],
        'about' => ['Host with people you can talk to.', 'Servers in India, prices in rupees and engineers who answer.', 'See hosting plans', 'Contact us'],
    ],

    /*
    | Shared page sections (components/product/why-us, use-cases, cross-sell, steps).
    | Copy follows the live ambitionhost.in "Why choose" and "Need even more reasons" blocks. Keep every claim true.
    | why_us.{set}: title suffix after "Why choose {brand}", intro, items [icon, title, text].
    */
    'why_us' => [
        'hosting' => [
            'suffix' => '',
            'intro' => 'Everything a business website needs is included from day one, with a team that answers when you need it.',
            'items' => [
                ['badge-indian-rupee', 'Free domain with yearly plans', 'Selected yearly plans include a free .in or .com for the first year, so your name and your website start together.'],
                ['mouse-pointer-click', 'Super easy to use', 'cPanel with one-click installs for WordPress and 400+ apps. Email, databases and SSL take a few clicks.'],
                ['headset', 'Support 24/7', 'Open a ticket at any hour, or write on WhatsApp from 9:00 am to 11:59 pm IST. Plain answers, not scripts.'],
                ['lock', 'Free SSL on every site', 'Let\'s Encrypt certificates are issued and renewed automatically, so the padlock never lapses.'],
                ['archive-restore', 'Backups every day', 'Files and databases are backed up daily and kept for 7 days, and you can restore them yourself whenever you need.'],
                ['hard-drive', 'SSD storage on LiteSpeed', 'Every web hosting plan runs on SSD storage with LiteSpeed; Premium, WordPress and Cloud use faster NVMe drives.'],
            ],
        ],
        'domains' => [
            'suffix' => ' for your domain',
            'intro' => 'Fair prices on day one and at renewal, with the tools to manage your name yourself.',
            'items' => [
                ['badge-indian-rupee', 'Best renewal rates', 'The renewal price is shown before you buy and stays fair in year two and beyond. No surprise bills.'],
                ['settings-2', 'Easy to manage', 'Set nameservers, edit DNS records and turn on forwarding from one simple dashboard.'],
                ['shield-check', 'Free WHOIS privacy', 'Where the registry allows it, your personal details are hidden from public WHOIS lookups at no cost.'],
                ['lock', 'Domain lock', 'Your domain is protected against unauthorised transfers. Ask our support team when you decide to move it.'],
                ['arrow-right-left', 'Easy, fast transfers', 'Bring domains in with one year added to each, or move them out when you choose.'],
                ['headset', 'Help with DNS 24/7', 'Our team helps with DNS, email records and transfers at any hour, in plain language.'],
            ],
        ],
        'vps' => [
            'suffix' => ' for your VPS',
            'intro' => 'Clear specifications, fair INR pricing and real people behind every server.',
            'items' => [
                ['list-checks', 'Clear specifications', 'vCPU, RAM and storage are listed for every plan. Compare and pick without guesswork.'],
                ['globe', 'Four regions', 'Run your server in India, the USA, Canada or Europe, close to the people who use it.'],
                ['terminal', 'Full root access', 'Your own kernel and root SSH. Install any stack, panel or tool your project needs.'],
                ['hard-drive', 'SSD and NVMe storage', 'Each plan names its drive type; choose Business NVMe for the fastest disks.'],
                ['indian-rupee', 'Pay in INR', 'UPI, RuPay, cards or net banking, with a proper invoice. For USD, talk to our sales team.'],
                ['wrench', 'Management when you want it', 'Add cPanel & WHM and our server team to any VPS, now or later.'],
            ],
        ],
        'managed' => [
            'suffix' => ' for a managed VPS',
            'intro' => 'Your server, set up and looked after by our team, so you can focus on your websites and customers.',
            'items' => [
                ['badge-indian-rupee', 'Fair managed pricing', 'Management is priced as an add-on to your VPS, with no setup fees and no long-term contract.'],
                ['layout-dashboard', 'Effortless management', 'cPanel & WHM installed and configured for you, so you manage sites, not servers.'],
                ['headset', 'Dedicated server support', 'Our server team is on hand 24/7 for setup, fixes and questions.'],
                ['shield-check', 'Security handled', 'Security patches, firewall rules and hardening are applied for you and kept up to date.'],
                ['terminal', 'Root access on request', 'Need root? Ask on a ticket and we enable it after a short confirmation.'],
                ['zap', 'LiteSpeed on NVMe', 'LiteSpeed web server on NVMe storage for fast PHP and WordPress sites.'],
            ],
        ],
        'email' => [
            'suffix' => ' for business email',
            'intro' => 'Professional email on your own domain, set up by our team and supported around the clock.',
            'items' => [
                ['at-sign', 'Your name, your domain', 'you@yourbusiness.in on every card, invoice and quote builds trust from the first email.'],
                ['shield-check', 'Spam and virus filtering', 'Incoming mail is scanned, and SPF, DKIM and DMARC are set so your mail lands in the inbox.'],
                ['smartphone', 'Works on every device', 'Use webmail, or add your mailbox to Gmail, Outlook or the mail app on your phone.'],
                ['truck', 'Free email migration', 'We move your old mailboxes for you, so no message gets left behind.'],
                ['receipt-indian-rupee', 'INR billing', 'Pay with UPI, RuPay or cards and get a proper invoice for your books.'],
                ['headset', 'Support 24/7', 'Our team helps with DNS, setup on devices and delivery questions at any hour.'],
            ],
        ],
    ],

    // Free migration (live site: create account, share details, done by our experts).
    'migration' => [
        'title' => 'Free migration, done by our experts',
        'intro' => 'Moving from another host? Our team moves your website, databases and email for free, usually within a few hours.',
        'steps' => [
            ['Create your account', 'Sign up and pick a plan. Your hosting is ready in minutes.', 'user-plus'],
            ['Share your old host details', 'Send your current host login or a cPanel backup through a ticket or WhatsApp.', 'key-round'],
            ['We move everything', 'We copy files, databases and email and test them before you point your domain. No downtime.', 'circle-check'],
        ],
    ],

    // /domains: extension guide (descriptions from the live domains page) and FAQ.
    'domain_guide' => [
        'com' => 'The most popular extension in the world. Ideal for brands that sell across borders.',
        'in' => 'A unique symbol of India. Tells visitors and Google that you serve Indian customers.',
        'co.in' => 'The Indian business classic. Often available when the .in is taken.',
        'org' => 'The best known name for organisations, trusts, NGOs and communities.',
        'net' => 'The true internet original. A strong choice for tech, networks and services.',
        'online' => 'Short, modern and memorable. Great for startups and new projects.',
    ],
    'domain_faq' => [
        ['Which extension should I choose?', 'If your customers are in India, a .in or .co.in builds local trust. If you sell worldwide, pick .com. Many businesses register both so nobody else can take their name.'],
        ['How long does registration take?', 'Most domains are active within minutes of payment. Some country extensions take a little longer while the registry checks your details.'],
        ['What will the domain cost to renew?', 'The renewal price is shown next to every registration price in the table above. We email you reminders before expiry. To renew, contact our support or sales team, or press Renew in your client area and contact our support team after payment.'],
        ['Is WHOIS privacy included?', 'Yes, for free on every extension whose registry allows it. Some extensions, such as .in, do not publish personal details anyway.'],
        ['Can I use my domain with another host?', 'Yes. Point the nameservers anywhere, or edit DNS records in your dashboard to connect any website or email service.'],
        ['Can I transfer my domain to you?', 'Yes. Unlock it at your current registrar, get the EPP code and start the transfer here. One year is added to the registration.'],
    ],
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
        // Hero copy (SEO: the h1 carries "domain", "web hosting" and "VPS"). The highlight is drawn as animated gradient text.
        'headline' => ['Domains, web hosting & VPS', 'built to load fast.'],
        'lead' => 'Register your domain, launch on LiteSpeed NVMe hosting and grow into a VPS, all from one account. Free SSL, free migration and 24/7 support, with servers in India, the USA, Canada and Europe.',
        // Quick links under the hero search: [group, Lucide icon, colour, label]. Prices come from PricingService.
        'shortcuts' => [
            ['shared', 'globe', 'var(--color-cobalt)', 'Web hosting'],
            ['wordpress', 'layout-template', 'var(--color-violet)', 'WordPress'],
            ['vps', 'server', 'var(--color-emerald-strong)', 'KVM VPS'],
            ['email', 'mail', 'var(--color-rose)', 'Business email'],
        ],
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

    // Homepage section that puts Windows RDP and Residential VPS forward (components/home/cloud-computer, owner 2027-01-01).
    'cloud_computer' => [
        'badge' => 'New: cloud computers',
        'title' => 'Upgrade your PC anytime.',
        'highlight' => 'Get high performance now.',
        'intro' => 'Your next computer does not need a box on your desk. Open a powerful Windows computer in the cloud from the PC or Mac you already have, and put it to work today.',
        'points' => [
            ['gauge', 'High performance', 'Up to 16 cores and 32 GB of memory, with no new hardware to buy.', 'var(--color-cobalt)'],
            ['workflow', 'Automate your tasks right now', 'Set up your software once and let it do the repeat work for you.', 'var(--color-violet)'],
            ['clock', 'Working 24/7', 'Tasks keep running at night and after you switch off your own PC.', 'var(--color-emerald-strong)'],
        ],
        'residential' => [
            'title' => 'The benefit of a residential IP',
            'intro' => 'Most servers use an address from a data centre. Residential VPS goes online with an address issued by an Indian internet provider, the same kind a home broadband connection gets.',
            'compare' => [
                ['server', 'Usual server', 'Data centre address', 'Websites see a hosting company.'],
                ['house-wifi', 'Residential VPS', 'Address of an Indian ISP', 'Websites see an internet provider in India.'],
            ],
            'benefits' => [
                ['eye', 'See what India sees', 'Open your own website and ads the way a visitor in India gets them.'],
                ['flask-conical', 'Test like a real user', 'Check your app, prices and pages from a home-type connection, not from a data centre.'],
                ['bot', 'Run your own bots and tools', 'Keep them online 24/7 on your own server, within the rules of the services they use.'],
                ['key-round', 'Full control', 'Root or admin access with Linux or Windows, whichever your software needs.'],
            ],
            'note' => 'Websites make their own decisions, so a residential IP does not guarantee that every site accepts it.',
        ],
        'products' => [
            ['rdp', 'monitor', 'Upgrade your PC now', 'var(--color-cobalt)'],
            ['residential', 'house-wifi', 'Get a residential IP', 'var(--color-violet)'],
        ],
    ],

    'home_faq' => [
        ['Where are your servers located?', 'In an Indian data center, so your visitors in India get lower latency and your data stays in the country.'],
        ['Which payment methods do you accept?', 'UPI, RuPay, Visa, Mastercard and net banking for INR payments, and international cards for USD. Every payment comes with an invoice.'],
        ['Do you migrate websites for free?', 'Yes. Our team moves your files, databases and email from your current host at no cost on every hosting plan.'],
        ['Can I get a refund?', 'Yes, if you are a new customer on a yearly Shared (Premium and Unlimited) or Cloud hosting plan. Report the issue to our support team within 30 days of your first purchase; if we confirm it and cannot resolve it within 72 hours, you are eligible for a refund. If you have taken the free domain of your yearly plan, the hosting is not refundable. VPS, Windows RDP, Residential VPS, Agency hosting and domains are non-refundable once active. See our refund policy for details.'],
        ['Can I pay in US dollars?', 'Yes. Use the currency switch at the top of any page and every price updates to USD.'],
    ],
];
