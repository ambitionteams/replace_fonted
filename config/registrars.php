<?php

/*
|--------------------------------------------------------------------------
| Registrar modules
|--------------------------------------------------------------------------
| Policy: buying a domain (register, transfer, renew) is MANUAL: staff place it at the registrar and press
| "Mark active" in /admin/domains. Nameservers, DNS records, lock, EPP code and the daily sync go through the
| registrar API automatically. A module with 'manual' => true (BigRock) has no API at all: nameserver and DNS
| changes are saved locally and staff are asked to apply them by hand.
|
| module => [
|   label         shown at /admin/registrars
|   class         driver implementing App\Services\Registrars\RegistrarDriver (null for a manual module)
|   fields        credential key => [label, secret?]   (secret fields are write-only, encrypted)
|   docs          API reference URL (shown to staff)
|   manual        true: no API, staff apply NS / DNS changes by hand
|   experimental  true: driver written from public docs and not yet tested against a live account
| ]
*/

return [
    'modules' => [
        'bigrock' => [
            'label' => 'BigRock',
            'class' => null,
            'docs' => 'https://www.bigrock.in',
            'manual' => true,
            'fields' => [
                'panel_url' => ['Reseller panel URL or account note (not a password)', false],
            ],
        ],
        'connectreseller' => [
            'label' => 'ConnectReseller',
            'class' => App\Services\Registrars\Drivers\ConnectResellerDriver::class,
            'docs' => 'https://www.connectreseller.com/integration-options/#api',
            'experimental' => true,
            'fields' => [
                'api_key' => ['API key', true],
                'client_id' => ['Customer ID that domains are registered under', false],
            ],
        ],
        'cosmotown' => [
            'label' => 'Cosmotown',
            'class' => App\Services\Registrars\Drivers\CosmotownDriver::class,
            'docs' => 'https://www.cosmotown.com/reseller-api',
            'experimental' => true,
            'fields' => [
                'api_key' => ['API key', true],
                'base_url' => ['API base URL (from your Cosmotown reseller docs)', false],
            ],
        ],
        'namecheap' => [
            'label' => 'Namecheap',
            'class' => App\Services\Registrars\Drivers\NamecheapDriver::class,
            'docs' => 'https://www.namecheap.com/support/api/intro/',
            'experimental' => true,
            'fields' => [
                'api_user' => ['API user', false],
                'api_key' => ['API key', true],
                'username' => ['Account username (usually the API user)', false],
                'client_ip' => ['Whitelisted server IP', false],
            ],
        ],
        'spaceship' => [
            'label' => 'Spaceship',
            'class' => App\Services\Registrars\Drivers\SpaceshipDriver::class,
            'docs' => 'https://docs.spaceship.dev/',
            'fields' => [
                'api_key' => ['API key (Spaceship > API Manager)', true],
                'api_secret' => ['API secret', true],
            ],
        ],
        'namecom' => [
            'label' => 'Name.com',
            'class' => App\Services\Registrars\Drivers\NameComDriver::class,
            'docs' => 'https://docs.name.com/',
            'fields' => [
                'username' => ['Account username ("-test" is added in sandbox mode)', false],
                'api_token' => ['API token (production, or the sandbox token in sandbox mode)', true],
            ],
        ],
        'godaddy' => [
            'label' => 'GoDaddy',
            'class' => App\Services\Registrars\Drivers\GoDaddyDriver::class,
            'docs' => 'https://developer.godaddy.com/doc/endpoint/domains',
            'fields' => [
                'api_key' => ['API key (developer.godaddy.com/keys; an OTE key in sandbox mode)', true],
                'api_secret' => ['API secret', true],
                'api_token' => ['Personal Access Token (optional, used instead of key + secret)', true],
                'shopper_id' => ['Shopper ID (optional, reseller sub-account)', false],
            ],
        ],
        'cloudflare' => [
            'label' => 'Cloudflare Registrar',
            'class' => App\Services\Registrars\Drivers\CloudflareRegistrarDriver::class,
            'docs' => 'https://developers.cloudflare.com/registrar/registrar-api/',
            'experimental' => true,
            'fields' => [
                'account_id' => ['Account ID', false],
                'api_token' => ['API token (Registrar edit + Zone DNS edit)', true],
            ],
        ],
        'wix' => [
            'label' => 'Wix',
            'class' => App\Services\Registrars\Drivers\WixDriver::class,
            'docs' => 'https://dev.wix.com/docs/api-reference/account-level/domains/domain-dns/introduction',
            'experimental' => true,
            'fields' => [
                'account_id' => ['Wix account ID', false],
                'api_key' => ['Account-level API key (Manage Domains permission)', true],
            ],
        ],
        'dynadot' => [
            'label' => 'Dynadot',
            'class' => App\Services\Registrars\Drivers\DynadotDriver::class,
            'docs' => 'https://www.dynadot.com/domain/api-commands',
            'fields' => [
                'api_key' => ['API key (Tools > API; whitelist this server IP there)', true],
            ],
        ],
        'porkbun' => [
            'label' => 'Porkbun',
            'class' => App\Services\Registrars\Drivers\PorkbunDriver::class,
            'docs' => 'https://porkbun.com/api/json/v3/documentation',
            'fields' => [
                'api_key' => ['API key (pk1_…)', true],
                'secret_api_key' => ['Secret API key (sk1_…)', true],
            ],
        ],
        'namesilo' => [
            'label' => 'NameSilo',
            'class' => App\Services\Registrars\Drivers\NameSiloDriver::class,
            'docs' => 'https://www.namesilo.com/api-reference',
            'experimental' => true,
            'fields' => [
                'api_key' => ['API key (API Manager)', true],
            ],
        ],
        'epik' => [
            'label' => 'Epik',
            'class' => App\Services\Registrars\Drivers\EpikDriver::class,
            'docs' => 'https://docs-userapi.epik.com/v2/',
            'fields' => [
                'api_key' => ['API key / signature (Profile > API Settings; whitelist this server IP there)', true],
            ],
        ],
        'namebright' => [
            'label' => 'NameBright',
            'class' => App\Services\Registrars\Drivers\NameBrightDriver::class,
            'docs' => 'https://api.namebright.com/documentation/index.html',
            'fields' => [
                'client_id' => ['API client ID', false],
                'client_secret' => ['API client secret', true],
            ],
        ],
        'vebonix' => [
            'label' => 'Vebonix (LogicBoxes)',
            'class' => App\Services\Registrars\Drivers\VebonixDriver::class,
            'docs' => 'https://manage.resellerclub.com/kb/answer/744',
            'experimental' => true,
            'fields' => [
                'auth_userid' => ['Reseller ID (auth-userid)', false],
                'api_key' => ['API key (control panel > Settings > API; whitelist this server IP there)', true],
            ],
        ],
        'sav' => [
            'label' => 'Sav.com',
            'class' => App\Services\Registrars\Drivers\SavDriver::class,
            'docs' => 'https://documenter.getpostman.com/view/9688716/TzzANHFJ',
            'experimental' => true,
            'fields' => [
                'api_key' => ['API key (from support@sav.com, who also whitelist this server IP)', true],
            ],
        ],
    ],
    /*
    | Owner rules (notes/BLUEPRINT.md section 3).
    | epp_lock_days: the client "Get EPP code" button stays disabled until this many days after the purchase
    |   (registered_at, else created_at). After that a click only raises a request for the domain team; the client never
    |   gets the code from the API.
    | clients_can_change_nameservers: fallback for the site setting of the same name (/{admin}/dns/providers). Off = clients
    |   keep our default nameservers and manage their records in the zone editor; staff can still change them.
    */
    'epp_lock_days' => (int) env('DOMAIN_EPP_LOCK_DAYS', 60),

    /*
    | Renewals (owner 2026-12-14): an expired domain can be renewed by the client for renewal_grace_days after its
    | expiry (registry grace period); after that it needs staff (redemption). A registry keeps a domain at most
    | max_years ahead, so the years a client can add stop there.
    */
    'renewal_grace_days' => (int) env('DOMAIN_RENEWAL_GRACE_DAYS', 30),
    'max_years' => 10,
    'clients_can_change_nameservers' => (bool) env('DOMAIN_CLIENTS_CAN_CHANGE_NAMESERVERS', false),
];
