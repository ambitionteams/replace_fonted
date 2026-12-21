<?php

/*
|--------------------------------------------------------------------------
| Email products bought from ResellerClub (Titan Business Email, Google Workspace)
|--------------------------------------------------------------------------
| A plan is automated when /admin/pricing sets its Provisioning to "titan" or "gworkspace" and its package to the
| ResellerClub plan ID. Credentials (reseller ID, API key, customer ID) are saved at /{admin}/settings#email-provider.
|
| The endpoint paths follow the ResellerClub HTTP API (https://httpapi.com/api/...). ResellerClub's knowledge base
| could not be read automatically when this was written, so every path and parameter name lives here: if the
| test account answers "invalid path" or "missing parameter", correct it here, run `php artisan config:clear`, and
| press "Retry purchase" on the service. Nothing is lost while a path is wrong: the order waits for staff.
|
| Placeholders in paths: {product} = the module's `product` value below.
*/

return [
    // Shows staff which IP to whitelist at ResellerClub when it refuses a call (plain-text IP echo).
    'ip_echo_url' => env('IP_ECHO_URL', 'https://api.ipify.org'),

    'resellerclub' => [
        'live_url' => env('RESELLERCLUB_API_URL', 'https://httpapi.com/api/'),
        'test_url' => env('RESELLERCLUB_TEST_API_URL', 'https://test.httpapi.com/api/'),
        'panel_url' => 'https://rclubindia.webpropanel.com/login', // "Add funds" link shown next to the balance
        'balance_path' => 'billing/reseller-balance.json',
        'suspend_path' => 'orders/suspend.json',
        'unsuspend_path' => 'orders/unsuspend.json',
        // With no fixed customer ID in Settings, each client gets their own ResellerClub customer (looked up by email, else signed up).
        'availability_path' => 'domains/available.json', // domain search source "ResellerClub"
        'customer_details_path' => 'customers/details.json',
        'customer_signup_path' => 'customers/v2/signup.json',
        // NoInvoice: the order is executed and the cost is taken from the reseller balance (no invoice for the customer).
        'invoice_option' => env('RESELLERCLUB_INVOICE_OPTION', 'NoInvoice'),
        'timeout' => 25,
    ],

    'modules' => [
        'titan' => [
            'label' => 'Titan Business Email (ResellerClub)',
            'brand' => 'Business Email',
            // Titan REST API (ResellerClub KB "Titan Email API"): product key titanmailindia or titanmailglobal, auth in
            // the query string. Paths are "METHOD path"; {product}, {order} and {months} are filled in.
            'product' => env('RESELLERCLUB_TITAN_PRODUCT', 'titanmailindia'),
            'rest' => true,
            // Plan IDs of the Global product (India: 1761 Professional, 1758 Business, 1759 Enterprise).
            'global_plan_ids' => ['1762', '1756', '1757', '1755'],
            'paths' => [
                'add' => 'POST /restapi/product/{product}/order',
                'details' => 'GET /restapi/product/{product}',
                'renew' => 'PATCH /restapi/product/{product}/order/{order}/tenure/{months}',
                'suspend' => 'PATCH /restapi/product/{product}/order/{order}/suspend',
                'unsuspend' => 'PATCH /restapi/product/{product}/order/{order}/unsuspend',
                'delete' => 'DELETE /restapi/product/{product}/order/{order}',
                'admin' => null, // Titan has no mailbox call: the client sets up mailboxes in the Titan admin panel
                'dns' => null,   // DNS records come with the order details (filter=dns_records)
                // One-use sign-in link to the Titan admin panel (valid 48 hours): the client adds mailboxes there.
                'sso' => 'GET /restapi/product/{product}/order/{order}/sso-url',
            ],
            // Find an order bought earlier (e.g. in WHMCS) by its domain: tried in this order, read-only GET calls.
            // Titan REST API (ResellerClub KB "Titan Email API", Get Order Details): GET /restapi/product/{key}?domain-name=
            'lookup' => [
                ['label' => 'Titan India', 'product' => 'titanmailindia', 'path' => '/restapi/product/titanmailindia'],
                ['label' => 'Titan Global', 'product' => 'titanmailglobal', 'path' => '/restapi/product/titanmailglobal'],
                ['label' => 'Business Email', 'product' => 'eelite/in', 'path' => 'eelite/in/orderid.json', 'details' => 'eelite/in/details.json'],
                ['label' => 'Business Email (US)', 'product' => 'eelite/us', 'path' => 'eelite/us/orderid.json', 'details' => 'eelite/us/details.json'],
            ],
            'webmail_url' => 'https://app.titan.email/',
            'admin_url' => 'https://app.titan.email/',
            // Shown to the client when the API does not return the records.
            'dns' => [
                ['type' => 'MX', 'host' => '@', 'value' => 'mx1.titan.email', 'priority' => 10],
                ['type' => 'MX', 'host' => '@', 'value' => 'mx2.titan.email', 'priority' => 20],
                ['type' => 'TXT', 'host' => '@', 'value' => 'v=spf1 include:spf.titan.email ~all', 'priority' => null],
            ],
        ],
        'gworkspace' => [
            'label' => 'Google Workspace (ResellerClub)',
            'brand' => 'Google Workspace',
            'product' => env('RESELLERCLUB_GWORKSPACE_PRODUCT', 'gapps/in'),
            'paths' => [
                'add' => '{product}/add.json',
                'details' => '{product}/details.json',
                'orderid' => '{product}/orderid.json',
                'admin' => '{product}/admin/add.json',
                'renew' => '{product}/renew.json',
                'delete' => '{product}/delete.json',
                'dns' => null,
            ],
            'lookup' => [
                ['label' => 'Google Workspace (India)', 'product' => 'gapps/in', 'path' => 'gapps/in/orderid.json', 'details' => 'gapps/in/details.json'],
                ['label' => 'Google Workspace', 'product' => 'gapps/us', 'path' => 'gapps/us/orderid.json', 'details' => 'gapps/us/details.json'],
            ],
            'webmail_url' => 'https://mail.google.com/a/{domain}',
            'admin_url' => 'https://admin.google.com/',
            'dns' => [
                ['type' => 'MX', 'host' => '@', 'value' => 'smtp.google.com', 'priority' => 1],
                ['type' => 'TXT', 'host' => '@', 'value' => 'v=spf1 include:_spf.google.com ~all', 'priority' => null],
            ],
        ],
    ],
];
