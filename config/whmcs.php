<?php

/*
| WHMCS -> AmbitionHost migration (php artisan whmcs:import, /admin/migrate-whmcs).
| The source is the "whmcs" database connection (WHMCS_DB_* in .env). Nothing here is used at runtime by the site.
*/

return [
    'connection' => env('WHMCS_DB_CONNECTION', 'whmcs'),

    'chunk' => 500,

    // WHMCS product id (tblproducts.id) => hosting plan slug. hosting_plans.legacy_whmcs_pid is checked first;
    // services whose product maps to nothing are skipped and listed in the run log.
    // Example: env WHMCS_PRODUCT_MAP="1:shared-starter,2:shared-business,7:vps-2"
    'products' => collect(explode(',', (string) env('WHMCS_PRODUCT_MAP', '')))
        ->filter(fn ($pair) => str_contains($pair, ':'))
        ->mapWithKeys(fn ($pair) => [(int) trim(strstr($pair, ':', true)) => trim(substr(strstr($pair, ':'), 1))])
        ->all(),

    // WHMCS ticket department names are matched to our departments by these words (anything else -> support).
    'departments' => ['billing' => ['bill', 'account', 'payment'], 'sales' => ['sales', 'pre-sales', 'presales']],

    // WHMCS registrar module names => our registrar module.
    'registrars' => ['namecheap' => 'namecheap', 'connectreseller' => 'connectreseller', 'cosmotown' => 'cosmotown'],
];
