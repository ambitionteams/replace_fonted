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

return [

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
        'shared' => ['name' => 'Shared Linux Hosting', 'per' => 'month', 'default_cycle' => 'triennially', 'route' => 'hosting.shared', 'legacy_path' => '/shared-hosting'],
        'wordpress' => ['name' => 'WordPress Hosting', 'per' => 'month', 'default_cycle' => 'triennially', 'route' => 'hosting.wordpress', 'legacy_path' => '/wordpress-hosting'],
        'cloud' => ['name' => 'Cloud Hosting', 'per' => 'month', 'default_cycle' => 'annually', 'route' => 'hosting.vps', 'anchor' => 'cloud', 'legacy_path' => '/cloud-hosting'],
        'vps' => ['name' => 'KVM Cloud VPS', 'per' => 'month', 'default_cycle' => 'annually', 'route' => 'hosting.vps', 'legacy_path' => '/vps-hosting'],
        'ai' => ['name' => 'AI Hosting', 'per' => 'month', 'default_cycle' => 'annually', 'route' => 'hosting.ai'],
        'reseller' => ['name' => 'WHM Reseller Hosting', 'per' => 'month', 'default_cycle' => 'annually', 'route' => 'hosting.reseller', 'legacy_path' => '/reseller-hosting'],
        'email' => ['name' => 'Business Email', 'per' => 'month', 'default_cycle' => 'annually', 'route' => 'email', 'legacy_path' => '/business-email'],
        'ssl' => ['name' => 'SSL Certificates', 'per' => 'year', 'default_cycle' => 'annually', 'route' => 'ssl', 'legacy_path' => '/ssl-certificates'],
    ],

    'plans' => [

        'shared' => [
            [
                'slug' => 'shared-starter', 'name' => 'Starter', 'featured' => false,
                'tagline' => 'One website, everything it needs to go live.',
                'specs' => ['websites' => '1', 'storage' => '20 GB NVMe', 'bandwidth' => 'Unmetered', 'email' => '5 accounts', 'databases' => '2 MySQL', 'backups' => 'Weekly'],
                'features' => ['Free SSL', 'LiteSpeed web server', 'cPanel', '1-click WordPress', 'Imunify360 security'],
                'resources' => ['cpu' => '1 core', 'ram' => '1 GB DDR5', 'storage' => '20 GB NVMe Gen4', 'io' => '50 MB/s', 'iops' => '1,024', 'ep' => '20', 'nproc' => '50', 'php_workers' => '10', 'inodes' => '250,000', 'php' => '7.4 to 8.3', 'backups' => 'JetBackup weekly, 4 restore points', 'security' => 'Imunify360 malware scan + WAF'],
                'list' => ['INR' => 299, 'USD' => 5.99],
                'rates' => [
                    'monthly' => ['INR' => [149, 249], 'USD' => [2.99, 4.99]],
                    'annually' => ['INR' => [99, 199], 'USD' => [1.99, 3.99]],
                    'triennially' => ['INR' => [69, 149], 'USD' => [1.49, 2.99]],
                ],
            ],
            [
                'slug' => 'shared-business', 'name' => 'Business', 'featured' => true,
                'tagline' => 'For growing businesses running several sites.',
                'specs' => ['websites' => '25', 'storage' => '75 GB NVMe', 'bandwidth' => 'Unmetered', 'email' => 'Unlimited', 'databases' => 'Unlimited', 'backups' => 'Daily'],
                'features' => ['Free SSL', 'Free .in domain for 1 year', 'LiteSpeed + LSCache', 'cPanel', 'Imunify360 security', 'Daily backups'],
                'resources' => ['cpu' => '2 cores', 'ram' => '2 GB DDR5', 'storage' => '75 GB NVMe Gen4', 'io' => '100 MB/s', 'iops' => '2,048', 'ep' => '40', 'nproc' => '100', 'php_workers' => '20', 'inodes' => '600,000', 'php' => '7.4 to 8.3', 'backups' => 'JetBackup daily, 14 restore points', 'security' => 'Imunify360 scan, WAF + auto-clean'],
                'free_domain' => '.in',
                'list' => ['INR' => 449, 'USD' => 8.99],
                'rates' => [
                    'monthly' => ['INR' => [249, 349], 'USD' => [4.99, 6.99]],
                    'annually' => ['INR' => [169, 299], 'USD' => [3.49, 5.99]],
                    'triennially' => ['INR' => [129, 249], 'USD' => [2.49, 4.99]],
                ],
            ],
            [
                'slug' => 'shared-pro', 'name' => 'Pro', 'featured' => false,
                'tagline' => 'More CPU and memory for busy stores and agencies.',
                'specs' => ['websites' => '100', 'storage' => '150 GB NVMe', 'bandwidth' => 'Unmetered', 'email' => 'Unlimited', 'databases' => 'Unlimited', 'backups' => 'Daily'],
                'features' => ['Free SSL', 'Free .com domain for 1 year', '3 CPU cores, 4 GB DDR5 RAM', 'Dedicated IP', 'Priority support', 'Daily backups'],
                'resources' => ['cpu' => '3 cores', 'ram' => '4 GB DDR5', 'storage' => '150 GB NVMe Gen4', 'io' => '200 MB/s', 'iops' => '4,096', 'ep' => '60', 'nproc' => '150', 'php_workers' => '40', 'inodes' => '1,000,000', 'php' => '7.4 to 8.3', 'backups' => 'JetBackup daily, 30 restore points', 'security' => 'Imunify360 + Proactive Defense'],
                'free_domain' => '.com',
                'list' => ['INR' => 699, 'USD' => 13.99],
                'rates' => [
                    'monthly' => ['INR' => [399, 549], 'USD' => [7.99, 10.99]],
                    'annually' => ['INR' => [279, 449], 'USD' => [5.49, 8.99]],
                    'triennially' => ['INR' => [199, 399], 'USD' => [3.99, 7.99]],
                ],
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

        'cloud' => [
            [
                'slug' => 'cloud-startup', 'name' => 'Cloud Startup', 'featured' => false,
                'tagline' => 'Isolated cloud resources with a managed control panel.',
                'specs' => ['cpu' => '2 cores', 'ram' => '3 GB', 'storage' => '100 GB NVMe', 'websites' => '100', 'ip' => 'Dedicated IPv4'],
                'features' => ['Guaranteed resources', 'LiteSpeed Enterprise', 'Daily backups', 'Free SSL', 'Free .com domain for 1 year'],
                'resources' => ['cpu' => '2 dedicated cores', 'ram' => '3 GB DDR5 ECC', 'storage' => '100 GB NVMe Gen4', 'php_workers' => '30', 'php' => '7.4 to 8.3', 'network' => '1 Gbps port', 'backups' => 'JetBackup daily, 14 restore points', 'security' => 'Imunify360 + server firewall'],
                'free_domain' => '.com',
                'list' => ['INR' => 1299, 'USD' => 25.99],
                'rates' => [
                    'monthly' => ['INR' => [899, 1099], 'USD' => [17.99, 21.99]],
                    'annually' => ['INR' => [699, 999], 'USD' => [13.99, 19.99]],
                    'triennially' => ['INR' => [549, 899], 'USD' => [10.99, 17.99]],
                ],
            ],
            [
                'slug' => 'cloud-pro', 'name' => 'Cloud Pro', 'featured' => true,
                'tagline' => 'Headroom for traffic spikes and large catalogues.',
                'specs' => ['cpu' => '4 cores', 'ram' => '6 GB', 'storage' => '200 GB NVMe', 'websites' => '300', 'ip' => 'Dedicated IPv4'],
                'features' => ['Everything in Cloud Startup', 'Redis object cache', 'Priority support', 'Staging environments'],
                'resources' => ['cpu' => '4 dedicated cores', 'ram' => '6 GB DDR5 ECC', 'storage' => '200 GB NVMe Gen4', 'php_workers' => '60', 'php' => '7.4 to 8.3', 'network' => '1 Gbps port', 'backups' => 'JetBackup daily, 30 restore points', 'security' => 'Imunify360 + server firewall'],
                'free_domain' => '.com',
                'list' => ['INR' => 2199, 'USD' => 43.99],
                'rates' => [
                    'monthly' => ['INR' => [1599, 1899], 'USD' => [31.99, 37.99]],
                    'annually' => ['INR' => [1299, 1699], 'USD' => [25.99, 33.99]],
                    'triennially' => ['INR' => [999, 1499], 'USD' => [19.99, 29.99]],
                ],
            ],
            [
                'slug' => 'cloud-enterprise', 'name' => 'Cloud Enterprise', 'featured' => false,
                'tagline' => 'Enterprise capacity with a named account manager.',
                'specs' => ['cpu' => '8 cores', 'ram' => '16 GB', 'storage' => '400 GB NVMe', 'websites' => '300', 'ip' => 'Dedicated IPv4'],
                'features' => ['Everything in Cloud Pro', 'Account manager', 'Hourly snapshots', '99.95% uptime SLA'],
                'resources' => ['cpu' => '8 dedicated cores', 'ram' => '16 GB DDR5 ECC', 'storage' => '400 GB NVMe Gen4', 'php_workers' => '120', 'php' => '7.4 to 8.3', 'network' => '1 Gbps port', 'backups' => 'Hourly snapshots + daily JetBackup', 'security' => 'Imunify360 + server firewall'],
                'free_domain' => '.com',
                'list' => ['INR' => 3999, 'USD' => 79.99],
                'rates' => [
                    'monthly' => ['INR' => [2899, 3499], 'USD' => [57.99, 69.99]],
                    'annually' => ['INR' => [2399, 3199], 'USD' => [47.99, 63.99]],
                    'triennially' => ['INR' => [1899, 2799], 'USD' => [37.99, 55.99]],
                ],
            ],
        ],

        'vps' => [
            [
                'slug' => 'vps-1', 'name' => 'VPS 1', 'featured' => false,
                'tagline' => 'Full root access for side projects and bots.',
                'specs' => ['cpu' => '1 vCPU', 'ram' => '2 GB', 'storage' => '40 GB NVMe', 'bandwidth' => '2 TB', 'ip' => '1 IPv4'],
                'features' => ['Full root access', 'KVM virtualisation', 'Choice of Linux OS', 'Weekly snapshots'],
                'resources' => ['cpu' => '1 vCPU (AMD EPYC)', 'ram' => '2 GB DDR5 ECC', 'storage' => '40 GB NVMe Gen4', 'network' => '1 Gbps port, 2 TB transfer', 'ipv6' => '/64 IPv6 block', 'virt' => 'KVM, full root', 'backups' => 'Weekly snapshots', 'ddos' => 'Always-on mitigation'],
                'list' => ['INR' => 699, 'USD' => 13.99],
                'rates' => [
                    'monthly' => ['INR' => [549, 549], 'USD' => [10.99, 10.99]],
                    'annually' => ['INR' => [449, 499], 'USD' => [8.99, 9.99]],
                ],
            ],
            [
                'slug' => 'vps-2', 'name' => 'VPS 2', 'featured' => true,
                'tagline' => 'The sweet spot for apps and small databases.',
                'specs' => ['cpu' => '2 vCPU', 'ram' => '4 GB', 'storage' => '80 GB NVMe', 'bandwidth' => '4 TB', 'ip' => '1 IPv4'],
                'features' => ['Full root access', 'KVM virtualisation', 'Optional cPanel licence', 'Weekly snapshots'],
                'resources' => ['cpu' => '2 vCPU (AMD EPYC)', 'ram' => '4 GB DDR5 ECC', 'storage' => '80 GB NVMe Gen4', 'network' => '1 Gbps port, 4 TB transfer', 'ipv6' => '/64 IPv6 block', 'virt' => 'KVM, full root', 'backups' => 'Weekly snapshots', 'ddos' => 'Always-on mitigation'],
                'list' => ['INR' => 1199, 'USD' => 23.99],
                'rates' => [
                    'monthly' => ['INR' => [899, 899], 'USD' => [17.99, 17.99]],
                    'annually' => ['INR' => [749, 849], 'USD' => [14.99, 16.99]],
                ],
            ],
            [
                'slug' => 'vps-4', 'name' => 'VPS 4', 'featured' => false,
                'tagline' => 'Production workloads with room to grow.',
                'specs' => ['cpu' => '4 vCPU', 'ram' => '8 GB', 'storage' => '160 GB NVMe', 'bandwidth' => '6 TB', 'ip' => '1 IPv4'],
                'features' => ['Full root access', 'KVM virtualisation', 'Optional cPanel licence', 'Daily snapshots'],
                'resources' => ['cpu' => '4 vCPU (AMD EPYC)', 'ram' => '8 GB DDR5 ECC', 'storage' => '160 GB NVMe Gen4', 'network' => '1 Gbps port, 6 TB transfer', 'ipv6' => '/64 IPv6 block', 'virt' => 'KVM, full root', 'backups' => 'Daily snapshots', 'ddos' => 'Always-on mitigation'],
                'list' => ['INR' => 2199, 'USD' => 43.99],
                'rates' => [
                    'monthly' => ['INR' => [1699, 1699], 'USD' => [33.99, 33.99]],
                    'annually' => ['INR' => [1399, 1599], 'USD' => [27.99, 31.99]],
                ],
            ],
            [
                'slug' => 'vps-8', 'name' => 'VPS 8', 'featured' => false,
                'tagline' => 'Heavy databases, CI runners and game servers.',
                'specs' => ['cpu' => '8 vCPU', 'ram' => '16 GB', 'storage' => '320 GB NVMe', 'bandwidth' => '8 TB', 'ip' => '2 IPv4'],
                'features' => ['Full root access', 'KVM virtualisation', 'Optional cPanel licence', 'Daily snapshots'],
                'resources' => ['cpu' => '8 vCPU (AMD EPYC)', 'ram' => '16 GB DDR5 ECC', 'storage' => '320 GB NVMe Gen4', 'network' => '1 Gbps port, 8 TB transfer', 'ipv6' => '/64 IPv6 block', 'virt' => 'KVM, full root', 'backups' => 'Daily snapshots', 'ddos' => 'Always-on mitigation'],
                'list' => ['INR' => 3999, 'USD' => 79.99],
                'rates' => [
                    'monthly' => ['INR' => [3199, 3199], 'USD' => [63.99, 63.99]],
                    'annually' => ['INR' => [2699, 2999], 'USD' => [53.99, 59.99]],
                ],
            ],
        ],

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

        'email' => [
            [
                'slug' => 'email-starter', 'name' => 'Mail Starter', 'featured' => false,
                'tagline' => 'Professional email on your own domain. Priced per mailbox.',
                'specs' => ['storage' => '10 GB / mailbox', 'aliases' => '10', 'webmail' => 'Yes'],
                'features' => ['Spam & virus filtering', 'IMAP / POP / SMTP', 'Mobile & desktop sync'],
                'list' => ['INR' => 79, 'USD' => 1.49],
                'rates' => [
                    'monthly' => ['INR' => [59, 79], 'USD' => [0.99, 1.49]],
                    'annually' => ['INR' => [39, 69], 'USD' => [0.79, 1.29]],
                ],
            ],
            [
                'slug' => 'email-business', 'name' => 'Mail Business', 'featured' => true,
                'tagline' => 'Shared calendars and more space for teams.',
                'specs' => ['storage' => '50 GB / mailbox', 'aliases' => '50', 'webmail' => 'Yes'],
                'features' => ['Everything in Mail Starter', 'Calendar & contacts sync', 'Email archiving'],
                'list' => ['INR' => 149, 'USD' => 2.99],
                'rates' => [
                    'monthly' => ['INR' => [109, 149], 'USD' => [1.99, 2.99]],
                    'annually' => ['INR' => [79, 129], 'USD' => [1.49, 2.49]],
                ],
            ],
            [
                'slug' => 'email-enterprise', 'name' => 'Mail Enterprise', 'featured' => false,
                'tagline' => 'Compliance-grade retention and admin controls.',
                'specs' => ['storage' => '100 GB / mailbox', 'aliases' => 'Unlimited', 'webmail' => 'Yes'],
                'features' => ['Everything in Mail Business', 'Retention policies', 'Priority support'],
                'list' => ['INR' => 299, 'USD' => 5.99],
                'rates' => [
                    'monthly' => ['INR' => [219, 299], 'USD' => [3.99, 5.99]],
                    'annually' => ['INR' => [169, 249], 'USD' => [2.99, 4.99]],
                ],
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
