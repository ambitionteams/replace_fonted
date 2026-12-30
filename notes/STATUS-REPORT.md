# AmbitionHost Platform: Work Status Report

9 December 2026 · branch `claude/confident-goodall-a38udz` · GitHub `ambitionteams/replace_fonted`

This report lists every part of the project, how far it has reached, and every file with one line on what it does. It is generated from the code (`notes/build-status-report.php`), so the file lists are complete. For requirements and open questions see `notes/SRS.md`.

## 1. Summary

| Item | Count |
|---|---|
| PHP files in `app/` | 201 |
| Blade views (`resources/views`) | 172 |
| Theme override views (`resources/themes`) | 3 |
| Database migrations | 29 |
| Routes (web + webhooks + admin + client) | 260 |
| Automated tests | 283 tests in 40 files, all passing |


| Area | Done | Notes |
|---|---|---|
| Database (schema, models, migrations) | 95% | Done. Orders module tables, add-ons / configurable options, credit notes still to add. |
| Pricing and catalogue | 95% | Done. All live plans incl. AI Agent VPS; INR / USD / EUR; admin pricing manager. Configurable options planned. |
| Public website (frontend) | 90% | All live pages and prices. Full shadcn-style redesign is the next task. |
| Cart, checkout, GST billing | 90% | Done. Credit notes, refunds, partial payments, quotes planned. |
| Payments | 85% | Razorpay (INR), Stripe (USD / EUR), wallet, test gateway, verified webhooks. Needs live keys + live test. |
| Domain integration | 75% | Manual buying + API NS / DNS / lock / EPP; 16 registrar modules written and mock-tested; none tested on a live account yet. |
| Hosting automation (WHM / cPanel, DirectAdmin) | 85% | Done; needs a live WHM server test. |
| VPS automation + control panel | 75% | Create / suspend / terminate + client and admin panels; panel APIs untested on a live node. |
| Client area | 85% | Done. Knowledgebase, announcements, sub-accounts planned. |
| Admin portal | 75% | Done incl. WHMCS-style roles. Orders module, reports, email templates planned. |
| Notifications (Telegram + email) | 90% | Done; needs bot token and emails in settings. |
| WHMCS import | 90% | Done; needs a run against the real WHMCS database. |
| Resale readiness (themes, white-label, headless API, installer) | 35% | Themes + white-label done; headless API, installer, licence planned. |
| Overall vs WHMCS | about 70% |  |


## 2. Database

SQLite locally, MySQL / MariaDB in production. Every table is created by a migration below; `php artisan migrate` applies new ones.

### 2.1 Migrations
| Migration | Tables |
|---|---|
| `0001_01_01_000000_create_users_table.php` | users (new), password_reset_tokens (new), sessions (new) |
| `0001_01_01_000001_create_cache_table.php` | cache (new), cache_locks (new) |
| `0001_01_01_000002_create_jobs_table.php` | jobs (new), job_batches (new), failed_jobs (new) |
| `2026_12_06_063743_create_currencies_table.php` | currencies (new) |
| `2026_12_06_063744_create_hosting_plans_tables.php` | hosting_plans (new), hosting_plan_prices (new) |
| `2026_12_06_063745_create_domain_tlds_tables.php` | domain_tlds (new), domain_tld_prices (new) |
| `2026_12_07_000000_create_inquiries_table.php` | inquiries (new) |
| `2026_12_08_000000_add_resources_to_hosting_plans_table.php` | hosting_plans (changed) |
| `2026_12_09_000000_add_billing_details_to_users_table.php` | users (changed) |
| `2026_12_09_000001_create_billing_tables.php` | orders (new), services (new), domains (new), invoices (new), invoice_items (new), payments (new) |
| `2026_12_09_000002_create_tickets_tables.php` | tickets (new), ticket_messages (new) |
| `2026_12_10_000000_create_site_settings_table.php` | site_settings (new) |
| `2026_12_10_000001_create_automation_tables.php` | users (changed), servers (new), registrars (new), hosting_plans (changed), services (changed), domains (changed), dns_records (new), ticket_attachments (new), audit_logs (new), cron_runs (new), import_runs (new) |
| `2026_12_10_000002_add_legacy_ids_for_whmcs_import.php` | invoice_items (changed), ticket_messages (changed) |
| `2026_12_11_000000_create_portal_and_vps_tables.php` | invoices (changed), vps_nodes (new), services (changed), ssh_keys (new) |
| `2026_12_12_000000_create_promo_codes_table.php` | promo_codes (new), orders (changed) |
| `2026_12_13_000000_create_wallet_and_account_type.php` | users (changed), wallet_transactions (new) |
| `2026_12_14_000000_create_dns_providers.php` | dns_providers (new), domains (changed), dns_records (changed) |
| `2026_12_15_000001_add_manual_domain_workflow.php` | domains (changed) |
| `2026_12_15_000002_add_alert_columns_to_orders.php` | orders (changed) |
| `2026_12_15_000003_add_vps_provisioning.php` | vps_nodes (changed), services (changed) |
| `2026_12_15_000004_add_euro_currency.php` | data change |
| `2026_12_15_000005_create_staff_roles.php` | staff_roles (new), users (changed) |
| `2026_12_15_000006_add_epp_requests_and_tld_auto_purchase.php` | domains (changed), domain_tlds (changed) |
| `2026_12_15_000007_add_invoice_reminders_and_wallet_topup_key.php` | invoices (changed), wallet_transactions (changed) |
| `2026_12_15_000008_update_staff_role_defaults_and_server_auth.php` | servers (changed) |
| `2026_12_15_000009_add_first_payment_amounts.php` | services (changed), domains (changed) |
| `2026_12_15_000010_add_order_admin_columns.php` | orders (changed) |
| `2026_12_15_000011_add_client_number_and_support_pin.php` | users (changed) |


### 2.2 Models (`app/Models`)
| File | What it does |
|---|---|
| `app/Models/AuditLog.php` | Append-only record of security and admin actions (App\Support\Audit::log). Secrets never go in meta. |
| `app/Models/Concerns/FlushesPricingCache.php` | Any change to a pricing model invalidates the compiled catalogue, so the Admin Pricing Manager's edits show on the site immediately. |
| `app/Models/CronRun.php` | Heartbeat of a scheduled billing/automation command (shown on the admin dashboard). |
| `app/Models/Currency.php` | Currency (INR / USD / EUR): symbol, decimals, exchange rate, default flag. |
| `app/Models/DnsProvider.php` | Where DNS zones are hosted: the Cloudflare API, or a PowerDNS server on our own VPS (a DNS cluster with our nameservers). The API secret is encrypted at rest and write-only in the admin form. |
| `app/Models/DnsRecord.php` | One DNS record of a domain (type, name, content, TTL, priority, proxied, remote id). |
| `app/Models/Domain.php` | A domain registered or transferred through us. EPP code is encrypted at rest and never put in page HTML unasked. |
| `app/Models/DomainTld.php` | A TLD we sell (.com, .in …) with its registrar settings. |
| `app/Models/DomainTldPrice.php` | Register / renew / transfer price of a TLD per currency. |
| `app/Models/HostingPlan.php` | A hosting / VPS plan: group, name, resources JSON, free domain, automation module + package. |
| `app/Models/HostingPlanPrice.php` | Price of a plan per billing cycle and currency (stored as the cycle total). |
| `app/Models/ImportRun.php` | One `whmcs:import` run: options, per-table counts and the log, so a migration can be audited afterwards. |
| `app/Models/Inquiry.php` | A contact / sales enquiry from /contact. Admin inbox arrives in Phase 5. |
| `app/Models/Invoice.php` | A GST invoice. Unpaid invoices are proforma (no tax invoice number); the sequential tax invoice number is assigned when payment is received (App\Services\Billing\BillingService::markPaid()). |
| `app/Models/InvoiceItem.php` | One line of an invoice (new service, renewal, domain, discount, GST-free invoice payment). |
| `app/Models/Order.php` | A checkout: what the client bought at once. Its first invoice carries the amounts. status: pending (unpaid) and paid (paid, not accepted yet) are both "Pending" in the admin Orders list (WHMCS order status); active = … |
| `app/Models/Payment.php` | One payment attempt with a gateway. gateway_payment_id is unique, which makes callbacks and webhooks idempotent. |
| `app/Models/PromoCode.php` | A coupon. Money fields (fixed value, min_subtotal) are in `currency`; a code with a currency only works on orders billed in it. Evaluated by App\Services\Cart\Promotions, never trusted from the request. |
| `app/Models/Registrar.php` | A domain registrar account (modules in config/registrars.php). Credentials are an encrypted JSON object. |
| `app/Models/Server.php` | A cPanel/WHM or DirectAdmin server that hosting accounts are created on. The API credential (WHM API token, WHM root password, DirectAdmin login key or password) is encrypted at rest, write-only in the form and never … |
| `app/Models/Service.php` | A hosting product a client owns (shared, WordPress, VPS, cloud, AI, reseller, email, SSL). |
| `app/Models/SiteSetting.php` | Key / value brand and system settings edited in Admin › Settings. |
| `app/Models/SshKey.php` | A client's OpenSSH public key. Installed for root when they reinstall a VPS (where the panel supports it). |
| `app/Models/StaffRole.php` | A staff role (WHMCS "Administrator Roles"): a named permission checklist. System roles are seeded from config('permissions.roles') and cannot be deleted; the Administrator role always holds every permission. |
| `app/Models/Ticket.php` | Support ticket (department, status, priority, client). |
| `app/Models/TicketAttachment.php` | A file on a ticket message. Stored on the private local disk; downloaded only through an ownership-checked route. |
| `app/Models/TicketMessage.php` | One message in a ticket (client or staff) with attachments. |
| `app/Models/User.php` | A client account. Billing country + state decide GST place of supply (App\Services\Billing\TaxCalculator). |
| `app/Models/VpsNode.php` | A Virtualizor, Proxmox VE or SolusVM panel that VPS services run on. Credentials are encrypted with the app key. |
| `app/Models/WalletTransaction.php` | One line of a client's wallet ledger. Written only by App\Services\Billing\WalletService. |


### 2.3 Seeders and factories
| File | What it does |
|---|---|
| `database/seeders/DatabaseSeeder.php` | Runs the seeders (pricing catalogue). |
| `database/seeders/PricingSeeder.php` | Seeds currencies, hosting plans (+ prices) and TLDs (+ prices) from config/ambition_pricing.php. Idempotent: re-running updates rows by code/slug/tld. |
| `database/factories/UserFactory.php` | Test user factory. |


## 3. Controllers and routes

Every page and action is a named route in `routes/web.php` (260 routes). The admin area lives under a configurable path; each admin route is guarded by a permission in `config/permissions.php`.

### 3.1 Public site, cart, checkout, webhooks
| File | What it does | Routes |
|---|---|---|
| `app/Http/Controllers/CartController.php` | Cart page: add / remove, billing cycle switch, domain pairing, promo codes, GST estimate. | 6 |
| `app/Http/Controllers/CheckoutController.php` | Cart -> billing address -> review with GST -> order + invoice -> payment gateway. The billing address decides the currency (INR in India; USD elsewhere, or EUR when the client chose it) and the tax (CGST+SGST, IGST or… | 3 |
| `app/Http/Controllers/ContactController.php` | Contact form: stores the inquiry, emails the team, honeypot + throttle. | 2 |
| `app/Http/Controllers/Controller.php` | Base controller. | 0 |
| `app/Http/Controllers/CurrencyController.php` | No-JS fallback for the currency switcher (the JS version updates prices in place). | 1 |
| `app/Http/Controllers/DomainController.php` | Domains page and live availability check (RDAP, JSON). | 2 |
| `app/Http/Controllers/SeoController.php` | Dynamic sitemap.xml and robots.txt; list of public pages. | 2 |
| `app/Http/Controllers/WebhookController.php` | Gateway webhooks (CSRF-exempt, signature-verified). They catch payments whose browser never came back. BillingService::markPaid() is idempotent, so a webhook arriving after the callback changes nothing. | 2 |


### 3.2 Sign-in and account (`Auth/`)
| File | What it does | Routes |
|---|---|---|
| `app/Http/Controllers/Auth/EmailVerificationController.php` | Enter the 6-digit email code (or get a new one). Verified accounts go on to where they were heading. | 3 |
| `app/Http/Controllers/Auth/LoginController.php` | Client and staff sign-in. Passwords are checked by App\Auth\LegacyAwareUserProvider (bcrypt, or an imported WHMCS hash that is upgraded on success). Accounts with two-factor go through a code step before the session s… | 7 |
| `app/Http/Controllers/Auth/PasswordResetController.php` | Forgot password (emailed link, 60-minute token) and the reset form it opens. | 4 |
| `app/Http/Controllers/Auth/RegisterController.php` | Client sign-up (personal or business). A 6-digit code verifies the email before checkout; the address comes at checkout. | 2 |


### 3.3 Client area (`Client/`)
| File | What it does | Routes |
|---|---|---|
| `app/Http/Controllers/Client/AccountController.php` | Profile, billing address (used on future invoices only) and password. | 4 |
| `app/Http/Controllers/Client/Concerns.php` | Client-area records are private: another account's id answers 404, never 403, so ids can't be probed. | 0 |
| `app/Http/Controllers/Client/DashboardController.php` | /dashboard: KPI cards, service quick actions (SSO, webmail, VPS), domain quick-renew, recent invoices and tickets. | 1 |
| `app/Http/Controllers/Client/DomainController.php` | My domains: nameservers, registrar lock, DNS records, EPP (transfer-out) code request, auto-renew and renewal. Changes go to the registrar through DomainOperations. With no registrar connected they are saved here and … | 12 |
| `app/Http/Controllers/Client/InvoiceController.php` | Invoice list, the GST tax invoice (print / save as PDF), and paying an invoice with a gateway. | 7 |
| `app/Http/Controllers/Client/SearchController.php` | Global client-area search over the signed-in client's own services, domains, invoices and tickets. | 1 |
| `app/Http/Controllers/Client/SecurityController.php` | Two-factor sign-in: set up with an authenticator app, recovery codes, turn off (password required). | 5 |
| `app/Http/Controllers/Client/ServiceController.php` | Hosting services: specs, renewal, prorated upgrade, downgrade at renewal and control panel single sign-on. | 6 |
| `app/Http/Controllers/Client/SshKeyController.php` | SSH Key Manager: public keys saved on the account, offered on every VPS reinstall. | 2 |
| `app/Http/Controllers/Client/TicketController.php` | Support tickets: list, open, reply thread, close. Staff replies come from the admin portal (Phase 5). | 7 |
| `app/Http/Controllers/Client/VpsController.php` | /dashboard/vps: the client's VPS and cloud servers, and the control panel for one VM (power, reinstall, root password, SSH keys, live usage, VNC console). One-time secrets (new root password, console password) are sho… | 7 |
| `app/Http/Controllers/Client/WalletController.php` | The client's wallet: balance, ledger and how to add funds (through the sales team; staff credit it in /admin). | 1 |


### 3.4 Admin portal (`Admin/`)
| File | What it does | Routes |
|---|---|---|
| `app/Http/Controllers/Admin/AuditController.php` | Admin › Audit log with filters. | 1 |
| `app/Http/Controllers/Admin/ClientController.php` | Admin › Clients: list, search, detail, edit, wallet, login details, role. | 4 |
| `app/Http/Controllers/Admin/CouponController.php` | /admin/coupons: promo codes for the cart (billing staff). A code takes money off the first invoice only; Promotions::evaluate() decides whether it applies, on prices from PricingService. | 6 |
| `app/Http/Controllers/Admin/DashboardController.php` | Revenue per currency (never summed across currencies), workload and automation health. | 1 |
| `app/Http/Controllers/Admin/DnsController.php` | DNS manager: every zone, and a full zone editor per domain (records, nameservers, provider, import/export). | 12 |
| `app/Http/Controllers/Admin/DnsProviderController.php` | DNS providers (Cloudflare API, PowerDNS VPS) and the default nameservers. Secrets are write-only. | 9 |
| `app/Http/Controllers/Admin/DomainController.php` | Domains for staff. Buying is manual: a paid register / transfer / renew waits here until staff complete it at the registrar and press "Mark active" (picking the registrar account + expiry) or "Mark renewed" (a TLD wit… | 3 |
| `app/Http/Controllers/Admin/InvoiceController.php` | Admin › Invoices: list, detail, mark paid, cancel, add payment. | 4 |
| `app/Http/Controllers/Admin/MigrateController.php` | /admin/migrate-whmcs: source check, dry run / import (queued), and the log of every run. | 3 |
| `app/Http/Controllers/Admin/NotificationSettingsController.php` | Order alerts at /{admin path}/settings#order-alerts: Telegram bot token (write-only, encrypted) and chats, sales and domain-team emails, reminder interval. The form lives in admin.partials.order-alerts on the settings… | 2 |
| `app/Http/Controllers/Admin/OrderController.php` | WHMCS-style Orders: list (status filter + search), order detail, Accept / Cancel / Fraud / Pending / Delete, and "Add new order" for a client. Permissions (config/permissions.php): admin.orders + admin.orders.show nee… | 6 |
| `app/Http/Controllers/Admin/PricingController.php` | Pricing Manager: every plan's prices per currency and cycle, specs and provisioning package, plus TLD register/renew/transfer rates and exchange rates, on one screen. Prices are entered per month (per year for yearly … | 5 |
| `app/Http/Controllers/Admin/RegistrarController.php` | Registrar accounts. Secret fields are write-only (encrypted JSON); a blank secret on save keeps the stored one. | 3 |
| `app/Http/Controllers/Admin/ReportController.php` | Plan-wise sales for 7 days / 30 days / 12 months per currency, the status report, and a CSV export (reports.view). | 2 |
| `app/Http/Controllers/Admin/ServerController.php` | cPanel/WHM and DirectAdmin servers. WHM signs in with an API token (recommended) or the root password; DirectAdmin with a login key or password. The credential is write-only: encrypted at rest, never shown again, neve… | 8 |
| `app/Http/Controllers/Admin/ServiceBillingController.php` | WHMCS-style billing edit on a service (services.manage, via admin.services.*): first payment, recurring amount, billing cycle and next due date. Audited with the old and new values. Renewal invoices raised later use t… | 1 |
| `app/Http/Controllers/Admin/ServiceController.php` | All hosting services, with manual lifecycle actions that run the same Provisioner as the automation, and one service's screen: details, "Retry provisioning" / "Create VM now", and for a VPS the live control panel (Adm… | 3 |
| `app/Http/Controllers/Admin/SettingsController.php` | White-label settings: brand, contact, GST identity and the active frontend theme. Applied site-wide at once. | 3 |
| `app/Http/Controllers/Admin/StaffController.php` | Staff members: add (new account or an existing one), change role, disable / enable, remove staff access. At least one active Administrator always remains, and nobody can lock themselves out from here. | 5 |
| `app/Http/Controllers/Admin/StaffRoleController.php` | Staff roles (WHMCS "Administrator Roles"): a name plus a permission checklist (config/permissions.php). System roles cannot be deleted; the Administrator role always has every permission and cannot be edited. | 6 |
| `app/Http/Controllers/Admin/ThemeController.php` | /admin/themes: gallery of installed themes, preview, 1-click activation and ZIP install (admins only). | 5 |
| `app/Http/Controllers/Admin/TicketController.php` | Admin › Tickets: queue, reply, assign, status. | 5 |
| `app/Http/Controllers/Admin/VpsController.php` | Staff side of the VPS control panel at /{admin}/services/{service}: the same VpsManager calls as the client page (each one audited with the staff member as actor). A new root password or VNC password is shown only in … | 5 |
| `app/Http/Controllers/Admin/VpsNodeController.php` | /admin/vps-nodes: Virtualizor, Proxmox VE and SolusVM panels. API secrets are write-only (encrypted at rest, a blank field keeps the stored value). Also links a client's VPS service to its VM (node + VM id). | 8 |
| `app/Http/Controllers/Admin/WalletController.php` | Client wallets (billing staff). The sales team takes the payment (WhatsApp, UPI, bank), then adds it here against the client with the payment's transaction ID (unique); corrections need a reason, and a credit a refere… | 2 |


### 3.5 Middleware, form requests, validation rules
| File | What it does |
|---|---|
| `app/Http/Middleware/ApplyTheme.php` | Per-request theme choice, on top of the active theme registered at boot: - /admin always renders with the default theme, so a broken theme can never lock staff out. - Staff can preview any installed theme with ?previe… |
| `app/Http/Middleware/EnsureEmailVerified.php` | `email.code`: an account must confirm its email with the 6-digit code before checkout. |
| `app/Http/Middleware/EnsureStaff.php` | Guards /admin. Clients (and disabled staff) get a 404, so the admin area is not advertised. What a staff member may open is decided by permissions (config/permissions.php, staff roles at /{admin}/staff/roles): the rou… |
| `app/Http/Middleware/ResolveCurrency.php` | Decides the visitor's currency, in priority order: ?currency=USD -> ah_currency cookie (written by the JS switcher) -> session -> visitor country on a first visit (CF-IPCountry etc.: India -> INR, elsewhere -> USD) ->… |
| `app/Http/Requests/AccountRequest.php` | Validation for the client account / billing details form. |
| `app/Http/Requests/BillingDetailsRequest.php` | Name, contact and billing address, as a GST invoice needs them. Used by registration, the account page and checkout. Indian addresses pick a GST state (its code decides CGST+SGST vs IGST); others type a region. |
| `app/Http/Requests/RegisterRequest.php` | Short sign-up: account type (personal / business), name, email, phone with country code, password. Business accounts add the company name and, optionally, a GSTIN (India) or VAT / tax ID (elsewhere). The billing addre… |
| `app/Rules/Gstin.php` | A well-formed GSTIN (15 characters, valid check digit), optionally registered in a given state. |


## 4. Business logic (services)

### 4.1 Pricing and catalogue (`app/Services/Pricing`)
| File | What it does |
|---|---|
| `app/Services/Pricing/CatalogCompiler.php` | Compiles the pricing catalogue into ONE normalised array shape, whether it comes from the database (live) or config/ambition_pricing.php (seed + fallback). |
| `app/Services/Pricing/PricingService.php` | THE single read-path for every price on the site (plans, renewals, TLDs, currencies). Blade uses it through <x-price>, <x-tld-price>, <x-currency-switcher>; controllers inject it. |


### 4.2 Cart and coupons (`app/Services/Cart`)
| File | What it does |
|---|---|
| `app/Services/Cart/Cart.php` | Session cart. Stores only WHAT was chosen (slug, cycle, domain, years); prices are always recalculated from PricingService in the current currency, so the client can never tamper with an amount. Checkout turns it into… |
| `app/Services/Cart/Promotions.php` | Works out what a promo code takes off a set of priced cart lines. The cart, checkout and BillingService all call evaluate() on lines priced by PricingService, so a posted amount is never used. A discount applies to th… |


### 4.3 Billing, GST, wallet (`app/Services/Billing`)
| File | What it does |
|---|---|
| `app/Services/Billing/BillingService.php` | Orders, invoices, payments, renewals and upgrades. Every amount comes from PricingService; nothing posted by the browser is trusted. Paying an invoice is idempotent: gateways, callbacks and webhooks may all report the… |
| `app/Services/Billing/RenewalReminders.php` | Renewal reminder emails (owner's rule, blueprint 5.1): billing.reminder_days before the due date (default 10, 5, 3). The first goes out with the renewal invoice (billing:generate-renewals), the others from billing:sen… |
| `app/Services/Billing/TaxCalculator.php` | GST engine. Place of supply is the customer's billing address (B2C and B2B online services): |
| `app/Services/Billing/WalletService.php` | Client wallet (WHMCS "credit balance"). Funds come in only through staff (`/admin/clients/{user}`) after the sales team has received the money, always with the payment's transaction ID; a top-up is an advance, not a s… |


### 4.4 Payments (`app/Services/Payments`)
| File | What it does |
|---|---|
| `app/Services/Payments/GatewayManager.php` | Picks the gateways that can take a payment in a currency: preferred first, simulator last. |
| `app/Services/Payments/PaymentGateway.php` | A way to pay an invoice. begin() returns the page or redirect that collects the payment. |
| `app/Services/Payments/RazorpayGateway.php` | Razorpay Standard Checkout (INR: UPI, RuPay, cards, net banking, wallets). begin() creates a Razorpay order for the invoice total; the checkout modal posts back a signature that RazorpayGateway::verifyPayment() checks… |
| `app/Services/Payments/StripeGateway.php` | Stripe Checkout (USD / EUR cards for international customers: every active currency except INR, which is Razorpay's). begin() opens a hosted Checkout Session; the return URL re-reads the session from Stripe (never tru… |
| `app/Services/Payments/TestGateway.php` | Simulated gateway so checkout works end to end on a laptop or in tests. It shows "Simulate a successful payment" / "Simulate a failed payment" buttons. It is unavailable when APP_ENV=production, whatever PAYMENTS_TEST… |


### 4.5 Domain search (`app/Services/Domains`)
| File | What it does |
|---|---|
| `app/Services/Domains/DomainAvailability.php` | Native domain availability (no WHMCS). Default driver queries public RDAP concurrently: HTTP 404 -> available, HTTP 200 -> registered, anything else -> unknown. A registrar API driver (for premium pricing / reserved n… |


### 4.6 Registrar integration (`app/Services/Registrars`)
| File | What it does |
|---|---|
| `app/Services/Registrars/Contact.php` | Registrant contact from the client's billing details, in the shapes registrars expect. |
| `app/Services/Registrars/DomainOperations.php` | Domain lifecycle against the registrar chosen for each domain: the one it is already on, else an active registrar whose TLD list includes it, else the default registrar. Every method returns [bool ok, ?string message … |
| `app/Services/Registrars/Drivers/CloudflareRegistrarDriver.php` | Cloudflare Registrar (https://developers.cloudflare.com/registrar/registrar-api/, API beta) + the zone's DNS records. Bearer API token with Account > Registrar (edit) and Zone > DNS (edit) + Zone (read) for the zones,… |
| `app/Services/Registrars/Drivers/ConnectResellerDriver.php` | ConnectReseller reseller API, checked against "API Documentation v11 (Updated) 04-11-2025" (https://www.connectreseller.com/integration-options/#api -> cr-api-document-v12.pdf). Every call is a GET to https://api.conn… |
| `app/Services/Registrars/Drivers/CosmotownDriver.php` | Cosmotown reseller API. UNVERIFIED: https://www.cosmotown.com/reseller-api is a script-rendered page that refuses automated reads (HTTP 403), and Cosmotown hands its API reference to resellers on request; no public co… |
| `app/Services/Registrars/Drivers/DynadotDriver.php` | Dynadot Advanced Domain API (https://www.dynadot.com/domain/api-commands): GET https://api.dynadot.com/api3.json ?key=…&command=…; sandbox https://api-sandbox.dynadot.com/api3.json with a sandbox key. Every answer is … |
| `app/Services/Registrars/Drivers/EpikDriver.php` | Epik Domains API v2 (https://docs-userapi.epik.com/v2/, OpenAPI 3.1): https://usersapiv2.epik.com/v2 with "Authorization: Bearer {api key}" (the ?SIGNATURE= query key is deprecated and stops working on 2027-04-27). Th… |
| `app/Services/Registrars/Drivers/GoDaddyDriver.php` | GoDaddy Domains API v1 (https://developer.godaddy.com/doc, OpenAPI domains-v1.json). Production https://api.godaddy.com, OTE https://api.ote-godaddy.com (OTE needs its own OTE key). Auth: the classic key + secret from… |
| `app/Services/Registrars/Drivers/NameBrightDriver.php` | NameBright public REST API (https://www.namebright.com/api, OpenAPI at https://api.namebright.com/documentation/current/doc.json): https://api.namebright.com with a Bearer token from POST /auth/token (grant_type=clien… |
| `app/Services/Registrars/Drivers/NameComDriver.php` | name.com CORE API (https://docs.name.com/, OpenAPI namecom.api.yaml v1.37). HTTP Basic with the account username and an API token (Account Settings > Security > API Tokens). Production https://api.name.com, sandbox ht… |
| `app/Services/Registrars/Drivers/NameSiloDriver.php` | NameSilo API (https://www.namesilo.com/api-reference): GET https://www.namesilo.com/api/{operation}?version=1 &type=json&key=…; sandbox https://sandbox.namesilo.com/api/ with sandbox credentials from NameSilo support.… |
| `app/Services/Registrars/Drivers/NamecheapDriver.php` | Namecheap XML API (https://www.namecheap.com/support/api/intro/). POST application/x-www-form-urlencoded to https://api.namecheap.com/xml.response (sandbox: https://api.sandbox.namecheap.com/xml.response) with ApiUser… |
| `app/Services/Registrars/Drivers/PorkbunDriver.php` | Porkbun JSON API v3 (https://porkbun.com/api/json/v3/documentation, OpenAPI at /api/json/v3/spec). POST https://api.porkbun.com/api/json/v3/{path} with the X-API-Key + X-Secret-API-Key headers; answers carry "status":… |
| `app/Services/Registrars/Drivers/SavDriver.php` | Sav.com "Sav Domain APIs v1" (Postman collection https://documenter.getpostman.com/view/9688716/TzzANHFJ): GET https://api.sav.com/domains_api_v1/{command} with the key in an "APIKEY" header. Sav issues keys and white… |
| `app/Services/Registrars/Drivers/SpaceshipDriver.php` | Spaceship API (https://docs.spaceship.dev/), base https://spaceship.dev/api/v1, headers X-Api-Key + X-Api-Secret (create the key in Spaceship > API Manager with scopes domains:read, domains:write, domains:transfer, dn… |
| `app/Services/Registrars/Drivers/VebonixDriver.php` | Vebonix (reseller.vebonix.com / cp.vebonix.com) is a white-label LogicBoxes reseller: its storefront is a LogicBoxes "SuperSite 2" (reseller id 684368) and its control panel is the LogicBoxes OrderBox panel. A LogicBo… |
| `app/Services/Registrars/Drivers/WixDriver.php` | Wix account-level Domains APIs (https://dev.wix.com/docs/api-reference/account-level/domains). EXPERIMENTAL: test on one domain first. Headers: "Authorization: {account-level API key}" (no Bearer prefix) + "wix-accoun… |
| `app/Services/Registrars/EppRequests.php` | Owner rule 2 (60-day EPP lock). A client never gets the transfer code from the registrar API: - before registrars.epp_lock_days after the purchase the request is refused; - after that a request is recorded on the doma… |
| `app/Services/Registrars/ManagesDns.php` | Registrars that also serve DNS for the domain (records are pushed as a full set). |
| `app/Services/Registrars/RecordParts.php` | Splits our DnsRecord rows (type / name / content / ttl / priority, name '@' = apex) into the pieces registrar DNS APIs ask for. SRV content is "weight port target" with the priority in `priority`; SRV names are "_serv… |
| `app/Services/Registrars/RegistrarDriver.php` | One registrar API. Implementations live in Drivers/. Every method throws RegistrarException on failure. Drivers that also host DNS implement ManagesDns. |
| `app/Services/Registrars/RegistrarException.php` | A registrar refused or failed an action. The message is safe to show staff (no credentials). |


### 4.7 DNS hosting (`app/Services/Dns`)
| File | What it does |
|---|---|
| `app/Services/Dns/DnsDriver.php` | A DNS hosting backend. Records are plain arrays: ['type', 'name' (relative: '@', 'www'), 'content', 'ttl', 'priority' (MX/SRV), 'proxied', 'remote_id']. Our database is the source of truth: push() reconciles the provi… |
| `app/Services/Dns/DnsException.php` | Error thrown by a DNS provider driver. |
| `app/Services/Dns/DnsManager.php` | DNS hosting: one zone per domain at a DnsProvider (Cloudflare or our PowerDNS VPS). Our dns_records table is the source of truth; every change is pushed to the provider. Domains with no zone keep the old path (records… |
| `app/Services/Dns/Drivers/CloudflareDriver.php` | Cloudflare API v4 with a scoped API token. Zones are created in the configured account; Cloudflare assigns the NS. |
| `app/Services/Dns/Drivers/PowerDnsDriver.php` | PowerDNS Authoritative HTTP API on our own VPS (the DNS cluster behind ns1/ns2). Zones are Native, so database replication or a secondary server can serve them; the zone NS are the provider's nameservers. |
| `app/Services/Dns/NsLookup.php` | Live nameserver lookup (public DNS), cached for a few minutes. Swappable in tests. |
| `app/Services/Dns/RecordRules.php` | Validation and normalising for one DNS record, shared by the client and admin zone editors. |


### 4.8 Hosting automation (`app/Services/Provisioning`)
| File | What it does |
|---|---|
| `app/Services/Provisioning/Drivers/CpanelDriver.php` | cPanel & WHM through WHM API 1 (https://api.docs.cpanel.net/whm/introduction): GET https://host:2087/json-api/<function>?api.version=1 Authorization: whm <user>:<API token> or, when the server is set to root password … |
| `app/Services/Provisioning/Drivers/DirectAdminDriver.php` | DirectAdmin legacy CMD_API_* endpoints (https://docs.directadmin.com/developer/api/), HTTP basic auth with the admin/reseller username and a login key. Responses are url-encoded: error=0 means success, details in "tex… |
| `app/Services/Provisioning/Provisioner.php` | Runs the hosting lifecycle against the right control panel. A plan is automated when hosting_plans.server_module (cpanel / directadmin, or vps for a virtual machine through VpsManager) and server_package are set at /a… |
| `app/Services/Provisioning/ProvisioningException.php` | A control panel refused or failed an action. The message is safe to show staff (no credentials). |
| `app/Services/Provisioning/ServerDriver.php` | One control panel API. Implementations: Drivers\CpanelDriver (WHM API 1), Drivers\DirectAdminDriver. Every method throws ProvisioningException on failure; callers record the error on the service. |


### 4.9 VPS automation and control (`app/Services/Virtualization`)
| File | What it does |
|---|---|
| `app/Services/Virtualization/Drivers/HttpDriver.php` | Shared HTTP plumbing: base URL, TLS verification per node, timeouts and readable errors. |
| `app/Services/Virtualization/Drivers/ProxmoxDriver.php` | Proxmox VE API (https://host:8006/api2/json) with an API token: "Authorization: PVEAPIToken=user@realm!id=secret". services.vm_id is the VMID (or "node/vmid"); the node is found through /cluster/resources when not giv… |
| `app/Services/Virtualization/Drivers/SimulatorDriver.php` | A pretend panel for local demos and tests: power state, OS and password live in the cache and usage figures are generated. The client page labels it "Simulated". Never available in production (VpsManager refuses it). |
| `app/Services/Virtualization/Drivers/SolusVmDriver.php` | SolusVM 1 Admin API: POST https://host:5656/api/admin/command.php with id, key, action, vserverid, rdtype=json. Actions: vserver-boot, vserver-shutdown, vserver-reboot, vserver-status, vserver-infoall, vserver-info, v… |
| `app/Services/Virtualization/Drivers/VirtualizorDriver.php` | Virtualizor Admin API (https://host:4085/index.php?act=…&api=json&apikey=…&apipass=…), the panel most Indian KVM hosts run. VERIFY against your Virtualizor version before go-live: the act/action names below follow the… |
| `app/Services/Virtualization/VirtualizationException.php` | A virtualization panel refused or failed a call. The message is safe to show to staff, not to clients. |
| `app/Services/Virtualization/VncConsole.php` | A console session. With $url the browser opens an HTML5 (noVNC) console directly; otherwise the client gets the VNC host, port and one-time password for a desktop VNC viewer. |
| `app/Services/Virtualization/VpsCreated.php` | A machine a panel just created: its id (stored as services.vm_id) and the primary IP when the panel assigned one. |
| `app/Services/Virtualization/VpsDriverInterface.php` | One virtualization panel (Virtualizor, Proxmox VE, SolusVM). $vmId is the panel's own id for the machine as stored on services.vm_id. Every method throws VirtualizationException when the panel refuses or can't be reac… |
| `app/Services/Virtualization/VpsManager.php` | The one way the app talks to virtualization panels. Every client action is audited; a panel failure comes back as [false, message for the client] and the technical reason goes to the log and the audit trail. |
| `app/Services/Virtualization/VpsSpec.php` | What to build for a new VPS (or the new size for a resize). $package is the panel's own plan id / name / template for this node's driver (hosting_plans.server_package); the sizes come from the plan's resources and are… |
| `app/Services/Virtualization/VpsStatus.php` | One reading of a VM: power state, addresses and usage. Unknown figures stay null and the page shows a dash. |


### 4.10 Order alerts (Telegram + email) (`app/Services/Notify`)
| File | What it does |
|---|---|
| `app/Services/Notify/DomainTeamAlerts.php` | Tells the domain team about work on one domain: Telegram (the domain-team chat, else the team chat) and email to NotifySettings::domainEmails(). The bell in the admin area picks the same work up from the domain row (S… |
| `app/Services/Notify/NotifySettings.php` | Order-alert settings: saved in site_settings at /{admin path}/settings > Order alerts, config/notify.php as fallback. The Telegram bot token is stored encrypted and is write-only: it is never returned to a form or a p… |
| `app/Services/Notify/OrderAlerts.php` | Tells the team about orders: - a new order (placed) and its payment: Telegram to the team chat, email to sales, and to the domain team (email + optional domain chat) when the order has a domain; - a reminder every Not… |
| `app/Services/Notify/OverdueAlerts.php` | Tells billing staff about renewals that reached their due date unpaid (billing:process-overdue): one Telegram message to the team chat and one email to the sales + billing addresses per run. The bell in the admin area… |
| `app/Services/Notify/Telegram.php` | Telegram Bot API sender (sendMessage, parse_mode HTML). Never throws at the caller: a failure is logged and audited (with the token stripped) and the call returns false. With no token or no chat configured it does not… |


### 4.11 Support tickets (`app/Services/Support`)
| File | What it does |
|---|---|
| `app/Services/Support/TicketService.php` | Opens tickets and adds customer replies; emails the support desk so nothing waits unseen. |


### 4.12 Client area helpers (`app/Services/Client`)
| File | What it does |
|---|---|
| `app/Services/Client/Notifications.php` | The client-area bell: things that need the client's attention, worked out from their records on each page (nothing is stored). Each item: [tone, icon, text, url]; tone is one of good/warn/bad/info for the pill colours. |


### 4.13 Admin helpers (`app/Services/Admin`)
| File | What it does |
|---|---|
| `app/Services/Admin/StaffNotifications.php` | What needs a staff member's attention, filtered by permission (staff roles) (bell menu + sidebar badges in layouts/admin). Every alert links to a page that role can open. |


### 4.14 Two-factor and email codes (`app/Services/Auth`)
| File | What it does |
|---|---|
| `app/Services/Auth/EmailCode.php` | 6-digit email verification code, required before checkout (EnsureEmailVerified). The code is stored hashed, expires after 15 minutes, allows 5 tries, and a new one can be sent once a minute. |
| `app/Services/Auth/Totp.php` | RFC 6238 time-based one-time passwords (30 s, 6 digits, SHA-1): works with any authenticator app. |
| `app/Services/Auth/TwoFactor.php` | Two-factor sign-in for clients and staff: TOTP authenticator apps plus single-use recovery codes. |


### 4.15 Brand and themes (`app/Services/Brand`)
| File | What it does |
|---|---|
| `app/Services/Brand/BrandService.php` | White-label brand engine. Settings saved at /admin/settings (site_settings table) overlay the defaults in config/ambition.php at boot, so every view, email and GST invoice that reads config('ambition.*') follows them … |
| `app/Services/Brand/ThemeInstaller.php` | Installs a theme from a ZIP uploaded at /admin/themes into storage/app/themes/{slug}. |
| `app/Services/Brand/ThemeManager.php` | Plug-and-play frontend themes, like WHMCS /templates. |
| `app/Services/Brand/ThemeValidationException.php` | A theme ZIP failed validation; errors() lists every problem found. |


### 4.16 Visitor country (`app/Services/Geo`)
| File | What it does |
|---|---|
| `app/Services/Geo/CountryResolver.php` | Best-effort visitor country (ISO 3166-1 alpha-2) for the default currency on a first visit. |


### 4.17 WHMCS import (`app/Services/Whmcs`)
| File | What it does |
|---|---|
| `app/Services/Whmcs/WhmcsCrypt.php` | WHMCS's own reversible encryption (its encrypt() / decrypt() helpers), keyed by $cc_encryption_hash from the WHMCS configuration.php. WHMCS stores service passwords (tblhosting.password) this way. Used only by the imp… |
| `app/Services/Whmcs/WhmcsImporter.php` | Copies a WHMCS database into this app: clients (with their WHMCS password hashes and currency), servers, services, domains, invoices + items, payments and tickets + replies. |


### 4.18 Events, listeners, jobs, mail
| File | What it does |
|---|---|
| `app/Events/InvoicePaid.php` | Fired once, after an invoice is paid and its services/domains are marked active. Hook point for provisioning (cPanel/WHM, VPS, registrar) and receipt emails. |
| `app/Events/OrderPlaced.php` | Fired by BillingService::placeOrder() once the order and its first invoice are committed (paid or not). |
| `app/Listeners/ProvisionPaidInvoice.php` | Runs the automation for a paid invoice, on the queue (php artisan queue:work), after the payment commits: create hosting accounts, apply plan changes, unsuspend renewed services. Domains are bought by hand: register /… |
| `app/Listeners/SendOrderAlerts.php` | New order and order paid: Telegram to the team, email to sales (and the domain team for domain orders). Queued so checkout never waits on Telegram or SMTP; OrderAlerts sends each alert once. |
| `app/Jobs/RunWhmcsImport.php` | Runs an import started from /admin/migrate-whmcs on the queue worker, one at a time. |
| `app/Mail/DomainTeamAlert.php` | A task for the domain team (EPP code requested, automatic registration failed). Plain text, no EPP codes or credentials. Reply-To is the client when given. |
| `app/Mail/EmailVerificationCode.php` | The 6-digit code that verifies a new account's email address (App\Services\Auth\EmailCode). |
| `app/Mail/InquiryReceived.php` | Notifies the team of a new enquiry. Reply-To is the customer. |
| `app/Mail/InvoiceReminder.php` | Client emails for an unpaid invoice (App\Services\Billing\RenewalReminders, billing:process-overdue): raised the renewal invoice is ready (first reminder, sent with the invoice) reminder a reminder before the due date… |
| `app/Mail/OrderConfirmation.php` | To the client: an order staff placed for them (admin "Add new order", "Send order confirmation email"). No EPP codes. |
| `app/Mail/OrderReceived.php` | Tells sales (or the domain team) that an order came in or was paid. $summary is OrderAlerts::summary(): plain data, no EPP codes or passwords. Reply-To is the client. |
| `app/Mail/OverdueRenewalsAlert.php` | Staff email: renewals that reached their due date unpaid ($rows from App\Services\Notify\OverdueAlerts). |
| `app/Mail/TicketReplied.php` | Tells a client that support answered their ticket. Reply-To is the support desk. |
| `app/Mail/TicketUpdated.php` | Tells the support desk a client opened or replied to a ticket. Reply-To is the client. |
| `app/Mail/VpsReady.php` | Sent when a paid VPS has been built. It carries no password (CLAUDE.md: root passwords are shown only in the response to the POST that set them): the client opens the panel and uses "Reset root password", or reinstall… |


### 4.19 Support classes, enums, auth, providers
| File | What it does |
|---|---|
| `app/Support/Audit.php` | Writes the audit log. Never throws: an audit failure must not break the action being audited. |
| `app/Support/BillingSummary.php` | The WHMCS-style billing summary of a service or domain: registration date, first payment, recurring amount, billing cycle, next due date, payment method and status. Read by components/billing-summary (admin + client). |
| `app/Support/Icons.php` | Lucide icons (ISC licence), vendored as SVG child markup in resources/icons/lucide.php. Regenerate after using a new icon name: `npm run icons` (scans Blade views and config). |
| `app/Support/JsonLd.php` | Encodes a schema.org JSON-LD object for a <script type="application/ld+json"> tag. Views never write the "@context" key themselves: since Laravel 12.75 Blade compiles `@context` as a directive, even inside an echo, wh… |
| `app/Support/Permissions.php` | The staff permission catalogue (config/permissions.php): names, groups and the admin route => permission map. |
| `app/Support/Status.php` | One place that maps a record status to its label and light-theme pill class (CLAUDE.md §6 status pills). |
| `app/Support/WhmcsPassword.php` | Verifies a password against a hash imported from WHMCS (tblclients.password / tblusers.password): |
| `app/Enums/BillingCycle.php` | Billing cycles (monthly … triennially), months and labels. |
| `app/Auth/LegacyAwareUserProvider.php` | Eloquent provider that also accepts a client's old WHMCS password. Accounts imported by `whmcs:import` keep their WHMCS hash in users.legacy_password; on the first successful login it is replaced by a bcrypt hash of t… |
| `app/Providers/AppServiceProvider.php` | App boot: brand overlay, theme, gates for permissions, event listeners. |


## 5. Payments: where it stands

| Gateway | Currency | Status | To go live |
|---|---|---|---|
| Razorpay (UPI, RuPay, cards, net banking) | INR | Built + webhook verified in tests | Add live keys + webhook URL `/webhooks/razorpay`, one live ₹1 test |
| Stripe (cards) | USD, EUR | Built + webhook verified in tests | Add live keys + webhook URL `/webhooks/stripe`, one live test |
| Wallet (credit balance) | INR / USD / EUR | Done: staff top-up with transaction ID, pay checkout / invoices | — |
| Test gateway | any | Local / testing only, refused in production | Set `PAYMENTS_TEST_MODE=false` live |
| GST tax invoices | INR | CGST+SGST / IGST / 0% export, FY numbering, print / PDF | CA to confirm layout, set GSTIN |


## 6. Domain integration: where it stands

**Policy:** buying (register / transfer / renew) is manual: the domain team buys at the registrar, then presses *Mark active* or *Mark renewed* in Admin › Domains. Nameservers, DNS records, lock, EPP code and the daily sync go through the registrar API automatically. BigRock is fully manual (changes become staff tasks).

| Registrar | Module | Driver file | Status | Credentials to enter |
|---|---|---|---|---|
| BigRock | `bigrock` | — | Manual (no API) | panel_url |
| ConnectReseller | `connectreseller` | `ConnectResellerDriver.php` | Experimental: test on a live account first | api_key, client_id |
| Cosmotown | `cosmotown` | `CosmotownDriver.php` | Experimental: test on a live account first | api_key, base_url |
| Namecheap | `namecheap` | `NamecheapDriver.php` | Experimental: test on a live account first | api_user, api_key, username, client_ip |
| Spaceship | `spaceship` | `SpaceshipDriver.php` | Built from official docs, mock-tested | api_key, api_secret |
| Name.com | `namecom` | `NameComDriver.php` | Built from official docs, mock-tested | username, api_token |
| GoDaddy | `godaddy` | `GoDaddyDriver.php` | Built from official docs, mock-tested | api_key, api_secret, api_token, shopper_id |
| Cloudflare Registrar | `cloudflare` | `CloudflareRegistrarDriver.php` | Experimental: test on a live account first | account_id, api_token |
| Wix | `wix` | `WixDriver.php` | Experimental: test on a live account first | account_id, api_key |
| Dynadot | `dynadot` | `DynadotDriver.php` | Built from official docs, mock-tested | api_key |
| Porkbun | `porkbun` | `PorkbunDriver.php` | Built from official docs, mock-tested | api_key, secret_api_key |
| NameSilo | `namesilo` | `NameSiloDriver.php` | Experimental: test on a live account first | api_key |
| Epik | `epik` | `EpikDriver.php` | Built from official docs, mock-tested | api_key |
| NameBright | `namebright` | `NameBrightDriver.php` | Built from official docs, mock-tested | client_id, client_secret |
| Vebonix (LogicBoxes) | `vebonix` | `VebonixDriver.php` | Experimental: test on a live account first | auth_userid, api_key |
| Sav.com | `sav` | `SavDriver.php` | Experimental: test on a live account first | api_key |


## 7. Frontend (Blade views, CSS, JS)

Tailwind CSS v4 (`resources/css/app.css`), vanilla JS modules (`resources/js`), Blade views and components. Light "Daylight & Cobalt" design. A full redesign using shadcn/ui patterns is the next task.

### Home and top-level pages (1)
| View | Notes |
|---|---|
| `home.blade.php` | Home |


### Admin portal (45)
| View | Notes |
|---|---|
| `admin/audit.blade.php` | Admin › audit |
| `admin/clients/index.blade.php` | Admin › clients › list |
| `admin/clients/show.blade.php` | Admin › clients › detail page |
| `admin/coupons/form.blade.php` | Admin › coupons › create / edit form |
| `admin/coupons/index.blade.php` | Admin › coupons › list |
| `admin/dashboard.blade.php` | Admin › dashboard |
| `admin/dns/index.blade.php` | Admin › dns › list |
| `admin/dns/provider-form.blade.php` | Admin › dns › provider form |
| `admin/dns/providers.blade.php` | Admin › dns › providers |
| `admin/dns/show.blade.php` | Admin › dns › detail page |
| `admin/domains.blade.php` | Admin › domains |
| `admin/invoices/index.blade.php` | Admin › invoices › list |
| `admin/invoices/show.blade.php` | Admin › invoices › detail page |
| `admin/login.blade.php` | Staff sign-in on the admin path (config admin.path, changeable at Admin > Brand > Admin URL). Standalone page: no marketing header or footer. Clients cannot sign in here (LoginController::adminStore). |
| `admin/migrate-run.blade.php` | Admin › migrate run |
| `admin/migrate.blade.php` | Admin › migrate |
| `admin/orders/create.blade.php` | Admin › orders › create page |
| `admin/orders/index.blade.php` | Admin › orders › list |
| `admin/orders/show.blade.php` | Admin › orders › detail page |
| `admin/partials/audit-table.blade.php` | Admin › partials › audit table |
| `admin/partials/awaiting-activation.blade.php` | Paid orders with a service or domain not active yet (OrderAlerts::awaiting()). Telegram reminds about these too. |
| `admin/partials/order-alerts.blade.php` | Order alerts: Telegram + team emails for new orders, reminders for paid orders not active yet. The bot token is write-only. |
| `admin/partials/pager.blade.php` | Light pagination for admin lists: $items->links('admin.partials.pager') |
| `admin/partials/period-switch.blade.php` | Period links for the sales report (plain GET links, no JS). $period: active key; $route: route name; $anchor: optional fragment. |
| `admin/partials/sales-table.blade.php` | One currency's plan-wise sales. $code: currency; $data: SalesReport::sales()[$code]; $limit: rows to show (null = all); $periodLabel: caption text. Amounts are the taxable value (before GST); currencies are never mixed. |
| `admin/partials/search.blade.php` | GET filter bar. $filters: [name => [label, options]] selects; $q: search text. |
| `admin/partials/status-report.blade.php` | Status report (SalesReport::status()): active clients and services, near renewal, suspended. Links need services.view. |
| `admin/partials/theme-preview-bar.blade.php` | Injected after <body> by ApplyTheme while a staff member previews a theme. Lives under admin/, which themes cannot override. |
| `admin/pricing.blade.php` | Admin › pricing |
| `admin/registrars.blade.php` | Admin › registrars |
| `admin/reports/sales.blade.php` | Admin › reports › sales |
| `admin/servers/form.blade.php` | Admin › servers › create / edit form |
| `admin/servers/index.blade.php` | Admin › servers › list |
| `admin/services-show.blade.php` | Admin › services show |
| `admin/services.blade.php` | Admin › services |
| `admin/settings.blade.php` | Admin › settings |
| `admin/staff/index.blade.php` | Admin › staff › list |
| `admin/staff/role-form.blade.php` | Admin › staff › role form |
| `admin/staff/roles.blade.php` | Admin › staff › roles |
| `admin/themes.blade.php` | Admin › themes |
| `admin/tickets/index.blade.php` | Admin › tickets › list |
| `admin/tickets/show.blade.php` | Admin › tickets › detail page |
| `admin/vps-nodes/form.blade.php` | Admin › vps nodes › create / edit form |
| `admin/vps-nodes/index.blade.php` | Admin › vps nodes › list |
| `admin/wallet/index.blade.php` | Admin › wallet › list |


### Sign-in, sign-up, 2FA, password reset (6)
| View | Notes |
|---|---|
| `auth/forgot-password.blade.php` | Auth › forgot password |
| `auth/login.blade.php` | Auth › login |
| `auth/register.blade.php` | Auth › register |
| `auth/reset-password.blade.php` | Auth › reset password |
| `auth/two-factor.blade.php` | Auth › two factor |
| `auth/verify-email.blade.php` | Auth › verify email |


### Payment gateway pages (2)
| View | Notes |
|---|---|
| `billing/pay-razorpay.blade.php` | Razorpay Standard Checkout: the modal opens automatically; its handler posts the signed result to the callback form. |
| `billing/pay-test.blade.php` | Billing › pay test |


### Cart (1)
| View | Notes |
|---|---|
| `cart/index.blade.php` | Session cart: items (65%) + sticky order summary (35%). Every amount comes from Cart::summary() (PricingService); the promo code and billing period are re-validated on the server. Checkout needs an account. |


### Checkout steps (2)
| View | Notes |
|---|---|
| `checkout/address.blade.php` | Checkout › address |
| `checkout/index.blade.php` | Checkout › list |


### Shared UI components (26)
| View | Notes |
|---|---|
| `components/add-to-cart.blade.php` | Components › add to cart |
| `components/billing-summary.blade.php` | WHMCS-style billing summary of a service or domain (App\Support\BillingSummary): admin service / domain screens and the client area. |
| `components/checkout-steps.blade.php` | Components › checkout steps |
| `components/copy.blade.php` | A value with a click-to-copy button (the button appears once JS runs; the text is always selectable). |
| `components/currency-switcher.blade.php` | Components › currency switcher |
| `components/cycle-toggle.blade.php` | Components › cycle toggle |
| `components/domain-search.blade.php` | Components › domain search |
| `components/faq.blade.php` | Components › faq |
| `components/flash.blade.php` | Session messages after a form post: green success, red error. |
| `components/logo.blade.php` | Brand mark (white-label). With a logo URL in /admin/settings it shows that image; otherwise the built-in mark plus the brand name, with a CamelCase last word ("AmbitionHost" -> "Host") in cobalt. |
| `components/lucide.blade.php` | Lucide icon: <x-lucide name="server" class="size-5 text-cobalt" />. Decorative unless a label is given. |
| `components/modal.blade.php` | Modal dialog on the native popover API (opens and closes without JS, Esc and light-dismiss built in). Open it with <button type="button" popovertarget="{{ $id }}">. Light theme: white card on a frosted pale backdrop. |
| `components/money.blade.php` | An amount in a fixed currency (invoices, services): 2 decimals, tabular. Never a hardcoded symbol. |
| `components/page-hero.blade.php` | Components › page hero |
| `components/payment-badges.blade.php` | Components › payment badges |
| `components/plan-card.blade.php` | Components › plan card |
| `components/price.blade.php` | Components › price |
| `components/pricing-boot.blade.php` | Hands the currency config to resources/js/currency.js. Include once, in <head>. |
| `components/rating-badge.blade.php` | Public review rating badge. Renders ONLY when a real aggregate score and a link to its source are configured (AMBITION_RATING_SCORE / _COUNT / _SOURCE / _URL), so we never show an invented rating. |
| `components/reviews.blade.php` | Customer reviews: real, permissioned reviews only (config('ambition.reviews.items')). Hidden when empty. |
| `components/status-indicator.blade.php` | Components › status indicator |
| `components/status.blade.php` | Components › status |
| `components/tax-note.blade.php` | Shows each currency's tax label (e.g. "+18% GST" for INR) only while that currency is active. |
| `components/tld-price.blade.php` | Components › tld price |
| `components/tld-ticker.blade.php` | Live TLD price ticker. Prices come from PricingService and follow the currency switcher. Each item is a button that fills the domain search named by `for` and runs it (resources/js/ui.js). Scrolls continuously; pauses… |
| `components/wallet-option.blade.php` | "Pay from wallet" radio for checkout and invoice pages. Disabled (with a link to add funds) when the balance is short. |


### Components: art (9)
| View | Notes |
|---|---|
| `components/art/datacenter.blade.php` | Sky-tinted "Indian data center" band: server rack + network topology illustrations, facility facts (config('ambition.home.datacenter')) and the software stack as chips. |
| `components/art/empty-cart.blade.php` | Light illustration for the empty cart: a shopping bag with a server and a globe waiting to go in. |
| `components/art/inbox.blade.php` | Webmail inbox preview for the email page (light), with authentication checks. Example messages. |
| `components/art/iops-chart.blade.php` | 4K random-read IOPS by storage type: one series, three bars, NVMe highlighted in the cobalt-to-indigo brand gradient, others neutral slate. Typical single-drive figures from enterprise drive spec sheets; it is NOT a p… |
| `components/art/lscache-panel.blade.php` | Interactive LiteSpeed Cache plugin preview (light). Each optimisation is a real checkbox feeding the same speed model as the hero (resources/js/ui.js). Illustrative figures, labelled on the card. |
| `components/art/network-topology.blade.php` | Network topology: the brand data center linked to Indian metros and upstream networks. Metro positions are a loose geographic arrangement, deliberately NOT a map outline. Packet flow is a CSS dash animation (stopped b… |
| `components/art/panel-showcase.blade.php` | "Migration & control panel" showcase: accessible tabs (resources/js/ui.js) with a mock UI per tab. Tab titles/descriptions: config('ambition.home.showcase'). Mock UIs use example data and say so. Without JS every pane… |
| `components/art/server-rack.blade.php` | Decorative server rack (SVG), light: white-to-sky panels with sky borders, cobalt/indigo/emerald LEDs and meters. Hex values mirror the palette tokens (paper, cloud, cloud-deep, line, line-sky, line-strong, cobalt, in… |
| `components/art/speed-visualizer.blade.php` | Interactive "server stack & speed" card (light glass). Each layer is a real checkbox; switching it off adds back the time it saves. Figures are an ILLUSTRATIVE model from config('ambition.home.speed'), and the card sa… |


### Components: dns (3)
| View | Notes |
|---|---|
| `components/dns/nameservers.blade.php` | Nameservers the domain must use, with copy buttons and the live lookup result (DnsManager::nameserverStatus). |
| `components/dns/record-form.blade.php` | Add / edit one DNS record in a modal (included by zone-editor). |
| `components/dns/zone-editor.blade.php` | DNS zone editor (client and admin). Records list with type filter + search, add / edit in modal dialogs (native popover, no JS needed), type-aware hints, Cloudflare proxy toggle, export. routes: route-name prefix with… |


### Components: form (2)
| View | Notes |
|---|---|
| `components/form/billing-fields.blade.php` | Name, contact and billing address, as a GST invoice needs them (BillingDetailsRequest validates). Indian addresses choose a GST state; elsewhere a free-text region. ui.js shows the right one ([data-country]). |
| `components/form/field.blade.php` | Labelled input with its validation error. Extra attributes go on the <input>. |


### Components: home (1)
| View | Notes |
|---|---|
| `components/home/hero.blade.php` | Homepage hero. A component so a theme can replace just the hero (resources/themes/{slug}/views/components/home/hero.blade.php) and keep the rest of the homepage. Data: PricingService (cheapest plan, free-domain offer)… |


### Components: icon (3)
| View | Notes |
|---|---|
| `components/icon/check.blade.php` | Components › icon › check |
| `components/icon/chevron.blade.php` | Components › icon › chevron |
| `components/icon/cross.blade.php` | Components › icon › cross |


### Components: product (11)
| View | Notes |
|---|---|
| `components/product/architecture.blade.php` | Layered infrastructure stack, top (what visitors touch) to bottom (hardware), with the server rack illustration. Sky-tinted band. layers: [[name, detail, lucide icon?], ...] |
| `components/product/compare.blade.php` | Full technical comparison matrix for a pricing group: 1. headline specs (plan `specs`), 2. server resources (plan `resources`), 3. feature rows (config 'compare'). All values come from PricingService; prices in the he… |
| `components/product/cross-sell.blade.php` | "Complete your setup": cards for other products with a live "from" price. items: product group keys (config ambition_pricing groups) and/or 'domains' / 'transfer'. |
| `components/product/faq-section.blade.php` | Components › product › faq section |
| `components/product/hero-cta.blade.php` | "See plans" button + live "from" price for a group. |
| `components/product/plans.blade.php` | Plan cards for one pricing group, with billing-cycle toggle. Everything priced through PricingService. |
| `components/product/schema.blade.php` | Schema.org Product + AggregateOffer for a pricing group, priced from PricingService in the default currency. |
| `components/product/steps.blade.php` | A real sequence (migration, staging, transfer), so numbered markers are meaningful here. steps: [[title, detail, lucide icon?], ...] |
| `components/product/use-cases.blade.php` | "Made for what you're building": items [[icon, title, text], ...] from config('ambition.products.{key}.use_cases'). |
| `components/product/vps-card.blade.php` | One VPS plan card (live ambitionhost.in layout: region + storage chips, name, monthly price, specs, order). |
| `components/product/why-us.blade.php` | "Why choose {brand}" cards. set = a key of config('ambition.why_us') (hosting, domains, vps, managed, email). stats: show the trust strip (uptime, support, data center) from config('ambition.trust'). |


### Components: ticket (2)
| View | Notes |
|---|---|
| `components/ticket/attachments-input.blade.php` | File picker for ticket attachments (validated by TicketService::attachmentRules()). |
| `components/ticket/attachments.blade.php` | Files on a ticket message. $route: dashboard.tickets.attachment (client) or admin.tickets.attachment (staff). |


### Components: vps (1)
| View | Notes |
|---|---|
| `components/vps/panel.blade.php` | The live VPS control panel (status, power, telemetry, console, root password, OS reinstall), shared by the client page (dashboard/vps/show) and the staff screen (admin/services/show). $routes names the endpoints: ['st… |


### Client area (17)
| View | Notes |
|---|---|
| `dashboard/account.blade.php` | Dashboard › account |
| `dashboard/domains/index.blade.php` | Dashboard › domains › list |
| `dashboard/domains/show.blade.php` | Dashboard › domains › detail page |
| `dashboard/index.blade.php` | Dashboard › list |
| `dashboard/invoices/index.blade.php` | Dashboard › invoices › list |
| `dashboard/invoices/show.blade.php` | GST invoice. Unpaid: "Proforma invoice" (no tax invoice number yet). Paid: "Tax invoice" with the sequential financial-year number, when we have a GSTIN; without one it is titled "Invoice". Print / Save as PDF uses th… |
| `dashboard/order.blade.php` | Dashboard › order |
| `dashboard/search.blade.php` | Dashboard › search |
| `dashboard/security.blade.php` | Dashboard › security |
| `dashboard/services/index.blade.php` | Dashboard › services › list |
| `dashboard/services/show.blade.php` | Dashboard › services › detail page |
| `dashboard/tickets/create.blade.php` | Dashboard › tickets › create page |
| `dashboard/tickets/index.blade.php` | Dashboard › tickets › list |
| `dashboard/tickets/show.blade.php` | Dashboard › tickets › detail page |
| `dashboard/vps/index.blade.php` | Dashboard › vps › list |
| `dashboard/vps/show.blade.php` | Dashboard › vps › detail page |
| `dashboard/wallet.blade.php` | Dashboard › wallet |


### Hosting product pages (7)
| View | Notes |
|---|---|
| `hosting/agent-vps.blade.php` | AI Agent VPS (/agent-hosting): self-managed VPS plans for AI agent and workflow tools. Copy: config('ambition.products.agent'), prices: PricingService (group "agent"). The tools are independent open-source projects, l… |
| `hosting/cloud.blade.php` | Hosting › cloud |
| `hosting/managed-vps.blade.php` | Hosting › managed vps |
| `hosting/shared.blade.php` | Hosting › shared |
| `hosting/unlimited.blade.php` | Hosting › unlimited |
| `hosting/vps.blade.php` | Hosting › vps |
| `hosting/wordpress.blade.php` | Hosting › wordpress |


### GST invoice document (2)
| View | Notes |
|---|---|
| `invoices/document.blade.php` | The GST invoice document (client area and /admin). Needs $invoice. |
| `invoices/mass-pay.blade.php` | A combined "Pay all" payment. Not a tax document: each invoice it pays keeps its own GST invoice and number. Needs $invoice and $linkRoute. |


### Page layouts (header, footer, shells) (6)
| View | Notes |
|---|---|
| `layouts/admin.blade.php` | Admin panel shell (standalone, no marketing header): grouped sidebar (drawer below lg), top bar with client search, notifications and the staff menu, toasts for session messages. Child views: @extends('layouts.admin',… |
| `layouts/app.blade.php` | Master layout: sticky glass mega-menu header + enterprise footer. RULE (zero broken links): every href is route('...') for a route that exists in routes/web.php. Menu content is built from PricingService groups + conf… |
| `layouts/client.blade.php` | Client portal shell: fixed left sidebar + top bar (global search, currency, cart, notifications, "Order new service"). Child views: @extends('layouts.client', ['title' => '…']) and @section('client'). Private: noindex… |
| `layouts/document.blade.php` | Long-form text pages (legal, about). Set $title, $intro, $updated and fill section('document'). |
| `layouts/partials/head.blade.php` | <head> contents shared by the site, client and admin layouts: SEO meta, Organization JSON-LD, pricing boot, theme assets. |
| `layouts/partials/menu-panels.blade.php` | Product mega-menu panels for the given $keys (hosting, cloud, security). Data from the layout: $menu, $productLink, $icons. |


### Legal pages (4)
| View | Notes |
|---|---|
| `legal/aup.blade.php` | DRAFT: have a lawyer review before launch. |
| `legal/privacy.blade.php` | DRAFT: have a lawyer review before launch (DPDP Act 2023). |
| `legal/refund.blade.php` | DRAFT: confirm the business policy (30-day window, exclusions) before launch. |
| `legal/terms.blade.php` | DRAFT: have a lawyer review before launch. |


### Email templates (10)
| View | Notes |
|---|---|
| `mail/domain-team-alert.blade.php` | Mail › domain team alert |
| `mail/email-verification-code.blade.php` | Mail › email verification code |
| `mail/inquiry-received.blade.php` | Mail › inquiry received |
| `mail/invoice-reminder.blade.php` | Mail › invoice reminder |
| `mail/order-confirmation.blade.php` | Mail › order confirmation |
| `mail/order-received.blade.php` | Mail › order received |
| `mail/overdue-renewals-alert.blade.php` | Mail › overdue renewals alert |
| `mail/ticket-replied.blade.php` | Mail › ticket replied |
| `mail/ticket-updated.blade.php` | Mail › ticket updated |
| `mail/vps-ready.blade.php` | Mail › vps ready |


### Company and domain pages (8)
| View | Notes |
|---|---|
| `pages/about.blade.php` | Pages › about |
| `pages/ai-hosting.blade.php` | Pages › ai hosting |
| `pages/contact.blade.php` | Pages › contact |
| `pages/domain-transfer.blade.php` | Pages › domain transfer |
| `pages/domains.blade.php` | Pages › domains |
| `pages/offers.blade.php` | Pages › offers |
| `pages/sales.blade.php` | Pages › sales |
| `pages/status.blade.php` | Pages › status |


### Email / workspace product pages (2)
| View | Notes |
|---|---|
| `products/email.blade.php` | Products › email |
| `products/workspace.blade.php` | Products › workspace |


### seo (1)
| View | Notes |
|---|---|
| `seo/sitemap.blade.php` | Seo › sitemap |


### Themes (`resources/themes`)
| Override view |
|---|
| `cloud-pro/views/components/home/hero.blade.php` |
| `cloud-pro/views/components/page-hero.blade.php` |
| `cloud-pro/views/components/plan-card.blade.php` |


### JavaScript and CSS
| File |
|---|
| `resources/js/app.js` |
| `resources/js/currency.js` |
| `resources/js/domain-search.js` |
| `resources/js/menu.js` |
| `resources/js/ui.js` |
| `resources/css/app.css` |


## 8. Scheduled jobs and commands
| File | What it does |
|---|---|
| `app/Console/Commands/AdminUser.php` | Creates a staff account or changes a user's role (the first administrator is made here). |
| `app/Console/Commands/Concerns/RecordsHeartbeat.php` | Wraps a scheduled command so /admin can show when it last ran and whether it worked (cron health). |
| `app/Console/Commands/GenerateRenewals.php` | Raises renewal invoices (proforma: no tax invoice number until paid) billing.renewal_invoice_days (10) before a service's next due date or an auto-renewing domain's expiry, due ON that date, one invoice per item, neve… |
| `app/Console/Commands/ProcessOverdue.php` | Overdue automation, run daily (days counted after the invoice's due date, config billing.automation): - renewal invoices, from suspend_after_days (0 = on the due date): services on it are suspended (the hosting accoun… |
| `app/Console/Commands/RemindPendingOrders.php` | Telegram reminder for every PAID order that still has a service or domain not active (pending, failed setup, VPS not linked, domain waiting for the domain team), at most once per reminder interval (admin settings, def… |
| `app/Console/Commands/SendInvoiceReminders.php` | Daily: emails clients about unpaid renewal invoices billing.reminder_days (10, 5, 3) before the due date. Idempotent (each stage once per invoice) and catches up with the latest due reminder only. See App\Services\Bil… |
| `app/Console/Commands/SyncDomains.php` | Pulls expiry date, lock and nameservers from the registrar for every live domain on a connected registrar. |
| `app/Console/Commands/ThemeUse.php` | Lists themes or activates one from the shell (recovery if a theme breaks the site): php artisan theme:use default |
| `app/Console/Commands/WhmcsImport.php` | php artisan whmcs:import [--chunk=500] [--dry-run] [--only=clients,services] [--products] |


Production cron: `* * * * * php artisan schedule:run` (runs renewals, overdue, domain sync, order reminders every 5 min, queue worker).

## 9. Configuration files
| File |
|---|
| `config/admin.php` |
| `config/ambition.php` |
| `config/ambition_pricing.php` |
| `config/app.php` |
| `config/auth.php` |
| `config/billing.php` |
| `config/cache.php` |
| `config/countries.php` |
| `config/database.php` |
| `config/dial_codes.php` |
| `config/dns.php` |
| `config/filesystems.php` |
| `config/logging.php` |
| `config/mail.php` |
| `config/notify.php` |
| `config/permissions.php` |
| `config/queue.php` |
| `config/registrars.php` |
| `config/services.php` |
| `config/session.php` |
| `config/virtualization.php` |
| `config/whmcs.php` |


## 10. Automated tests (283)
| Test file | Tests |
|---|---|
| `tests/Feature/Admin/AdminLoginTest.php` | 5 |
| `tests/Feature/Admin/AdminTest.php` | 9 |
| `tests/Feature/Admin/ClientIdentityTest.php` | 6 |
| `tests/Feature/Admin/OrdersTest.php` | 15 |
| `tests/Feature/Admin/SalesReportTest.php` | 3 |
| `tests/Feature/Admin/StaffRolesTest.php` | 9 |
| `tests/Feature/Admin/ThemeTest.php` | 8 |
| `tests/Feature/Admin/WhmcsImportTest.php` | 9 |
| `tests/Feature/AgentVpsTest.php` | 6 |
| `tests/Feature/Automation/AutomationTest.php` | 8 |
| `tests/Feature/Automation/DomainBlueprintTest.php` | 8 |
| `tests/Feature/Automation/OrderAlertsTest.php` | 9 |
| `tests/Feature/Automation/RegistrarDriversBatchATest.php` | 16 |
| `tests/Feature/Automation/RegistrarDriversBatchBTest.php` | 17 |
| `tests/Feature/Automation/RegistrarPolicyTest.php` | 8 |
| `tests/Feature/Automation/ServerAuthTest.php` | 4 |
| `tests/Feature/Billing/AuthTest.php` | 5 |
| `tests/Feature/Billing/BillingBlueprintTest.php` | 7 |
| `tests/Feature/Billing/CartCouponTest.php` | 11 |
| `tests/Feature/Billing/CheckoutTest.php` | 9 |
| `tests/Feature/Billing/ClientAreaTest.php` | 8 |
| `tests/Feature/Billing/ClientPortalTest.php` | 6 |
| `tests/Feature/Billing/PaymentGatewayTest.php` | 5 |
| `tests/Feature/Billing/RecurringAmountTest.php` | 3 |
| `tests/Feature/Billing/WalletTest.php` | 5 |
| `tests/Feature/CatalogueTest.php` | 6 |
| `tests/Feature/CurrencyAndCartTest.php` | 7 |
| `tests/Feature/CurrencyTest.php` | 9 |
| `tests/Feature/Dns/DnsManagerTest.php` | 6 |
| `tests/Feature/JsonLdTest.php` | 1 |
| `tests/Feature/LightThemeTest.php` | 4 |
| `tests/Feature/OverhaulTest.php` | 6 |
| `tests/Feature/PagesAndAuthTest.php` | 4 |
| `tests/Feature/PhaseThreeTest.php` | 8 |
| `tests/Feature/PricingServiceTest.php` | 5 |
| `tests/Feature/RouteAuditTest.php` | 1 |
| `tests/Feature/Security/LoginSecurityTest.php` | 5 |
| `tests/Feature/Vps/VpsControlTest.php` | 9 |
| `tests/Feature/Vps/VpsProvisioningTest.php` | 10 |
| `tests/Feature/WhiteLabelTest.php` | 3 |


## 11. What is left

| # | Task | Who / when |
|---|---|---|
| 1 | UI redesign of admin, client area and public site with shadcn/ui patterns (shadcn MCP in `.mcp.json`) | Next |
| 2 | Go-live setup: payment keys, registrar keys + IP whitelists, Telegram bot, WHM server, VPS nodes, SMTP | Owner |
| 3 | Live tests of each registrar, WHM and VPS panel on real accounts | Owner + dev |
| 4 | Orders module (list, accept, cancel, fraud), client activity log, per-TLD registrar choice | Planned |
| 5 | Product add-ons / configurable options, credit notes, refunds, quotes | Planned |
| 6 | Reports, email template editor, knowledgebase, announcements | Planned |
| 7 | Headless API + PHP SDK, installer, licence (to sell to other WHMCS companies) | Planned |

