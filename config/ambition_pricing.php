<?php

/*
|--------------------------------------------------------------------------
| AmbitionHost — Pricing SEED + FALLBACK catalogue
|--------------------------------------------------------------------------
|
| The LIVE source of truth for prices is the database:
|   currencies, hosting_plans, hosting_plan_prices, domain_tlds, domain_tld_prices
| which the Admin Pricing Manager (/admin/pricing, Phase 5) edits.
|
| This file is used for two things only:
|   1. `php artisan db:seed --class=PricingSeeder` seeds the DB from it.
|   2. App\Services\Pricing\PricingService falls back to it when the DB is
|      empty or unreachable, so the public site never renders without prices.
|
| NEVER hardcode a price in a Blade file. Use <x-price>, <x-tld-price> or
| PricingService. See CLAUDE.md.
|
| RATE FORMAT (human friendly, converted by the seeder):
|   'rates' => [cycle => [CURRENCY => [intro, renewal]]]
|   Amounts are per "unit" of the group: per MONTH for groups with
|   'per' => 'month', per YEAR for groups with 'per' => 'year'.
|   The DB stores the TOTAL charged for the whole cycle
|   (e.g. triennially INR 69/mo  ->  price = 2484.00).
|   'list' is the per-unit "was" price used for strike-through / savings %.
|
| A currency missing from a plan's rates is auto-converted from the default
| currency using currencies.exchange_rate.
|
*/

/*
| Term pricing for the core lineup (Unlimited, Premium, Cloud, VPS, Business Email): the live monthly rate from
| ambitionhost.in is the 1-month price; 12 months are 20% off and 36 months 35% off. Each term renews at its own
| rate. 'list' (the monthly rate) is shown struck through on longer terms; the savings badge is derived from it.
*/
$termDiscounts = ['monthly' => 0, 'annually' => 20, 'triennially' => 35];

$terms = function (float $monthly) use ($termDiscounts): array {
    $rates = [];
    foreach ($termDiscounts as $cycle => $off) {
        $rate = round($monthly * (100 - $off) / 100, 2);
        $rates[$cycle] = ['INR' => [$rate, $rate]];
    }

    return $rates;
};

/* KVM tiers: [slug, vCPU, RAM GB, NVMe GB, transfer TB, monthly INR, featured]. Specs are numeric so /hosting/vps can filter. */
$vps = function (array $tiers, bool $managed = false) use ($terms): array {
    return array_map(fn (array $t) => [
        'slug' => $t[0],
        'name' => ($managed ? 'Managed ' : 'KVM ')."{$t[1]} vCPU · {$t[2]} GB",
        'featured' => $t[6],
        'tagline' => $managed
            ? 'We set up, secure, update and monitor it for you.'
            : 'Full root access on KVM, ready in minutes.',
        'specs' => ['cpu' => "{$t[1]} vCPU", 'ram' => "{$t[2]} GB", 'storage' => "{$t[3]} GB NVMe", 'bandwidth' => "{$t[4]} TB", 'ip' => '1 IPv4'],
        'features' => $managed
            ? ['cPanel or DirectAdmin', 'LiteSpeed web server', 'Server team support', 'Complete setup and migration']
            : ['Full root access', 'KVM virtualisation', 'Choice of Linux OS', 'IPv6 included'],
        'resources' => array_filter([
            'cpu' => "{$t[1]} vCPU",
            'ram' => "{$t[2]} GB RAM",
            'storage' => "{$t[3]} GB NVMe SSD",
            'network' => "1 Gbps port, {$t[4]} TB transfer",
            'ipv6' => '/64 IPv6 block',
            'virt' => $managed ? null : 'KVM, full root',
            'management' => $managed ? 'Fully managed by our server team' : null,
            'ddos' => 'Always-on mitigation',
        ]),
        'list' => ['INR' => $t[5]],
        'rates' => $terms($t[5]),
    ], $tiers);
};

return [

    'term_discounts' => $termDiscounts,

    'default_currency' => env('AMBITION_DEFAULT_CURRENCY', 'INR'),

    // Cookie that persists the visitor's choice (left unencrypted so JS can write it).
    'currency_cookie' => 'ah_currency',

    // First-visit default currency from the visitor's country (App\Services\Geo\CountryResolver), mapped through
    // billing.currency_by_country (IN -> INR, everywhere else -> USD). The switcher always overrides it.
    'geo' => [
        'headers' => ['CF-IPCountry', 'CloudFront-Viewer-Country', 'X-AppEngine-Country', 'Fastly-Client-Country', 'X-Country-Code'],
        'lookup_url' => env('GEOIP_LOOKUP_URL'),   // optional, e.g. https://ipapi.co/{ip}/country/ (plain text or JSON)
    ],

    // Seconds the compiled catalogue is cached. Model saves flush it automatically.
    'cache_ttl' => 3600,

    'currencies' => [
        'INR' => [
            'name' => 'Indian Rupee',
            'symbol' => '₹',
            'locale' => 'en_IN',
            'decimals' => 0,
            'exchange_rate' => 1,          // base currency
            'is_default' => true,
            'tax_label' => '+18% GST',
            'sort_order' => 1,
        ],
        'USD' => [
            'name' => 'US Dollar',
            'symbol' => '$',
            'locale' => 'en_US',
            'decimals' => 2,
            'exchange_rate' => 0.0118,     // 1 INR = 0.0118 USD (only used for auto-conversion)
            'is_default' => false,
            'tax_label' => null,
            'sort_order' => 2,
        ],
    ],

    /*
    | Product groups.
    |   route        named route of the group's public page (PricingService::groupUrl())
    |   anchor       optional #fragment when several groups share one page (cloud lives on /hosting/vps)
    |   legacy_path  old URL, 301-redirected to the new page
    */
    'groups' => [
        'unlimited' => ['name' => 'Unlimited Hosting', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'hosting.unlimited', 'legacy_path' => '/unlimited-hosting'],
        'shared' => ['name' => 'Premium Hosting', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'hosting.shared', 'legacy_path' => '/shared-hosting'],
        'wordpress' => ['name' => 'WordPress Hosting', 'per' => 'month', 'default_cycle' => 'triennially', 'route' => 'hosting.wordpress', 'legacy_path' => '/wordpress-hosting'],
        'cloud' => ['name' => 'Cloud Hosting', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'hosting.cloud', 'legacy_path' => '/cloud-hosting'],
        'vps' => ['name' => 'Unmanaged KVM VPS', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'hosting.vps', 'anchor' => 'plans', 'legacy_path' => '/vps-hosting'],
        'vps-managed' => ['name' => 'Fully Managed VPS', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'hosting.vps', 'anchor' => 'managed', 'legacy_path' => '/managed-vps'],
        'ai' => ['name' => 'AI Hosting', 'per' => 'month', 'default_cycle' => 'annually', 'route' => 'hosting.ai'],
        'reseller' => ['name' => 'WHM Reseller Hosting', 'per' => 'month', 'default_cycle' => 'annually', 'route' => 'hosting.reseller', 'legacy_path' => '/reseller-hosting'],
        'email' => ['name' => 'Business Email', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'email', 'legacy_path' => '/business-email'],
        'ssl' => ['name' => 'SSL Certificates', 'per' => 'year', 'default_cycle' => 'annually', 'route' => 'ssl', 'legacy_path' => '/ssl-certificates'],
    ],

    'plans' => [

        // Live: https://www.ambitionhost.in/unlimited-shared-hosting.php (monthly rates). Free domain on yearly Apex only.
        'unlimited' => [
            [
                'slug' => 'unlimited-seed', 'name' => 'Seed', 'featured' => false,
                'tagline' => 'One small site online for the lowest price.',
                'specs' => ['websites' => '1', 'storage' => '1 GB SSD', 'bandwidth' => 'Unlimited', 'subdomains' => '—'],
                'features' => ['Free SSL', 'Control panel', 'Unlimited bandwidth'],
                'list' => ['INR' => 29], 'rates' => $terms(29),
            ],
            [
                'slug' => 'unlimited-grow', 'name' => 'Grow', 'featured' => false,
                'tagline' => 'One website with room to grow.',
                'specs' => ['websites' => '1', 'storage' => 'Unlimited SSD', 'bandwidth' => 'Unlimited', 'subdomains' => '5'],
                'features' => ['Free SSL', 'Control panel', 'Unlimited SSD storage'],
                'list' => ['INR' => 44], 'rates' => $terms(44),
            ],
            [
                'slug' => 'unlimited-connect', 'name' => 'Connect', 'featured' => true,
                'tagline' => 'Five websites for a small business or freelancer.',
                'specs' => ['websites' => '5', 'storage' => 'Unlimited SSD', 'bandwidth' => 'Unlimited', 'subdomains' => 'Unlimited'],
                'features' => ['Free SSL', 'Control panel', 'Unlimited subdomains'],
                'list' => ['INR' => 75], 'rates' => $terms(75),
            ],
            [
                'slug' => 'unlimited-apex', 'name' => 'Apex', 'featured' => false,
                'tagline' => 'Unlimited websites, plus a free .com on yearly plans.',
                'specs' => ['websites' => 'Unlimited', 'storage' => 'Unlimited SSD', 'bandwidth' => 'Unlimited', 'subdomains' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .com domain on yearly plans', 'Control panel', 'Unlimited websites'],
                'free_domain' => '.com',
                'list' => ['INR' => 175], 'rates' => $terms(175),
            ],
        ],

        // Live: https://www.ambitionhost.in/shared-hosting.php ("Premium Hosting", monthly rates). Free domain on yearly plans.
        'shared' => [
            [
                'slug' => 'shared-starter', 'name' => 'Starter', 'featured' => false,
                'tagline' => 'One website on NVMe, with everything it needs to go live.',
                'specs' => ['websites' => '1', 'storage' => '10 GB NVMe', 'bandwidth' => 'Unlimited', 'subdomains' => '5', 'email' => '1 account'],
                'features' => ['Free SSL', 'LiteSpeed web server', 'CloudLinux isolation', 'Imunify360 security'],
                'resources' => ['ram' => '1 GB', 'storage' => '10 GB NVMe SSD', 'security' => 'Imunify360'],
                'list' => ['INR' => 59], 'rates' => $terms(59),
            ],
            [
                'slug' => 'shared-basic', 'name' => 'Basic', 'featured' => false,
                'tagline' => 'Three websites with unlimited email accounts.',
                'specs' => ['websites' => '3', 'storage' => '25 GB NVMe', 'bandwidth' => 'Unlimited', 'subdomains' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'LiteSpeed web server', 'CloudLinux isolation', 'Imunify360 security'],
                'resources' => ['ram' => '2 GB', 'storage' => '25 GB NVMe SSD', 'security' => 'Imunify360'],
                'list' => ['INR' => 149], 'rates' => $terms(149),
            ],
            [
                'slug' => 'shared-plus', 'name' => 'Plus', 'featured' => true,
                'tagline' => 'Ten websites and a free .in domain on yearly plans.',
                'specs' => ['websites' => '10', 'storage' => '35 GB NVMe', 'bandwidth' => 'Unlimited', 'subdomains' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .in domain on yearly plans', 'LiteSpeed web server', 'CloudLinux isolation', 'Imunify360 security'],
                'resources' => ['ram' => '2 GB', 'storage' => '35 GB NVMe SSD', 'security' => 'Imunify360'],
                'free_domain' => '.in',
                'list' => ['INR' => 199], 'rates' => $terms(199),
            ],
            [
                'slug' => 'shared-pro', 'name' => 'Pro', 'featured' => false,
                'tagline' => 'Twenty-five websites and a free .com domain on yearly plans.',
                'specs' => ['websites' => '25', 'storage' => '50 GB NVMe', 'bandwidth' => 'Unlimited', 'subdomains' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .com domain on yearly plans', 'LiteSpeed web server', 'CloudLinux isolation', 'Imunify360 security'],
                'resources' => ['ram' => '2 GB', 'storage' => '50 GB NVMe SSD', 'security' => 'Imunify360'],
                'free_domain' => '.com',
                'list' => ['INR' => 269], 'rates' => $terms(269),
            ],
        ],

        'wordpress' => [
            [
                'slug' => 'wp-starter', 'name' => 'WP Starter', 'featured' => false,
                'tagline' => 'A fast, managed home for one WordPress site.',
                'specs' => ['websites' => '1', 'storage' => '30 GB NVMe', 'visits' => '~25,000 / mo', 'staging' => 'Yes', 'backups' => 'Daily'],
                'features' => ['Managed WordPress updates', 'LSCache + QUIC.cloud CDN', 'Free SSL', 'Malware scan & cleanup', 'Staging site'],
                'resources' => ['cpu' => '1 core', 'ram' => '1.5 GB DDR5', 'storage' => '30 GB NVMe Gen4', 'io' => '50 MB/s', 'iops' => '1,024', 'ep' => '20', 'nproc' => '60', 'php_workers' => '10', 'inodes' => '300,000', 'php' => '7.4 to 8.3', 'backups' => 'JetBackup daily, 7 restore points', 'security' => 'Imunify360 + plugin vulnerability alerts'],
                'list' => ['INR' => 349, 'USD' => 6.99],
                'rates' => [
                    'monthly' => ['INR' => [179, 279], 'USD' => [3.49, 5.49]],
                    'annually' => ['INR' => [119, 229], 'USD' => [2.49, 4.49]],
                    'triennially' => ['INR' => [89, 179], 'USD' => [1.79, 3.49]],
                ],
            ],
            [
                'slug' => 'wp-business', 'name' => 'WP Business', 'featured' => true,
                'tagline' => 'WooCommerce-ready with object caching.',
                'specs' => ['websites' => '10', 'storage' => '100 GB NVMe', 'visits' => '~100,000 / mo', 'staging' => 'Yes', 'backups' => 'Daily'],
                'features' => ['Everything in WP Starter', 'Redis object cache', 'WooCommerce optimised', 'Free .in domain for 1 year', 'Priority support'],
                'resources' => ['cpu' => '2 cores', 'ram' => '3 GB DDR5', 'storage' => '100 GB NVMe Gen4', 'io' => '150 MB/s', 'iops' => '3,072', 'ep' => '40', 'nproc' => '120', 'php_workers' => '24', 'inodes' => '800,000', 'php' => '7.4 to 8.3', 'backups' => 'JetBackup daily, 14 restore points', 'security' => 'Imunify360 + plugin vulnerability alerts'],
                'free_domain' => '.in',
                'list' => ['INR' => 549, 'USD' => 10.99],
                'rates' => [
                    'monthly' => ['INR' => [299, 429], 'USD' => [5.99, 8.49]],
                    'annually' => ['INR' => [199, 349], 'USD' => [3.99, 6.99]],
                    'triennially' => ['INR' => [149, 299], 'USD' => [2.99, 5.99]],
                ],
            ],
            [
                'slug' => 'wp-pro', 'name' => 'WP Pro', 'featured' => false,
                'tagline' => 'Dedicated resources for high-traffic WordPress.',
                'specs' => ['websites' => '50', 'storage' => '200 GB NVMe', 'visits' => '~400,000 / mo', 'staging' => 'Yes', 'backups' => 'Daily + on-demand'],
                'features' => ['Everything in WP Business', '4 CPU cores, 6 GB DDR5 RAM', 'Dedicated IP', 'White-label client reports'],
                'resources' => ['cpu' => '4 cores', 'ram' => '6 GB DDR5', 'storage' => '200 GB NVMe Gen4', 'io' => '250 MB/s', 'iops' => '6,144', 'ep' => '80', 'nproc' => '200', 'php_workers' => '48', 'inodes' => '1,500,000', 'php' => '7.4 to 8.3', 'backups' => 'JetBackup daily + on demand, 30 restore points', 'security' => 'Imunify360 + Proactive Defense'],
                'free_domain' => '.in',
                'list' => ['INR' => 899, 'USD' => 17.99],
                'rates' => [
                    'monthly' => ['INR' => [499, 699], 'USD' => [9.99, 13.99]],
                    'annually' => ['INR' => [349, 549], 'USD' => [6.99, 10.99]],
                    'triennially' => ['INR' => [249, 449], 'USD' => [4.99, 8.99]],
                ],
            ],
        ],

        // Live: https://www.ambitionhost.in/cloud-hosting.php (monthly rates, "renews at the same price").
        'cloud' => [
            [
                'slug' => 'cloud-power', 'name' => 'Power', 'featured' => false,
                'tagline' => 'One busy website on cloud resources, with a free .in domain.',
                'specs' => ['websites' => '1', 'storage' => '30 GB NVMe', 'ram' => '4 GB', 'bandwidth' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .in domain on yearly plans', 'Unlimited subdomains', 'Unlimited email accounts'],
                'resources' => ['ram' => '4 GB', 'storage' => '30 GB NVMe SSD'],
                'free_domain' => '.in',
                'list' => ['INR' => 249], 'rates' => $terms(249),
            ],
            [
                'slug' => 'cloud-advanced', 'name' => 'Advanced', 'featured' => true,
                'tagline' => 'Two websites and a free .com domain.',
                'specs' => ['websites' => '2', 'storage' => '40 GB NVMe', 'ram' => '4 GB', 'bandwidth' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .com domain on yearly plans', 'Unlimited subdomains', 'Unlimited email accounts'],
                'resources' => ['ram' => '4 GB', 'storage' => '40 GB NVMe SSD'],
                'free_domain' => '.com',
                'list' => ['INR' => 299], 'rates' => $terms(299),
            ],
            [
                'slug' => 'cloud-ultra', 'name' => 'Ultra', 'featured' => false,
                'tagline' => 'Fifty websites for agencies and growing portfolios.',
                'specs' => ['websites' => '50', 'storage' => '50 GB NVMe', 'ram' => '4 GB', 'bandwidth' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .com domain on yearly plans', 'Unlimited subdomains', 'Unlimited email accounts'],
                'resources' => ['ram' => '4 GB', 'storage' => '50 GB NVMe SSD'],
                'free_domain' => '.com',
                'list' => ['INR' => 375], 'rates' => $terms(375),
            ],
        ],

        // Self-managed KVM VPS, 1 vCPU / 2 GB up to 32 vCPU / 128 GB. The live site starts at ₹428/mo
        // (https://www.ambitionhost.in/vps-hosting.php); the larger tiers are placeholders until the owner confirms them.
        'vps' => $vps([
            // slug, vCPU, RAM GB, NVMe GB, transfer TB, monthly INR, featured
            ['vps-1', 1, 2, 40, 2, 428, false],
            ['vps-2', 2, 4, 80, 3, 749, true],
            ['vps-3', 2, 8, 120, 4, 1099, false],
            ['vps-4', 4, 8, 160, 5, 1399, false],
            ['vps-5', 4, 16, 240, 6, 2099, false],
            ['vps-6', 8, 16, 320, 8, 2799, false],
            ['vps-7', 8, 32, 480, 10, 4199, false],
            ['vps-8', 12, 48, 640, 12, 5999, false],
            ['vps-9', 16, 64, 800, 15, 7999, false],
            ['vps-10', 24, 96, 1200, 20, 11999, false],
            ['vps-11', 32, 128, 1600, 25, 15999, false],
        ]),

        // Fully managed VPS = the same KVM server + the live "Basic Managed" service (₹1,500/mo on
        // https://www.ambitionhost.in/fully-managed-vps.php: control panel, LiteSpeed, server team, complete setup).
        'vps-managed' => $vps([
            ['managed-2', 2, 4, 80, 3, 749 + 1500, false],
            ['managed-4', 4, 8, 160, 5, 1399 + 1500, true],
            ['managed-4x', 4, 16, 240, 6, 2099 + 1500, false],
            ['managed-8', 8, 32, 480, 10, 4199 + 1500, false],
            ['managed-16', 16, 64, 800, 15, 7999 + 1500, false],
            ['managed-32', 32, 128, 1600, 25, 15999 + 1500, false],
        ], managed: true),

        'ai' => [
            [
                'slug' => 'ai-starter', 'name' => 'AI Starter', 'featured' => false,
                'tagline' => 'Run small open models and your first AI agents privately.',
                'specs' => ['cpu' => '4 vCPU', 'ram' => '16 GB', 'storage' => '200 GB NVMe', 'models' => 'Up to ~8B (4-bit, CPU)', 'ip' => '1 IPv4'],
                'features' => ['Ollama + Open WebUI preinstalled', 'n8n for agent workflows', 'Full root access', 'Data stays in India', 'Weekly snapshots'],
                'resources' => ['cpu' => '4 vCPU (AMD EPYC)', 'ram' => '16 GB DDR5 ECC', 'storage' => '200 GB NVMe Gen4', 'inference' => 'CPU (llama.cpp / Ollama)', 'network' => '1 Gbps port', 'virt' => 'KVM, full root', 'backups' => 'Weekly snapshots'],
                'list' => ['INR' => 2499, 'USD' => 49.99],
                'rates' => [
                    'monthly' => ['INR' => [1499, 1799], 'USD' => [29.99, 35.99]],
                    'annually' => ['INR' => [1199, 1599], 'USD' => [23.99, 31.99]],
                ],
            ],
            [
                'slug' => 'ai-builder', 'name' => 'AI Builder', 'featured' => true,
                'tagline' => 'RAG apps, chatbots and automations for a whole team.',
                'specs' => ['cpu' => '8 vCPU', 'ram' => '32 GB', 'storage' => '400 GB NVMe', 'models' => 'Up to ~14B (4-bit, CPU)', 'ip' => '1 IPv4'],
                'features' => ['Everything in AI Starter', 'Qdrant vector database', 'Flowise visual agent builder', 'Daily snapshots', 'Priority support'],
                'resources' => ['cpu' => '8 vCPU (AMD EPYC)', 'ram' => '32 GB DDR5 ECC', 'storage' => '400 GB NVMe Gen4', 'inference' => 'CPU (llama.cpp / Ollama)', 'network' => '1 Gbps port', 'virt' => 'KVM, full root', 'backups' => 'Daily snapshots'],
                'list' => ['INR' => 4499, 'USD' => 89.99],
                'rates' => [
                    'monthly' => ['INR' => [2799, 3299], 'USD' => [55.99, 65.99]],
                    'annually' => ['INR' => [2299, 2999], 'USD' => [45.99, 59.99]],
                ],
            ],
            [
                'slug' => 'ai-scale', 'name' => 'AI Scale', 'featured' => false,
                'tagline' => 'Several models side by side, served over your own API.',
                'specs' => ['cpu' => '16 vCPU', 'ram' => '64 GB', 'storage' => '800 GB NVMe', 'models' => 'Up to ~32B (4-bit, CPU)', 'ip' => '2 IPv4'],
                'features' => ['Everything in AI Builder', 'OpenAI-compatible API endpoint', 'Private networking', 'Daily snapshots', 'Onboarding call with an engineer'],
                'resources' => ['cpu' => '16 vCPU (AMD EPYC)', 'ram' => '64 GB DDR5 ECC', 'storage' => '800 GB NVMe Gen4', 'inference' => 'CPU (llama.cpp / Ollama)', 'network' => '1 Gbps port, private network', 'virt' => 'KVM, full root', 'backups' => 'Daily snapshots'],
                'list' => ['INR' => 8999, 'USD' => 179.99],
                'rates' => [
                    'monthly' => ['INR' => [5499, 6299], 'USD' => [109.99, 125.99]],
                    'annually' => ['INR' => [4499, 5799], 'USD' => [89.99, 115.99]],
                ],
            ],
        ],

        'reseller' => [
            [
                'slug' => 'reseller-starter', 'name' => 'Reseller 25', 'featured' => false,
                'tagline' => 'Start your own hosting brand with 25 cPanel accounts.',
                'specs' => ['accounts' => '25 cPanel', 'storage' => '100 GB NVMe', 'bandwidth' => 'Unmetered', 'whm' => 'Yes'],
                'features' => ['White-label nameservers', 'WHM access', 'Free SSL on every account', 'Imunify360'],
                'resources' => ['cpu' => '1 core per account', 'ram' => '1 GB DDR5 per account', 'storage' => '100 GB NVMe Gen4 (shared pool)', 'io' => '50 MB/s per account', 'ep' => '20 per account', 'inodes' => '250,000 per account', 'php' => '7.4 to 8.3', 'backups' => 'JetBackup weekly, 4 restore points', 'security' => 'Imunify360 on every account'],
                'list' => ['INR' => 1499, 'USD' => 29.99],
                'rates' => [
                    'monthly' => ['INR' => [999, 1299], 'USD' => [19.99, 25.99]],
                    'annually' => ['INR' => [799, 1099], 'USD' => [15.99, 21.99]],
                ],
            ],
            [
                'slug' => 'reseller-pro', 'name' => 'Reseller 50', 'featured' => true,
                'tagline' => 'Room for a growing client list.',
                'specs' => ['accounts' => '50 cPanel', 'storage' => '200 GB NVMe', 'bandwidth' => 'Unmetered', 'whm' => 'Yes'],
                'features' => ['Everything in Reseller 25', 'Daily backups', 'Priority support'],
                'resources' => ['cpu' => '1.5 cores per account', 'ram' => '1.5 GB DDR5 per account', 'storage' => '200 GB NVMe Gen4 (shared pool)', 'io' => '75 MB/s per account', 'ep' => '30 per account', 'inodes' => '400,000 per account', 'php' => '7.4 to 8.3', 'backups' => 'JetBackup daily, 14 restore points', 'security' => 'Imunify360 on every account'],
                'list' => ['INR' => 2499, 'USD' => 49.99],
                'rates' => [
                    'monthly' => ['INR' => [1699, 2199], 'USD' => [33.99, 43.99]],
                    'annually' => ['INR' => [1399, 1899], 'USD' => [27.99, 37.99]],
                ],
            ],
            [
                'slug' => 'reseller-agency', 'name' => 'Reseller 100', 'featured' => false,
                'tagline' => 'Agency scale with dedicated IP.',
                'specs' => ['accounts' => '100 cPanel', 'storage' => '400 GB NVMe', 'bandwidth' => 'Unmetered', 'whm' => 'Yes'],
                'features' => ['Everything in Reseller 50', 'Dedicated IP', 'Account manager'],
                'resources' => ['cpu' => '2 cores per account', 'ram' => '2 GB DDR5 per account', 'storage' => '400 GB NVMe Gen4 (shared pool)', 'io' => '100 MB/s per account', 'ep' => '40 per account', 'inodes' => '600,000 per account', 'php' => '7.4 to 8.3', 'backups' => 'JetBackup daily, 30 restore points', 'security' => 'Imunify360 on every account'],
                'list' => ['INR' => 3999, 'USD' => 79.99],
                'rates' => [
                    'monthly' => ['INR' => [2799, 3499], 'USD' => [55.99, 69.99]],
                    'annually' => ['INR' => [2299, 2999], 'USD' => [45.99, 59.99]],
                ],
            ],
        ],

        // Live: https://www.ambitionhost.in/business-email.php (monthly rates per mailbox).
        'email' => [
            [
                'slug' => 'email-starter', 'name' => 'Starter', 'featured' => false,
                'tagline' => 'A professional mailbox on your own domain.',
                'specs' => ['storage' => '5 GB / mailbox', 'sending' => '50 / hour, 300 / day', 'webmail' => 'Yes'],
                'features' => ['1 alias', '1 external forwarder', 'Spam & virus filtering', 'IMAP / POP / SMTP'],
                'list' => ['INR' => 99], 'rates' => $terms(99),
            ],
            [
                'slug' => 'email-professional', 'name' => 'Professional', 'featured' => true,
                'tagline' => 'More space and aliases for a growing team.',
                'specs' => ['storage' => '10 GB / mailbox', 'sending' => '200 / hour, 500 / day', 'webmail' => 'Yes'],
                'features' => ['10 aliases', '3 external forwarders', 'Spam & virus filtering', 'IMAP / POP / SMTP'],
                'list' => ['INR' => 199], 'rates' => $terms(199),
            ],
            [
                'slug' => 'email-enterprise', 'name' => 'Enterprise', 'featured' => false,
                'tagline' => 'Large mailboxes and higher sending limits.',
                'specs' => ['storage' => '50 GB / mailbox', 'sending' => '300 / hour, 1,000 / day', 'webmail' => 'Yes'],
                'features' => ['Spam & virus filtering', 'IMAP / POP / SMTP', 'Mobile & desktop sync'],
                'list' => ['INR' => 299], 'rates' => $terms(299),
            ],
        ],

        'ssl' => [
            [
                'slug' => 'ssl-dv', 'name' => 'Domain Validated SSL', 'featured' => false,
                'tagline' => 'Padlock and HTTPS for one domain, issued in minutes.',
                'specs' => ['validation' => 'Domain', 'domains' => '1 (+www)', 'warranty' => '$10,000'],
                'features' => ['Issued in minutes', 'Site seal', '256-bit encryption'],
                'list' => ['INR' => 1499, 'USD' => 24.99],
                'rates' => ['annually' => ['INR' => [699, 999], 'USD' => [9.99, 14.99]]],
            ],
            [
                'slug' => 'ssl-wildcard', 'name' => 'Wildcard SSL', 'featured' => true,
                'tagline' => 'Every subdomain of one domain, one certificate.',
                'specs' => ['validation' => 'Domain', 'domains' => 'Unlimited subdomains', 'warranty' => '$10,000'],
                'features' => ['Covers *.yourdomain.com', 'Site seal', '256-bit encryption'],
                'list' => ['INR' => 9999, 'USD' => 149.00],
                'rates' => ['annually' => ['INR' => [5999, 7499], 'USD' => [79.99, 99.99]]],
            ],
            [
                'slug' => 'ssl-ov', 'name' => 'Organisation Validated SSL', 'featured' => false,
                'tagline' => 'Shows your verified company name in the certificate.',
                'specs' => ['validation' => 'Organisation', 'domains' => '1 (+www)', 'warranty' => '$250,000'],
                'features' => ['Business identity verified', 'Site seal', '256-bit encryption'],
                'list' => ['INR' => 6999, 'USD' => 99.00],
                'rates' => ['annually' => ['INR' => [3999, 4999], 'USD' => [54.99, 69.99]]],
            ],
            [
                'slug' => 'ssl-ev', 'name' => 'Extended Validation SSL', 'featured' => false,
                'tagline' => 'Highest assurance for banks, fintech and e-commerce.',
                'specs' => ['validation' => 'Extended', 'domains' => '1 (+www)', 'warranty' => '$1,750,000'],
                'features' => ['Strictest identity checks', 'Site seal', '256-bit encryption'],
                'list' => ['INR' => 14999, 'USD' => 199.00],
                'rates' => ['annually' => ['INR' => [8999, 10999], 'USD' => [119.99, 149.99]]],
            ],
        ],
    ],

    /*
    | Domain TLDs, prices per YEAR: [register, renew, transfer]
    */
    'tlds' => [
        // INR register / renew / transfer as listed on https://www.ambitionhost.in/pricings.php (2026-12-06).
        // No USD row: USD is converted from INR with currencies.exchange_rate until set in /admin/pricing.
        'com' => ['category' => 'popular', 'featured' => true, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [749, 1199, 1099]]],
        'in' => ['category' => 'india', 'featured' => true, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [675, 699, 679]]],
        'co.in' => ['category' => 'india', 'featured' => true, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [599, 649, 649]]],
        'net' => ['category' => 'popular', 'featured' => true, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [825, 1199, 1299]]],
        'org' => ['category' => 'popular', 'featured' => true, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [799, 1349, 1199]]],
        'online' => ['category' => 'new', 'featured' => true, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [299, 2399, 2399]]],
        'store' => ['category' => 'new', 'featured' => true, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [299, 3999, 3999]]],
        'ai' => ['category' => 'tech', 'featured' => true, 'promo' => false, 'min_years' => 2, 'prices' => ['INR' => [7999, 7999, 7999]]],
        'net.in' => ['category' => 'india', 'featured' => false, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [599, 699, 699]]],
        'us' => ['category' => 'popular', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [499, 899, 749]]],
        'co' => ['category' => 'popular', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [399, 3299, 3299]]],
        'co.uk' => ['category' => 'popular', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [629, 1799, 1799]]],
        'me' => ['category' => 'popular', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [699, 1699, 1699]]],
        'info' => ['category' => 'popular', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [399, 1699, 1399]]],
        'biz' => ['category' => 'popular', 'featured' => false, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [599, 1099, 1099]]],
        'pro' => ['category' => 'popular', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [329, 2199, 2199]]],
        'io' => ['category' => 'tech', 'featured' => false, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [3299, 4199, 4199]]],
        'tech' => ['category' => 'tech', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [399, 4999, 4999]]],
        'page' => ['category' => 'tech', 'featured' => false, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [799, 999, 999]]],
        'science' => ['category' => 'tech', 'featured' => false, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [899, 999, 999]]],
        'academy' => ['category' => 'tech', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [1099, 3800, 3500]]],
        'xyz' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [299, 1399, 1399]]],
        'shop' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [149, 3999, 3999]]],
        'site' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [199, 2499, 2499]]],
        'live' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [299, 2899, 2499]]],
        'top' => ['category' => 'new', 'featured' => false, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [299, 551, 551]]],
        'club' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [499, 1699, 1699]]],
        'blog' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [499, 1999, 1999]]],
        'space' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [159, 1099, 1099]]],
        'website' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [249, 1425, 1425]]],
        'life' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [249, 1699, 1699]]],
        'buzz' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [199, 2499, 2499]]],
        'fun' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [149, 2999, 1799]]],
        'click' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [149, 1299, 899]]],
        'cfd' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [149, 1539, 999]]],
        'pw' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [299, 1499, 1199]]],
        'tax' => ['category' => 'new', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [849, 5599, 5599]]],
        // Not on the live price list: kept from the earlier seed, confirm or remove in /admin/pricing.
        'org.in' => ['category' => 'india', 'featured' => false, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [349, 649, 649], 'USD' => [4.49, 7.99, 7.99]]],
        'firm.in' => ['category' => 'india', 'featured' => false, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [349, 649, 649], 'USD' => [4.49, 7.99, 7.99]]],
        'dev' => ['category' => 'tech', 'featured' => false, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [1199, 1499, 1499], 'USD' => [14.49, 17.99, 17.99]]],
        'app' => ['category' => 'tech', 'featured' => false, 'promo' => false, 'min_years' => 1, 'prices' => ['INR' => [1299, 1599, 1599], 'USD' => [15.99, 19.49, 19.49]]],
        'cloud' => ['category' => 'tech', 'featured' => false, 'promo' => true, 'min_years' => 1, 'prices' => ['INR' => [299, 2199, 2199], 'USD' => [3.99, 26.99, 26.99]]],
    ],
];
