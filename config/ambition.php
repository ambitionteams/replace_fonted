<?php

/*
| Brand, trust signals and contact details used across the site.
| Edit here, never inline in Blade.
*/

return [
    'brand' => 'AmbitionHost',
    'domain' => 'ambitionhost.in',

    'trust' => [
        'clients' => '5,000+',
        'datacenter' => 'Indian Data Center',
        'stack' => 'LiteSpeed + NVMe',
        'security' => 'Imunify360',
        'uptime' => '99.9% uptime',
        'payments' => ['UPI', 'RuPay', 'Visa', 'Mastercard', 'Net Banking'],
    ],

    'contact' => [
        'sales_email' => env('AMBITION_SALES_EMAIL', 'sales@ambitionhost.in'),
        'support_email' => env('AMBITION_SUPPORT_EMAIL', 'support@ambitionhost.in'),
        'phone' => env('AMBITION_PHONE', ''),
        'whatsapp' => env('AMBITION_WHATSAPP', ''),
    ],

    'domains' => [
        // Availability driver: 'rdap' (free, public registry lookups). A registrar
        // API driver (ResellerClub / Namecheap / etc.) plugs into the same interface.
        'availability_driver' => env('DOMAIN_AVAILABILITY_DRIVER', 'rdap'),
        'rdap_endpoint' => env('DOMAIN_RDAP_ENDPOINT', 'https://rdap.org/domain/'),
        'cache_seconds' => 600,
        'timeout' => 6,
    ],
];
