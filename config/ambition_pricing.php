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
| Live prices (https://www.ambitionhost.in, read 2026-12-06). Every product the live site sells is listed here with its
| live name and its live monthly and yearly price: yearly is 12 x monthly everywhere except Business Email (40% off the
| first year) and the managed VPS plans (their own yearly totals). There is no 3-year term on the live site.
| $live(monthly, yearly total = 12 x monthly, yearly renewal total = yearly total) returns per-month rates for the seeder.
*/
$live = function (float $monthly, ?float $yearly = null, ?float $yearlyRenewal = null): array {
    $yearly ??= $monthly * 12;

    return [
        'monthly' => ['INR' => [$monthly, $monthly]],
        'annually' => ['INR' => [$yearly / 12, ($yearlyRenewal ?? $yearly) / 12]],
    ];
};

/*
| Self-managed VPS: the 39 plans of https://www.ambitionhost.in/vps-hosting.php with their live names, specs and monthly
| INR prices. [vCPU, RAM GB, disk (GB or "1 TB"), disk type, monthly INR, monthly transfer or null, IPv4 count or null]
*/
$vpsSeries = [
    // key => [slug prefix, series name, location, names, plans, extra spec when there is no transfer figure]
    'dev-usa' => ['vps-dev-usa', 'Developer Cloud VPS', 'USA', ['Spark', 'Launch', 'Build', 'Grow', 'Scale'], [
        [1, 2, 40, 'SSD', 428, '4 TB', 1], [2, 3, 60, 'SSD', 642, '6 TB', 2], [2, 4, 80, 'SSD', 856, '8 TB', 2], [3, 5, 100, 'SSD', 1069, '10 TB', 3], [3, 6, 120, 'SSD', 1283, '12 TB', 3],
    ]],
    'dev-in' => ['vps-dev-in', 'Developer Cloud VPS', 'India', ['Spark', 'Launch', 'Build', 'Grow', 'Scale'], [
        [1, 2, 40, 'SSD', 522, '600 GB', 1], [2, 3, 60, 'SSD', 783, '900 GB', 2], [2, 4, 80, 'SSD', 1044, '1,200 GB', 2], [3, 5, 100, 'SSD', 1305, '1,500 GB', 3], [3, 6, 120, 'SSD', 1566, '1,800 GB', 3],
    ]],
    'biz-usa' => ['vps-biz-usa', 'Business NVMe VPS', 'USA', ['Edge', 'Rise', 'Boost', 'Prime', 'Power', 'Ultra', 'Titan'], [
        [4, 8, 100, 'NVMe', 1359], [6, 12, 200, 'NVMe', 2199], [8, 16, 250, 'NVMe', 3125], [10, 24, 300, 'NVMe', 4349], [12, 32, 400, 'NVMe', 5499], [16, 48, 500, 'NVMe', 7349], [20, 64, '1 TB', 'NVMe', 10199],
    ]],
    'biz-in' => ['vps-biz-in', 'Business NVMe VPS', 'India', ['Edge', 'Rise', 'Boost', 'Prime', 'Power', 'Ultra', 'Titan'], [
        [4, 8, 100, 'NVMe', 1249], [6, 12, 200, 'NVMe', 2099], [8, 16, 250, 'NVMe', 2849], [10, 24, 300, 'NVMe', 3849], [12, 32, 400, 'NVMe', 4899], [16, 48, 500, 'NVMe', 6699], [20, 64, '1 TB', 'NVMe', 9199],
    ]],
    'ca' => ['vps-ca', 'Canada Cloud VPS', 'Canada', ['Maple', 'Aurora', 'Summit'], [
        [2, 4, 40, 'SSD', 599], [4, 6, 80, 'SSD', 1049], [4, 8, 120, 'SSD', 1499],
    ]],
    'eu-std' => ['vps-eu-std', 'Europe Cloud VPS, Standard', 'Europe', ['Essential', 'Advance', 'Growth', 'Elevate', 'Pinnacle', 'Zenith'], [
        [4, 8, 100, 'SSD', 841], [6, 12, 100, 'NVMe', 1260], [8, 24, 150, 'NVMe', 2274], [12, 48, 200, 'NVMe', 4050], [16, 64, 250, 'NVMe', 5993], [18, 96, 300, 'NVMe', 7858],
    ]],
    'eu-pro' => ['vps-eu-pro', 'Europe Cloud VPS, Pro', 'Europe', ['Pulse', 'Accelerate', 'Turbo', 'Velocity', 'Apex', 'Infinity'], [
        [4, 8, 150, 'NVMe', 1999], [6, 12, 300, 'NVMe', 2828], [8, 24, 450, 'NVMe', 5008], [12, 48, 600, 'NVMe', 8409], [16, 64, 750, 'NVMe', 11299], [18, 96, 900, 'NVMe', 14139],
    ]],
];
$vpsPlans = [];
foreach ($vpsSeries as $key => [$prefix, $series, $location, $names, $tiers]) {
    foreach ($tiers as $i => $t) {
        [$cpu, $ram, $disk, $type, $price] = $t;
        $transfer = $t[5] ?? null;
        $ips = $t[6] ?? null;
        $storage = is_numeric($disk) ? "{$disk} GB {$type}" : "{$disk} {$type}";
        $name = $names[$i];
        $vpsPlans[] = [
            'slug' => $prefix.'-'.strtolower($name),
            'name' => in_array($location, ['USA', 'India'], true) ? "{$name} ({$location})" : $name,
            'featured' => false,
            'tagline' => "{$series} · {$location}",
            'specs' => array_filter([
                'cpu' => "{$cpu} vCPU", 'ram' => "{$ram} GB", 'storage' => $storage, 'location' => $location,
                'bandwidth' => $transfer ? "{$transfer} / month" : (str_starts_with($key, 'biz') ? '1 Gbps port' : null),
            ]),
            'features' => array_values(array_filter([
                'Full root access', 'Linux OS of your choice', "{$type} storage",
                $ips ? $ips.' IPv4 '.($ips > 1 ? 'addresses' : 'address') : null,
                $key === 'ca' ? 'Bandwidth and extra IPs confirmed with sales before setup' : null,
            ])),
            'resources' => array_filter([
                'cpu' => "{$cpu} vCPU", 'ram' => "{$ram} GB RAM", 'storage' => $storage,
                'network' => $transfer ? "{$transfer} transfer a month" : (str_starts_with($key, 'biz') ? '1 Gbps port' : null),
                'location' => $location, 'virt' => 'Self-managed, full root',
            ]),
            'rates' => $live($price),
        ];
    }
}

/*
| AI Agent VPS: the 10 plans of https://www.ambitionhost.in/agent-hosting (read 2026-12-09), live names, taglines, specs and
| INR prices. The live page does not state the billing period; treated as monthly (confirm with the owner).
| [name, tagline, vCPU, RAM GB, disk (GB or "1 TB"), disk type, monthly INR]
*/
$agentPlans = [];
foreach ([
    ['Maple', 'A compact starting point', 2, 4, 40, 'SSD', 799],
    ['Aurora', 'More room to explore', 4, 6, 80, 'SSD', 1299],
    ['Edge', 'An 8 GB foundation', 4, 8, 100, 'NVMe', 1549],
    ['Rise', 'Space for your next workflow', 6, 12, 200, 'NVMe', 2549],
    ['Boost', 'A step up in resources', 8, 16, 250, 'NVMe', 3449],
    ['Prime', 'Room for a growing stack', 10, 24, 300, 'NVMe', 4599],
    ['Power', 'More memory for your tools', 12, 32, 400, 'NVMe', 5799],
    ['Ultra', 'Expand your possibilities', 16, 48, 500, 'NVMe', 7849],
    ['Titan', 'The largest storage option', 20, 64, '1 TB', 'NVMe', 10999],
    ['Infinity', 'The highest memory option', 18, 96, 900, 'NVMe', 16549],
] as [$name, $tagline, $cpu, $ram, $disk, $type, $price]) {
    $storage = is_numeric($disk) ? "{$disk} GB {$type}" : "{$disk} {$type}";
    $agentPlans[] = [
        'slug' => 'agent-'.strtolower($name),
        'name' => $name,
        'featured' => false,
        'tagline' => $tagline.'.',
        'specs' => ['cpu' => "{$cpu} vCPU", 'ram' => "{$ram} GB", 'storage' => $storage],
        'features' => array_values(array_filter([
            'Full root access', 'Linux OS of your choice', "{$type} storage", 'Runs n8n, Hermes Agent or OpenClaw',
            $name === 'Prime' ? 'AI Bundle ready: Hermes Agent + n8n' : null,
        ])),
        'resources' => ['cpu' => "{$cpu} vCPU", 'ram' => "{$ram} GB RAM", 'storage' => $storage, 'virt' => 'Self-managed, full root'],
        'rates' => $live($price),
    ];
}
return [

    'default_currency' => env('AMBITION_DEFAULT_CURRENCY', 'INR'),

    // Cookie that persists the visitor's choice (left unencrypted so JS can write it).
    'currency_cookie' => 'ah_currency',

    // First-visit default currency from the visitor's country (App\Services\Geo\CountryResolver), mapped through
    // billing.currency_by_country (IN -> INR, everywhere else -> USD). The switcher always overrides it.
    'geo' => [
        'headers' => ['CF-IPCountry', 'CloudFront-Viewer-Country', 'X-AppEngine-Country', 'Fastly-Client-Country', 'X-Country-Code'],
        // HTTP lookup when no CDN header is present (plain cPanel servers). Blank = the free api.country.is; 'off' disables it.
        'lookup_url' => match ($url = trim((string) env('GEOIP_LOOKUP_URL', ''))) {
            '' => 'https://api.country.is/{ip}',
            'off', 'false', 'none' => null,
            default => $url,
        },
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
        'EUR' => [
            'name' => 'Euro',
            'symbol' => '€',
            'locale' => 'en_IE',          // €12.34 (Irish English: symbol first, dot decimals)
            'decimals' => 2,
            'exchange_rate' => 0.0102,     // 1 INR = 0.0102 EUR (only used for auto-conversion; staff can edit it at /admin/pricing)
            'is_default' => false,
            'tax_label' => null,
            'sort_order' => 3,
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
        'vps' => ['name' => 'Self-Managed VPS', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'hosting.vps', 'anchor' => 'plans', 'legacy_path' => '/vps-hosting'],
        'vps-managed' => ['name' => 'Fully Managed VPS', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'hosting.managed-vps', 'legacy_path' => '/managed-vps'],
        'ai' => ['name' => 'AI Hosting', 'per' => 'month', 'default_cycle' => 'annually', 'route' => 'hosting.ai'],
        'agent' => ['name' => 'AI Agent VPS', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'hosting.agent'],
        'agency' => ['name' => 'Agency Hosting', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'hosting.agency', 'legacy_path' => '/agency.php'],
        'email' => ['name' => 'Business Email', 'per' => 'month', 'default_cycle' => 'monthly', 'route' => 'email', 'legacy_path' => '/business-email'],
        'workspace' => ['name' => 'Business Gmail', 'per' => 'year', 'default_cycle' => 'annually', 'route' => 'email.workspace'],
    ],

    'plans' => [

        // Live: https://www.ambitionhost.in/unlimited-shared-hosting.php (monthly / yearly). Free .com on yearly Apex only.
        'unlimited' => [
            [
                'slug' => 'unlimited-seed', 'name' => 'Seed', 'featured' => false,
                'tagline' => 'One small site online for the lowest price.',
                'specs' => ['websites' => '1', 'storage' => '1 GB SSD', 'bandwidth' => 'Unlimited', 'subdomains' => '—'],
                'features' => ['Free SSL', 'Control panel', 'Unlimited bandwidth'],
                'rates' => $live(29),
            ],
            [
                'slug' => 'unlimited-grow', 'name' => 'Grow', 'featured' => false,
                'tagline' => 'One website with room to grow.',
                'specs' => ['websites' => '1', 'storage' => 'Unlimited SSD', 'bandwidth' => 'Unlimited', 'subdomains' => '5'],
                'features' => ['Free SSL', 'Control panel', 'Unlimited SSD storage'],
                'rates' => $live(44),
            ],
            [
                'slug' => 'unlimited-connect', 'name' => 'Connect', 'featured' => true,
                'tagline' => 'Five websites for a small business or freelancer.',
                'specs' => ['websites' => '5', 'storage' => 'Unlimited SSD', 'bandwidth' => 'Unlimited', 'subdomains' => 'Unlimited'],
                'features' => ['Free SSL', 'Control panel', 'Unlimited subdomains'],
                'rates' => $live(75),
            ],
            [
                'slug' => 'unlimited-apex', 'name' => 'Apex', 'featured' => false,
                'tagline' => 'Unlimited websites, plus a free .com on yearly plans.',
                'specs' => ['websites' => 'Unlimited', 'storage' => 'Unlimited SSD', 'bandwidth' => 'Unlimited', 'subdomains' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .com domain on yearly plans', 'Control panel', 'Unlimited websites'],
                'free_domain' => '.com',
                'rates' => $live(175),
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
                'rates' => $live(59),
            ],
            [
                'slug' => 'shared-basic', 'name' => 'Basic', 'featured' => false,
                'tagline' => 'Three websites with unlimited email accounts.',
                'specs' => ['websites' => '3', 'storage' => '25 GB NVMe', 'bandwidth' => 'Unlimited', 'subdomains' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'LiteSpeed web server', 'CloudLinux isolation', 'Imunify360 security'],
                'resources' => ['ram' => '2 GB', 'storage' => '25 GB NVMe SSD', 'security' => 'Imunify360'],
                'rates' => $live(149),
            ],
            [
                'slug' => 'shared-plus', 'name' => 'Plus', 'featured' => true,
                'tagline' => 'Ten websites and a free .in domain on yearly plans.',
                'specs' => ['websites' => '10', 'storage' => '35 GB NVMe', 'bandwidth' => 'Unlimited', 'subdomains' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .in domain on yearly plans', 'LiteSpeed web server', 'CloudLinux isolation', 'Imunify360 security'],
                'resources' => ['ram' => '2 GB', 'storage' => '35 GB NVMe SSD', 'security' => 'Imunify360'],
                'free_domain' => '.in',
                'rates' => $live(199),
            ],
            [
                'slug' => 'shared-pro', 'name' => 'Pro', 'featured' => false,
                'tagline' => 'Twenty-five websites and a free .com domain on yearly plans.',
                'specs' => ['websites' => '25', 'storage' => '50 GB NVMe', 'bandwidth' => 'Unlimited', 'subdomains' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .com domain on yearly plans', 'LiteSpeed web server', 'CloudLinux isolation', 'Imunify360 security'],
                'resources' => ['ram' => '2 GB', 'storage' => '50 GB NVMe SSD', 'security' => 'Imunify360'],
                'free_domain' => '.com',
                'rates' => $live(269),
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
                'rates' => $live(249),
            ],
            [
                'slug' => 'cloud-advanced', 'name' => 'Advanced', 'featured' => true,
                'tagline' => 'Two websites and a free .com domain.',
                'specs' => ['websites' => '2', 'storage' => '40 GB NVMe', 'ram' => '4 GB', 'bandwidth' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .com domain on yearly plans', 'Unlimited subdomains', 'Unlimited email accounts'],
                'resources' => ['ram' => '4 GB', 'storage' => '40 GB NVMe SSD'],
                'free_domain' => '.com',
                'rates' => $live(299),
            ],
            [
                'slug' => 'cloud-ultra', 'name' => 'Ultra', 'featured' => false,
                'tagline' => 'Fifty websites for agencies and growing portfolios.',
                'specs' => ['websites' => '50', 'storage' => '50 GB NVMe', 'ram' => '4 GB', 'bandwidth' => 'Unlimited', 'email' => 'Unlimited'],
                'features' => ['Free SSL', 'Free .com domain on yearly plans', 'Unlimited subdomains', 'Unlimited email accounts'],
                'resources' => ['ram' => '4 GB', 'storage' => '50 GB NVMe SSD'],
                'free_domain' => '.com',
                'rates' => $live(375),
            ],
        ],

        // Live: https://www.ambitionhost.in/vps-hosting.php (39 plans, 4 locations; see $vpsSeries above).
        'vps' => $vpsPlans,

        // Live: https://www.ambitionhost.in/fully-managed-vps.php. A management plan added to any of our VPS plans.
        'vps-managed' => [
            [
                'slug' => 'managed-basic', 'name' => 'Basic Managed', 'featured' => false,
                'tagline' => 'Setup and support by our server team, on any VPS.',
                'specs' => [],
                'features' => ['Control panel (cPanel & WHM)', 'LiteSpeed', 'Server team support', 'Complete setup', 'Valid on all VPS'],
                'rates' => $live(1500, 17988),
            ],
            [
                'slug' => 'managed-standard', 'name' => 'Standard Managed', 'featured' => true,
                'tagline' => 'Adds Imunify360 security and Softaculous installers.',
                'specs' => [],
                'features' => ['Control panel (cPanel & WHM)', 'LiteSpeed', 'Imunify360', 'Softaculous', 'Server team support', 'Complete setup', 'Valid on all VPS'],
                'rates' => $live(2000, 25188),
            ],
            [
                'slug' => 'managed-advanced', 'name' => 'Advanced Managed', 'featured' => false,
                'tagline' => 'CloudLinux, weekly reports and 50 GB of free backup.',
                'specs' => [],
                'features' => ['Control panel (cPanel & WHM)', 'LiteSpeed', 'Imunify360', 'Softaculous', 'CloudLinux OS', 'Weekly report', 'Complete setup', 'Server team support', '50 GB free backup', 'Valid on all VPS'],
                'rates' => $live(3000, 35988),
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

        // Live: https://www.ambitionhost.in/agent-hosting (10 self-managed VPS plans for AI agents; see $agentPlans above).
        'agent' => $agentPlans,

        // Agency plans (owner, 2026-12-10): cPanel accounts included (paid upgrade up to a cap), NVMe pool, per-account CPU / RAM, monthly.
        // Yearly = 12 x monthly, like the AI Agent VPS. USD / EUR follow currencies.exchange_rate until staff set them in /admin/pricing.
        'agency' => array_map(fn ($p) => [
            'slug' => $p[0], 'name' => $p[1], 'featured' => $p[7],
            'tagline' => "{$p[2]} cPanel accounts for your clients, upgradable to {$p[3]}.",
            'specs' => ['accounts' => "{$p[2]} cPanel accounts", 'upgrade' => 'Paid upgrade to '.number_format($p[3]).' total', 'storage' => number_format($p[4]).' GB NVMe', 'cpu' => "{$p[5]} per account", 'bandwidth' => 'Unmetered'],
            'features' => ['Free SSL on every site', 'Daily automated backups', 'Free migration of client sites', '24/7 expert support'],
            'resources' => ['storage' => number_format($p[4]).' GB NVMe', 'cpu' => explode(' / ', $p[5])[0].' per account', 'ram' => explode(' / ', $p[5])[1].' per account', 'backups' => 'Daily automated'],
            'rates' => $live($p[6]),
        ], [
            // slug, name, cPanel accounts included, upgrade cap, NVMe GB, CPU / RAM per account, monthly INR, featured
            ['agency-starter', 'Starter', 20, 250, 250, '2 cores / 4 GB', 2325, false],
            ['agency-growth', 'Growth', 40, 500, 500, '2 cores / 4 GB', 4650, true],
            ['agency-power', 'Power', 80, 1000, 1000, '4 cores / 8 GB', 9300, false],
            ['agency-enterprise', 'Enterprise', 160, 2000, 2000, '4 cores / 8 GB', 18600, false],
        ]),

        // Live: https://www.ambitionhost.in/business-email.php. Per mailbox; yearly is 40% off the first year, then 12 x monthly.
        'email' => [
            [
                'slug' => 'email-starter', 'name' => 'Starter', 'featured' => false,
                'tagline' => 'A professional mailbox on your own domain.',
                'specs' => ['storage' => '5 GB / mailbox', 'sending' => '50 / hour, 300 / day', 'webmail' => 'Webmail + iOS & Android'],
                'features' => ['Calendar & contacts', 'Advanced anti-spam', 'Auto reply & forwarding', 'Email encryption', 'Custom DKIM', 'IMAP / POP3', 'Catch-all account', '1 external forwarder', '1 alias / mailbox', 'Free setup'],
                'list' => ['INR' => 99], 'rates' => $live(99, 713, 1188),
            ],
            [
                'slug' => 'email-professional', 'name' => 'Professional', 'featured' => true,
                'tagline' => 'More space, templates and read receipts for a growing team.',
                'specs' => ['storage' => '10 GB / mailbox', 'sending' => '200 / hour, 500 / day', 'webmail' => 'Webmail + iOS & Android'],
                'features' => ['Everything in Starter', 'Advanced anti-virus & anti-spam', 'Multi-account support', 'Read receipts (up to 10)', 'Templates & contact groups', 'Block sender & allowlist', '3 external forwarders', '10 aliases / mailbox'],
                'list' => ['INR' => 199], 'rates' => $live(199, 1433, 2388),
            ],
            [
                'slug' => 'email-enterprise', 'name' => 'Enterprise', 'featured' => false,
                'tagline' => 'Large mailboxes, send later and two-factor sign-in.',
                'specs' => ['storage' => '50 GB / mailbox', 'sending' => '300 / hour, 1,000 / day', 'webmail' => 'Webmail + iOS & Android'],
                'features' => ['Everything in Professional', 'Unlimited read receipts & templates', 'Send later & priority inbox', 'Grammar & spell check', 'Follow-up reminders', 'Send as alias & undo send', 'Two-factor authentication'],
                'list' => ['INR' => 299], 'rates' => $live(299, 2153, 3588),
            ],
        ],

        // Live: https://www.ambitionhost.in/gmail.php. Google Workspace, yearly per user: ₹1,500 first year, renews at ₹2,400.
        'workspace' => [
            [
                'slug' => 'workspace-business', 'name' => 'Google Workspace Business Email', 'featured' => true,
                'tagline' => 'Professional Gmail on your domain, with Meet, Drive and Docs.',
                'specs' => ['storage' => '30 GB cloud storage', 'apps' => 'Gmail, Meet, Drive, Docs, Sheets, Slides'],
                'features' => ['Professional Gmail for your domain', 'Google Meet video meetings', 'Google Calendar & schedule sharing', 'Docs, Sheets, Slides & Forms', 'Google Keep & Chat', 'Mobile & desktop access', 'Basic security and admin controls'],
                'list' => ['INR' => 2400],
                'rates' => ['annually' => ['INR' => [1500, 2400]]],
            ],
        ],
    ],

    /*
    | Prices quoted on pages but sold through the sales team, not the cart (live site, 2026-12-06). INR.
    |   managed_addons: optional add-ons for managed VPS, "starting at" per month.
    |   domain_offers: /offers deals. 'in_first_year' = .in first year; 'com_bulk' = [quantity, price per .com].
    */
    'managed_addons' => [
        ['Premium OS templates', 'Specialised templates, including Windows Server.', 499],
        ['Advanced malware scanner', 'Real-time protection against malware and threats.', 299],
        ['Offsite cloud backup', 'Automated backups to a separate cloud location.', 349],
    ],
    'domain_offers' => [
        'in_first_year' => 299,
        'com_bulk' => [[1, 699], [5, 641], [10, 611], [15, 591], [20, 571]],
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
