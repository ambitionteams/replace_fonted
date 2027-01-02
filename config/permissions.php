<?php

/*
|--------------------------------------------------------------------------
| Staff permissions (WHMCS-style administrator roles)
|--------------------------------------------------------------------------
| groups:  the permission catalogue shown as checkboxes at /{admin}/staff/roles. Keys are the permission names used by
|          $user->hasPermission(), @can('…') and Gate::allows('…') (App\Providers\AppServiceProvider: Gate::before).
| roles:   system roles seeded by migration 2026_12_15_000005 (is_system: cannot be deleted). The Administrator role
|          always has every permission and cannot be edited. '*' = every permission.
| routes:  admin route name (Str::is pattern, first match wins) => permission(s) needed (any of). [] = any staff.
|          App\Http\Middleware\EnsureStaff checks this map first; an admin route that is not listed falls back to the
|          old `staff:support|billing|admin` strings, read through `legacy` below. Add new admin routes here.
| legacy:  old role names used as checks (`staff:billing`, $user->hasRole('billing')) => the permission they mean now.
|          'admin' always means "is an Administrator".
*/

return [
    'groups' => [
        'Clients' => [
            'clients.view' => 'View clients and their profile',
            'clients.edit' => 'Edit client account status',
            'clients.login_as' => 'Log in as a client (open their client area)',
        ],
        'Orders' => [
            'orders.view' => 'View orders',
            'orders.create' => 'Add clients and place their orders (catalogue prices); hand over Windows RDP and Residential VPS',
            'orders.accept' => 'Accept orders: record the client\'s payment with its transaction ID (also RDP and Residential VPS renewals)',
            'orders.manage' => 'Accept, activate and cancel orders',
        ],
        'Billing' => [
            'invoices.view' => 'View invoices',
            'invoices.manage' => 'Cancel and edit invoices',
            'invoices.mark_paid' => 'Mark invoices paid',
            'invoices.refund' => 'Refunds and credit notes',
            'quotes.view' => 'View quotes',
            'quotes.manage' => 'Create, send and convert quotes',
            'wallet.view' => 'View the wallet ledger',
            'wallet.topup' => 'Add funds and adjust client wallets',
            'coupons.view' => 'View coupons',
            'coupons.manage' => 'Create, edit and delete coupons',
            'reports.view' => 'See revenue, plan-wise sales and the status report',
        ],
        'Services' => [
            'services.view' => 'View services',
            'services.manage' => 'Provision, suspend, unsuspend and terminate services',
            'vps.control' => 'VPS power, root password and console',
            'vps.reinstall' => 'Reinstall a VPS operating system',
        ],
        'Domains' => [
            'domains.view' => 'View domains',
            'domains.manage' => 'Mark domains active or renewed, set expiry, registrar sync, finish tasks',
            'dns.view' => 'View DNS zones',
            'dns.manage' => 'Edit DNS records and zones',
        ],
        'Support' => [
            'tickets.view' => 'View tickets and attachments',
            'tickets.reply' => 'Reply to tickets',
            'tickets.manage' => 'Assign, change status and close tickets',
        ],
        'Products & pricing' => [
            'pricing.view' => 'View plans, prices and TLDs',
            'pricing.manage' => 'Change plans, prices, TLDs and currencies',
        ],
        'Infrastructure' => [
            'servers.view' => 'View hosting servers',
            'servers.manage' => 'Add, edit, test and delete hosting servers',
            'vps_nodes.view' => 'View VPS nodes',
            'vps_nodes.manage' => 'Add, edit, test and delete VPS nodes, link services',
            'registrars.view' => 'View registrars',
            'registrars.manage' => 'Configure and test registrars',
            'dns.providers' => 'DNS providers and default nameservers',
        ],
        'Settings' => [
            'settings.brand' => 'Brand, company and contact details',
            'settings.admin_path' => 'Change the admin URL',
            'settings.notifications' => 'Order alerts and notifications',
            'gateways.manage' => 'Configure payment gateways (Razorpay, Stripe, Dodo, USDT, Offline)',
            'mail.templates' => 'Edit email templates and send mass mail',
            'themes.manage' => 'Preview and activate themes',
        ],
        'System' => [
            'staff.manage' => 'Manage staff and roles',
            'audit.view' => 'View the audit log',
            'import.whmcs' => 'Run the WHMCS import',
        ],
    ],

    'roles' => [
        'administrator' => [
            'name' => 'Administrator',
            'description' => 'Full access to everything, including staff, roles and settings.',
            'permissions' => ['*'],
        ],
        'billing' => [
            'name' => 'Billing',
            'description' => 'Invoices, payments, wallet, coupons, services and domains.',
            'permissions' => [
                'clients.view', 'orders.view', 'orders.manage',
                'invoices.view', 'invoices.manage', 'invoices.mark_paid', 'invoices.refund', 'quotes.view', 'quotes.manage', 'wallet.view', 'wallet.topup',
                'coupons.view', 'coupons.manage', 'reports.view',
                'services.view', 'services.manage', 'vps.control', 'vps.reinstall',
                'domains.view', 'domains.manage', 'dns.view', 'dns.manage',
            ],
        ],
        // Defaults follow the owner's blueprint §2 (Support / Sales / Domain team); migration 2026_12_15_000008 adds them
        // to existing system roles without removing boxes an administrator ticked.
        'support' => [
            'name' => 'Support',
            'description' => 'Tickets and client issue resolution: client lookup, services, domains, DNS help and VPS power; adds clients, places and accepts their orders, adds money to their wallets.',
            'permissions' => [
                'clients.view', 'orders.view', 'orders.create', 'orders.accept', 'wallet.view', 'wallet.topup', 'services.view', 'domains.view', 'vps.control', 'dns.view', 'dns.manage',
                'tickets.view', 'tickets.reply', 'tickets.manage',
            ],
        ],
        'sales' => [
            'name' => 'Sales',
            'description' => 'Sales figures on the dashboard; adds clients, places their orders at catalogue prices and accepts them with the transaction ID; adds money to client wallets; hands over Windows RDP and Residential VPS; clients, invoices and prices read only.',
            'permissions' => [
                'reports.view', 'wallet.view', 'wallet.topup',
                'clients.view', 'orders.view', 'orders.create', 'orders.accept', 'invoices.view', 'quotes.view', 'coupons.view',
                'pricing.view', 'services.view', 'domains.view',
            ],
        ],
        'domains' => [
            'name' => 'Domain team',
            'description' => 'Domain search and lookup, registrar sync, EPP code requests, DNS zones and domain orders.',
            'permissions' => [
                'clients.view', 'orders.view', 'domains.view', 'domains.manage', 'dns.view', 'dns.manage', 'registrars.view',
                'tickets.view', 'tickets.reply', // reply to EPP code request tickets
            ],
        ],
        'managed' => [
            'name' => 'Managed services team',
            'description' => 'Services, VPS control and reinstall, servers and VPS nodes (view), tickets.',
            'permissions' => [
                'clients.view', 'services.view', 'services.manage', 'vps.control', 'vps.reinstall',
                'servers.view', 'vps_nodes.view', 'dns.view', 'tickets.view', 'tickets.reply',
            ],
        ],
    ],

    'routes' => [
        'admin.dashboard' => [],
        'admin.ui' => [],                                  // UI kit style guide (read-only)
        'admin.profile*' => [],                            // own name + login email: every staff member
        'admin.security*' => [],                           // own password + two-step: every staff member
        'admin.reports.gst*' => 'invoices.manage', // client names and GSTINs of a whole month: Administrator and Billing
        'admin.reports*' => 'reports.view',
        'admin.salutehost*' => 'staff.manage', // SaluteHost reports: the controller lets only Administrators in (owner 2026-12-16)
        'admin.staff*' => 'staff.manage',

        'admin.clients' => 'clients.view',
        'admin.clients.export' => 'clients.view',
        'admin.clients.emails.resend' => ['clients.edit', 'tickets.reply'],
        'admin.clients.show' => 'clients.view',
        'admin.clients.log' => 'clients.view',
        'admin.clients.create' => ['clients.edit', 'orders.create', 'orders.manage'],
        'admin.clients.store' => ['clients.edit', 'orders.create', 'orders.manage'],
        'admin.clients.pin' => 'clients.view',
        'admin.clients.bulk' => 'clients.edit',
        'admin.clients.win-back' => 'coupons.manage',
        'admin.clients.update' => 'clients.edit',
        'admin.clients.email' => 'clients.edit',
        'admin.clients.two-factor' => 'clients.edit',
        'admin.clients.login-as' => 'clients.login_as',
        'admin.transfers' => 'clients.view',
        'admin.transfers.show' => 'clients.view',
        'admin.transfers.approve' => 'clients.edit',   // completes a different-currency transfer (new currency + renewal price)
        'admin.transfers.reject' => 'clients.edit',
        'admin.clients.wallet' => 'wallet.topup',

        'admin.orders' => 'orders.view',
        'admin.orders.export' => 'orders.view',
        'admin.orders.show' => 'orders.view',
        'admin.orders.create' => ['orders.create', 'orders.manage'], // owner 2027-01-01: sales and support place orders; the price override stays with orders.manage
        'admin.orders.store' => ['orders.create', 'orders.manage'],
        'admin.orders.status' => ['orders.accept', 'orders.manage'], // orders.accept: only Accept (checked in the controller)
        'admin.orders.*' => 'orders.manage',               // create, store, bulk, status (accept / cancel / fraud / pending), destroy; mark paid also needs invoices.mark_paid

        'admin.invoices' => 'invoices.view',
        'admin.invoices.export' => 'invoices.view',
        'admin.invoices.pdf' => 'invoices.view',
        'admin.invoices.credit-note.pdf' => 'invoices.view',
        'admin.invoices.show' => 'invoices.view',
        'admin.invoices.paid' => 'invoices.mark_paid',
        'admin.invoices.refund*' => 'invoices.refund',
        'admin.invoices.*' => 'invoices.manage',
        'admin.quotes' => 'quotes.view',
        'admin.quotes.show' => 'quotes.view',
        'admin.quotes.*' => 'quotes.manage',
        'admin.wallet.usdt.approve' => 'wallet.topup',
        'admin.wallet.usdt.reject' => 'wallet.topup',
        'admin.wallet*' => 'wallet.view',
        'admin.renewals' => 'invoices.view', // expiring items + expiry emails sent
        'admin.renewals.update' => 'settings.notifications',
        'admin.transactions*' => 'invoices.view', // payment history: invoice payments + wallet movements
        'admin.coupons' => 'coupons.view',
        'admin.coupons.*' => 'coupons.manage',

        'admin.services' => 'services.view',
        'admin.services.export' => 'services.view',
        'admin.services.show' => 'services.view',
        'admin.services.vps.reinstall' => 'vps.reinstall',
        'admin.services.vps.*' => 'vps.control',
        'admin.services.login-details' => ['orders.create', 'vps.control', 'services.manage'], // orders.create and vps.control: RDP / Residential VPS only (checked in the controller)
        'admin.services.renew-paid' => ['orders.accept', 'invoices.mark_paid'], // RDP / Residential VPS renewal paid on WhatsApp
        'admin.services.details' => 'services.manage',     // plan, server, username, status, password (Admin\ServiceDetailsController)
        'admin.services.billing' => 'services.manage',     // first payment, recurring amount, cycle, next due (Admin\ServiceBillingController)
        'admin.services.*' => 'services.manage',

        'admin.domains' => 'domains.view',
        'admin.domains.show' => 'domains.view',
        'admin.domains.export' => 'domains.view',
        'admin.domains.mapping' => 'domains.view',          // Domain mapping list (owner 2026-12-15)
        'admin.domains.mapping.show' => 'domains.view',
        'admin.domains.mapping.check' => 'domains.view',     // read live NS from public DNS
        'admin.domains.mapping.account' => 'registrars.manage', // add a registrar account (API keys) from the map page
        'admin.domains.mapping.account-update' => 'registrars.manage', // edit + test the chosen account's API details on the map page
        'admin.domains.epp' => 'domains.manage',            // fetch a client's EPP code from the registrar (shown once)
        'admin.domains.*' => 'domains.manage',

        'admin.dns.providers.policy' => 'dns.providers',    // clients may / may not change nameservers
        'admin.dns.providers*' => 'dns.providers',
        'admin.dns' => 'dns.view',
        'admin.dns.show' => 'dns.view',
        'admin.dns.export' => 'dns.view',
        'admin.dns.*' => 'dns.manage',

        'admin.tickets' => 'tickets.view',
        'admin.tickets.show' => 'tickets.view',
        'admin.tickets.attachment' => 'tickets.view',
        'admin.tickets.reply' => 'tickets.reply',
        'admin.tickets.create' => 'tickets.reply',
        'admin.tickets.store' => 'tickets.reply',
        'admin.tickets.*' => 'tickets.manage',

        'admin.pricing' => 'pricing.view',
        'admin.pricing.plan' => 'pricing.view',           // read-only views; saving needs pricing.manage
        'admin.pricing.domains' => 'pricing.view',
        'admin.pricing.*' => 'pricing.manage',

        'admin.servers' => 'servers.view',
        'admin.servers.live' => 'servers.view', // page-open refresh of counts + nameservers (before the wildcard)
        'admin.servers.suspensions*' => 'services.manage', // suspends client accounts (before the wildcard)
        'admin.servers.*' => 'servers.manage',
        'admin.vps-nodes' => 'vps_nodes.view',
        'admin.vps-nodes.*' => 'vps_nodes.manage',
        'admin.registrars' => 'registrars.view',
        'admin.registrars.*' => 'registrars.manage',

        'admin.gateways*' => 'gateways.manage',
        'admin.email-templates*' => 'mail.templates',
        'admin.mass-mail*' => 'mail.templates',
        'admin.settings' => ['settings.brand', 'settings.admin_path', 'settings.notifications', 'registrars.manage', 'servers.manage'],
        'admin.settings.update' => 'settings.brand',
        'admin.settings.admin-path' => 'settings.admin_path',
        'admin.settings.captcha*' => 'settings.admin_path',   // login captcha keys + switch (owner 2026-12-28)
        'admin.settings.alerts*' => 'settings.notifications',
        'admin.settings.email-code' => 'settings.notifications',
        'admin.settings.invoice-number' => 'settings.brand',  // the number of the next invoice (owner 2026-12-30)
        'admin.settings.order-number' => 'settings.brand',    // the number new orders start from (owner 2026-12-25)
        'admin.settings.mcp*' => 'settings.brand',            // client MCP emergency switch + disconnect all (owner 2026-12-18)
        'admin.settings.other-dashboards' => 'settings.brand', // top bar Switch menu (other admin dashboards, e.g. SaluteHost)
        'admin.settings.smtp*' => 'settings.notifications', // outgoing email account (Settings > Outgoing email)
        'admin.settings.domain-search*' => 'registrars.manage', // domain search source (Settings > Domain search)
        'admin.settings.email-provider*' => 'servers.manage', // ResellerClub account for Titan / Google Workspace (Settings > Email provider)
        'admin.themes*' => 'themes.manage',

        'admin.audit' => 'audit.view',
        'admin.activity' => 'audit.view',
        'admin.migrate*' => 'import.whmcs',
    ],

    'legacy' => [
        'support' => 'tickets.view',
        'billing' => 'invoices.view',
    ],
];
