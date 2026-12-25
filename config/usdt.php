<?php

/*
| USDT payments on two public chains (owner 2026-12-25). Addresses, the switch, the smallest amount and the optional TronGrid
| key are set in the admin (Payment gateways > USDT). We only read the chain: no private key exists anywhere in this app.
*/

return [
    'valid_minutes' => 60,      // shown to the client
    'late_hours' => 24,         // a transfer with the exact amount is still matched this long after that
    'max_open' => 5,            // open requests per client
    'min_amount' => 5,          // default, changed in the admin
    'max_amount' => 100000,
    'timeout' => 10,

    'networks' => [
        'trc20' => [
            'name' => 'TRC20', 'chain' => 'Tron', 'decimals' => 6,
            'contract' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t',
            'api' => env('TRONGRID_URL', 'https://api.trongrid.io'),
        ],
        'bep20' => [
            'name' => 'BEP20', 'chain' => 'BNB Smart Chain', 'decimals' => 18,
            'contract' => '0x55d398326f99059fF775485246999027B3197955',
            // Tried in this order. The first must answer eth_getLogs over a range of blocks; the next ones serve single transactions.
            'rpc' => array_values(array_filter(array_map('trim', explode(',', (string) env('BSC_RPC_URLS', 'https://bsc-rpc.publicnode.com,https://bsc-dataseed.bnbchain.org'))))),
            'confirmations' => 20,   // about 10 seconds
            'lookback' => 4500,      // blocks read when we have no position yet (public nodes keep about an hour)
            'chunk' => 1500,
        ],
    ],
];
