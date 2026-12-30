<?php

/*
| WHMCS -> AmbitionHost migration (php artisan whmcs:import, /admin/migrate-whmcs). Guide: notes/WHMCS-MIGRATION.md.
| The source is the "whmcs" database connection (WHMCS_DB_* in .env). Nothing here is used at runtime by the site.
*/

$pairs = fn (string $env) => collect(explode(',', (string) env($env, '')))
    ->filter(fn ($pair) => str_contains($pair, ':'))
    ->mapWithKeys(fn ($pair) => [strtolower(trim(strstr($pair, ':', true))) => trim(substr(strstr($pair, ':'), 1))])
    ->all();

return [
    'connection' => env('WHMCS_DB_CONNECTION', 'whmcs'),

    'chunk' => 500,

    // Live sync (whmcs:sync, switched at /admin/migrate-whmcs): pause between batches so the website on the same server stays fast.
    'sync_pause_ms' => (int) env('WHMCS_SYNC_PAUSE_MS', 200),

    // $cc_encryption_hash from the WHMCS configuration.php. Only needed to read the service passwords WHMCS keeps
    // encrypted (tblhosting.password); without it those passwords are not imported (everything else is).
    'cc_encryption_hash' => env('WHMCS_CC_ENCRYPTION_HASH'),

    // WHMCS product id (tblproducts.id) => hosting plan slug. hosting_plans.legacy_whmcs_pid is checked first;
    // services whose product maps to nothing are skipped and listed in the run log.
    // Example: env WHMCS_PRODUCT_MAP="1:shared-starter,2:shared-plus,7:vps-2"
    'products' => collect($pairs('WHMCS_PRODUCT_MAP'))->mapWithKeys(fn ($slug, $pid) => [(int) $pid => $slug])->all(),

    // WHMCS ticket department names are matched to our departments by these words (anything else -> support).
    'departments' => ['billing' => ['bill', 'account', 'payment'], 'sales' => ['sales', 'pre-sales', 'presales']],

    // WHMCS registrar module name (tbldomains.registrar) => our registrar module (config/registrars.php), matched to
    // the registrar account added at /admin/registrars. Extend with env WHMCS_REGISTRAR_MAP="resellerclub:bigrock".
    'registrars' => $pairs('WHMCS_REGISTRAR_MAP') + [
        'namecheap' => 'namecheap', 'connectreseller' => 'connectreseller', 'cosmotown' => 'cosmotown',
        'bigrock' => 'bigrock', 'spaceship' => 'spaceship', 'namecom' => 'namecom', 'godaddy' => 'godaddy',
        'cloudflare' => 'cloudflare', 'dynadot' => 'dynadot', 'porkbun' => 'porkbun', 'namesilo' => 'namesilo',
        'epik' => 'epik', 'namebright' => 'namebright', 'vebonix' => 'vebonix', 'sav' => 'sav',
    ],
];
