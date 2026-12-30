# AmbitionHost Platform: Work Status Report

30 December 2026 · branch `main` · GitHub `ambitionteams/replace_fonted`

This report lists every part of the project, how far it has reached, and every file with one line on what it does. It is generated from the code (`notes/build-status-report.php`), so the file lists are complete. For requirements and open questions see `notes/SRS.md`.

## 1. Summary

| Item | Count |
|---|---|
| PHP files in `app/` | 347 |
| Blade views (`resources/views`) | 321 |
| Theme override views (`resources/themes`) | 3 |
| Database migrations | 69 |
| Routes (web + webhooks + admin + client) | 453 |
| Automated tests | 638 tests in 103 files |


No percentages: a percentage is a guess. Each area says what was proven here, and what only the live site can prove.

| Area | Proven here | Only the live site can prove |
|---|---|---|
| Database | Automated tests on SQLite and on MariaDB | Backup before each migrate |
| Pricing and catalogue | Automated tests: terms, currencies, no tax text on public pages | Owner reads the prices once |
| Public website | Every internal link opened; pages at 1366 and 360 px | — |
| Cart, checkout, orders | Automated tests: payment, Accept, Active; coupons; one cart = one order | One real order of each kind |
| Payments: USDT | Automated tests, and a real payment by the owner | A small TRC20 payment |
| Payments: Razorpay, Stripe, Dodo | Automated tests with signed webhooks | One small real payment on each gateway in use |
| Invoices, wallet, refunds | Automated tests; partly paid and double payments covered | CA confirms the GST display |
| Hosting set-up, suspend, unsuspend | Automated tests against a fake WHM | One or two real accounts first |
| Domains and registrars | Automated tests with recorded answers | One nameserver change per registrar in use |
| VPS panels | Automated tests with recorded answers | One real server per panel in use |
| Client area, admin, staff roles | Automated tests: another client gets 404, missing permission 403 | — |
| Login security | Automated tests: captcha, two-step, sessions end after a password change | — |
| WHMCS import and closing | Automated tests with a made-up WHMCS database | Full sync and `whmcs:verify` on the live data, then the steps in `WHMCS-MIGRATION.md` 9 |
| AI assistants (MCP) | Automated tests | Switched off for now (owner) |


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
| `2026_12_16_000001_add_performance_indexes.php` | domains (changed), services (changed), invoices (changed), orders (changed), tickets (changed), cron_runs (changed), audit_logs (changed) |
| `2026_12_16_000002_add_agency_plans.php` | data change |
| `2026_12_16_000003_add_agent_vps_plans.php` | data change |
| `2026_12_16_000004_remove_retired_plans.php` | data change |
| `2026_12_17_000001_create_email_logs_and_templates_tables.php` | email_logs (new), email_templates (new) |
| `2026_12_17_000002_create_credit_notes_and_quotes_tables.php` | credit_notes (new), quotes (new) |
| `2026_12_18_000001_add_email_two_factor_and_service_transfers.php` | users (changed), service_transfers (new) |
| `2026_12_18_000002_add_admin_review_to_service_transfers.php` | service_transfers (changed) |
| `2026_12_19_000001_add_email_provider_fields_to_services.php` | services (changed) |
| `2026_12_19_000002_add_ticket_and_client_list_indexes.php` | tickets (changed), users (changed) |
| `2026_12_19_000003_add_welcome_sent_at_to_users.php` | users (changed) |
| `2026_12_20_000001_add_host_key_to_dns_providers.php` | dns_providers (changed) |
| `2026_12_20_000002_add_registrar_to_tlds_and_server_to_plans.php` | domain_tlds (changed), hosting_plans (changed) |
| `2026_12_21_000001_add_resource_limits_to_vps_nodes.php` | vps_nodes (changed) |
| `2026_12_21_000002_add_account_stats_to_servers.php` | servers (changed) |
| `2026_12_21_000003_add_nameservers_checked_at_to_servers.php` | servers (changed) |
| `2026_12_21_000004_retire_ai_hosting_plans.php` | data change |
| `2026_12_21_000005_create_whmcs_client_aliases_table.php` | whmcs_client_aliases (new) |
| `2026_12_21_000006_add_risk_and_winback_columns.php` | orders (changed), promo_codes (changed) |
| `2026_12_21_000007_add_legacy_whmcs_order_id_to_orders.php` | orders (changed) |
| `2026_12_21_000008_add_live_nameserver_check_to_domains.php` | domains (changed) |
| `2026_12_21_000009_add_guest_fields_to_tickets.php` | tickets (changed) |
| `2026_12_21_000010_add_registrar_mapping_to_domains.php` | domains (changed) |
| `2026_12_21_000011_allow_many_accounts_per_registrar.php` | registrars (changed) |
| `2026_12_22_000001_create_mcp_tables.php` | mcp_clients (new), mcp_tokens (new), mcp_auth_codes (new) |
| `2026_12_22_000002_add_scopes_to_mcp_tokens.php` | mcp_tokens (changed), mcp_auth_codes (changed) |
| `2026_12_23_000001_sync_live_catalogue_2026_12_19.php` | data change |
| `2026_12_23_000002_add_ns_request_to_domains.php` | domains (changed) |
| `2026_12_23_000003_add_sale_years_to_domain_tlds.php` | domain_tlds (changed) |
| `2026_12_23_000004_move_contact_emails_to_ambitionhost_com.php` | data change |
| `2026_12_25_000001_remove_gst_from_wallet_paid_invoices.php` | data change |
| `2026_12_25_000002_create_usdt_payments.php` | usdt_payments (new), usdt_transfers (new) |
| `2026_12_25_000003_invoice_wallet_top_ups.php` | data change |
| `2026_12_28_000001_create_expiry_reminders.php` | expiry_reminders (new) |
| `2026_12_28_000002_add_client_id_to_audit_logs.php` | audit_logs (changed) |
| `2026_12_30_000001_correct_usd_and_eur_rates.php` | data change |
| `2026_12_30_000002_follow_the_dollar_rate.php` | data change |
| `2026_12_30_000003_invoice_notes_and_line_periods.php` | invoices (changed) |
| `2026_12_30_000004_keep_the_dates_as_saved.php` | data change |
| `2026_12_30_000005_widen_short_columns.php` | invoices (changed), services (changed) |


### 2.2 Models (`app/Models`)
| File | What it does |
|---|---|
| `app/Models/AuditLog.php` | Append-only record of security and admin actions (App\Support\Audit::log). Secrets never go in meta. |
| `app/Models/Concerns/FlushesPricingCache.php` | Any change to a pricing model invalidates the compiled catalogue, so the Admin Pricing Manager's edits show on the site immediately. |
| `app/Models/CreditNote.php` | Sequential FY GST Credit Note issued against a paid invoice when refunding to wallet or gateway/bank. |
| `app/Models/CronRun.php` | Heartbeat of a scheduled billing/automation command (shown on the admin dashboard). |
| `app/Models/Currency.php` | Currency (INR / USD / EUR): symbol, decimals, exchange rate, default flag. |
| `app/Models/DnsProvider.php` | Where DNS zones are hosted: the zone editor of a WHM / cPanel server, a small VPS of ours reached with its root login (BIND), the Cloudflare API, or a PowerDNS server API. The secret is encrypted at rest and write-onl… |
| `app/Models/DnsRecord.php` | One DNS record of a domain (type, name, content, TTL, priority, proxied, remote id). |
| `app/Models/Domain.php` | A domain registered or transferred through us. EPP code is encrypted at rest and never put in page HTML unasked. |
| `app/Models/DomainTld.php` | A TLD we sell (.com, .in …) with its registrar settings. |
| `app/Models/DomainTldPrice.php` | Register / renew / transfer price of a TLD per currency. |
| `app/Models/EmailLog.php` | Every outgoing email logged for WHMCS-style client Email History & Resend (sensitive OTP/password values redacted). |
| `app/Models/EmailTemplate.php` | Admin-customized override of a built-in email template (managed at /{admin}/email-templates). |
| `app/Models/ExpiryReminder.php` | One expiry email that went out (App\Services\Billing\ExpiryReminders). |
| `app/Models/HostingPlan.php` | A hosting / VPS plan: group, name, resources JSON, free domain, automation module + package. |
| `app/Models/HostingPlanPrice.php` | Price of a plan per billing cycle and currency (stored as the cycle total). |
| `app/Models/ImportRun.php` | One `whmcs:import` run: options, per-table counts and the log, so a migration can be audited afterwards. |
| `app/Models/Inquiry.php` | A contact / sales enquiry from /contact. Admin inbox arrives in Phase 5. |
| `app/Models/Invoice.php` | A GST invoice. Unpaid invoices are proforma (no tax invoice number); the sequential tax invoice number is assigned when payment is received (App\Services\Billing\BillingService::markPaid()). |
| `app/Models/InvoiceItem.php` | One line of an invoice (new service, renewal, domain, discount, GST-free invoice payment). |
| `app/Models/McpAuthCode.php` | A one-time OAuth authorization code (hashed, 5 minutes, bound to the app, redirect URI, PKCE challenge and client). |
| `app/Models/McpClient.php` | An AI app that registered itself for OAuth (RFC 7591): Claude, ChatGPT, ... It has no secret (public client, PKCE). |
| `app/Models/McpToken.php` | A client's MCP access token (personal, made on /dashboard/ai-access, or issued to an OAuth app). Only the SHA-256 hash is stored; the plain token is shown once in the POST response (personal) or sent once to the app (… |
| `app/Models/Order.php` | A checkout: what the client bought at once. Its first invoice carries the amounts. status: pending (unpaid) and paid (paid, not accepted yet) are both "Pending" in the admin Orders list (WHMCS order status); active = … |
| `app/Models/Payment.php` | One payment attempt with a gateway. gateway_payment_id is unique, which makes callbacks and webhooks idempotent. |
| `app/Models/PromoCode.php` | A coupon. Money fields (fixed value, min_subtotal) are in `currency`; a code with a currency only works on orders billed in it. Evaluated by App\Services\Cart\Promotions, never trusted from the request. |
| `app/Models/Quote.php` | WHMCS-style custom sales quote prepared for a client; converts cleanly into a GST Proforma Invoice. |
| `app/Models/Registrar.php` | A domain registrar account (modules in config/registrars.php). Credentials are an encrypted JSON object. |
| `app/Models/Server.php` | A cPanel/WHM or DirectAdmin server that hosting accounts are created on. The API credential (WHM API token, WHM root password, DirectAdmin login key or password) is encrypted at rest, write-only in the form and never … |
| `app/Models/Service.php` | A hosting product a client owns (shared, WordPress, VPS, cloud, AI, reseller, email, SSL). |
| `app/Models/ServiceTransfer.php` | A request to move a service or domain from one client account to another registered account (App\Services\Transfers\ServiceTransfers). Rows are never deleted: they are the permanent record staff check when a client sa… |
| `app/Models/SiteSetting.php` | Key / value brand and system settings edited in Admin › Settings. |
| `app/Models/SshKey.php` | A client's OpenSSH public key. Installed for root when they reinstall a VPS (where the panel supports it). |
| `app/Models/StaffRole.php` | A staff role (WHMCS "Administrator Roles"): a named permission checklist. System roles are seeded from config('permissions.roles') and cannot be deleted; the Administrator role always holds every permission. |
| `app/Models/Ticket.php` | Support ticket (department, status, priority, client). |
| `app/Models/TicketAttachment.php` | A file on a ticket message. Stored on the private local disk; downloaded only through an ownership-checked route. |
| `app/Models/TicketMessage.php` | One message in a ticket (client or staff) with attachments. |
| `app/Models/UsdtPayment.php` | One request to pay in USDT: a wallet top-up, or an invoice. Written only by App\Services\Usdt\UsdtPayments. |
| `app/Models/UsdtTransfer.php` | A USDT transfer to one of our addresses, as read from the public chain. |
| `app/Models/User.php` | A client account. Billing country + state decide GST place of supply (App\Services\Billing\TaxCalculator). |
| `app/Models/VpsNode.php` | A Self-Hosted KVM, Proxmox VE, Virtualizor or SolusVM panel that VPS services run on. Credentials are encrypted with the app key. |
| `app/Models/WalletTransaction.php` | One line of a client's wallet ledger. Written only by App\Services\Billing\WalletService. |


### 2.3 Seeders and factories
| File | What it does |
|---|---|
| `database/seeders/DatabaseSeeder.php` | Runs the seeders (pricing catalogue). |
| `database/seeders/PricingSeeder.php` | Seeds currencies, hosting plans (+ prices) and TLDs (+ prices) from config/ambition_pricing.php. Idempotent: re-running updates rows by code/slug/tld. |
| `database/factories/UserFactory.php` | Test user factory. |


## 3. Controllers and routes

Every page and action is a named route in `routes/web.php` (453 routes). The admin area lives under a configurable path; each admin route is guarded by a permission in `config/permissions.php`.

### 3.1 Public site, cart, checkout, webhooks
| File | What it does | Routes |
|---|---|---|
| `app/Http/Controllers/CartController.php` | Cart page: add / remove, billing cycle switch, domain pairing, promo codes, GST estimate. | 8 |
| `app/Http/Controllers/CheckoutController.php` | Cart -> billing address -> review with GST -> order + invoice -> payment gateway. The billing address decides the tax and the default currency (INR in India, or the one the client chose; USD or EUR elsewhere): tax (CG… | 3 |
| `app/Http/Controllers/ContactController.php` | Contact form: stores the inquiry, emails the team, honeypot + throttle. | 2 |
| `app/Http/Controllers/Controller.php` | Base controller. | 0 |
| `app/Http/Controllers/CurrencyController.php` | No-JS fallback for the currency switcher (the JS version updates prices in place). | 1 |
| `app/Http/Controllers/DocsController.php` | Public help docs for clients (owner 2026-12-18): /docs and /docs/{slug}, copy in config/docs.php. | 2 |
| `app/Http/Controllers/DomainController.php` | Domains page and live availability check (RDAP, JSON). | 3 |
| `app/Http/Controllers/McpController.php` | POST /mcp: one JSON-RPC message per request (AuthenticateMcp has checked the switch and the token). | 2 |
| `app/Http/Controllers/McpOAuthController.php` | OAuth 2.1 for the client MCP (owner 2026-12-18), so Claude, ChatGPT and other apps connect with "Sign in" instead of a pasted token: metadata (RFC 9728 + RFC 8414), dynamic client registration (RFC 7591, public client… | 8 |
| `app/Http/Controllers/McpPageController.php` | Public MCP pages (owner 2026-12-18): /mcp-server (what it is, what AI apps can and can never do, security, prompts, FAQ) and one step-by-step guide per AI app (/mcp-server/{slug}, its own route mcp.guide.{slug} so it … | 7 |
| `app/Http/Controllers/OldClientAddressController.php` | Bookmarks and links in old WHMCS mails (/user/...): the matching page here (config ambition.old_client_pages) with a 301, anything unknown to the client login (a signed-in client goes on to the dashboard from there). | 2 |
| `app/Http/Controllers/SeoController.php` | Dynamic sitemap.xml and robots.txt; list of public pages. | 2 |
| `app/Http/Controllers/WebhookController.php` | Gateway webhooks (CSRF-exempt, signature-verified). They catch payments whose browser never came back. BillingService::markPaid() is idempotent, so a webhook arriving after the callback changes nothing. | 3 |


### 3.2 Sign-in and account (`Auth/`)
| File | What it does | Routes |
|---|---|---|
| `app/Http/Controllers/Auth/EmailVerificationController.php` | Enter the 6-digit email code (or get a new one). Verified accounts go on to where they were heading. | 3 |
| `app/Http/Controllers/Auth/LoginController.php` | Client and staff sign-in. Passwords are checked by App\Auth\LegacyAwareUserProvider (bcrypt, or an imported WHMCS hash that is upgraded on success). Accounts with two-factor go through a code step before the session s… | 9 |
| `app/Http/Controllers/Auth/PasswordResetController.php` | Forgot password with a 6-digit code (owner, 2026-12-12: no links in any email). Step 1: the email; we send a code (OneTimeCode "password_reset", 10 minutes, 5 tries). Step 2: code + new password. The answer is the sam… | 4 |
| `app/Http/Controllers/Auth/RegisterController.php` | Client sign-up (personal or business). A 6-digit code verifies the email before checkout; the address comes at checkout. | 2 |


### 3.3 Client area (`Client/`)
| File | What it does | Routes |
|---|---|---|
| `app/Http/Controllers/Client/AccountController.php` | Profile, billing address (used on future invoices only) and password. | 4 |
| `app/Http/Controllers/Client/Concerns.php` | Client-area records are private: another account's id answers 404, never 403, so ids can't be probed. | 0 |
| `app/Http/Controllers/Client/DashboardController.php` | /dashboard: KPI cards, service quick actions (SSO, webmail, VPS), domain quick-renew, recent invoices and tickets. | 1 |
| `app/Http/Controllers/Client/DomainController.php` | My domains: nameservers, registrar lock, DNS records, EPP (transfer-out) code request and renewal (no auto-renew toggle: renewals are invoiced and done by staff, owner 2026-12-15). Changes go to the registrar through … | 12 |
| `app/Http/Controllers/Client/InvoiceController.php` | Invoice list, the GST tax invoice (print / save as PDF), and paying an invoice with a gateway. | 10 |
| `app/Http/Controllers/Client/McpAccessController.php` | /dashboard/ai-access (owner 2026-12-18): connect Claude, ChatGPT, Cursor... to the client's own account through MCP. Lists connections (personal tokens + signed-in apps), makes a personal token (shown ONCE, in this PO… | 3 |
| `app/Http/Controllers/Client/QuoteController.php` | Client-facing Quotes list, detail review, and 1-click "Accept & convert to invoice". | 4 |
| `app/Http/Controllers/Client/SearchController.php` | Global client-area search over the signed-in client's own services, domains, invoices and tickets. | 1 |
| `app/Http/Controllers/Client/SecurityController.php` | Two-step sign-in. Clients: a 6-digit code emailed at every login, switched on/off with the password (owner, 2026-12-12). Staff (and clients who set it up before): an authenticator app with recovery codes. The same act… | 13 |
| `app/Http/Controllers/Client/ServerController.php` | /dashboard/servers/{service}: control panel for a VPS our team handed over with its root login (owner 2026-12-14): live usage, reboot, password reset, web terminal and a force-restart request, all over SSH (ServerTool… | 8 |
| `app/Http/Controllers/Client/ServiceController.php` | Hosting services: specs, renewal, prorated upgrade, downgrade at renewal and control panel single sign-on. | 11 |
| `app/Http/Controllers/Client/SshKeyController.php` | SSH Key Manager: public keys saved on the account, offered on every VPS reinstall. | 2 |
| `app/Http/Controllers/Client/TicketController.php` | Support tickets: list, open, reply thread, close. Staff replies come from the admin portal (Phase 5). | 7 |
| `app/Http/Controllers/Client/TransferController.php` | Client area "Transfers": move a service or domain to another registered AmbitionHost account (never to another company). Step 1: choose it + the recipient's registered email (checked live by lookup()). Step 2: we emai… | 9 |
| `app/Http/Controllers/Client/UsdtController.php` | Paying in USDT: choose the network, send the exact amount to our address, and the page confirms it by itself. | 6 |
| `app/Http/Controllers/Client/VpsController.php` | /dashboard/vps: the client's VPS and cloud servers, and the control panel for one VM (power, reinstall, root password, SSH keys, live usage, VNC console). One-time secrets (new root password, console password) are sho… | 7 |
| `app/Http/Controllers/Client/WalletController.php` | The client's wallet: balance, ledger and how to add funds (INR, USD, EUR through the sales team; USDT by itself). | 1 |


### 3.4 Admin portal (`Admin/`)
| File | What it does | Routes |
|---|---|---|
| `app/Http/Controllers/Admin/ActivityLogController.php` | The log of one client (from the client page) and of all clients together (owner 2026-12-28). Read only. | 2 |
| `app/Http/Controllers/Admin/AuditController.php` | Admin › Audit log with filters. | 1 |
| `app/Http/Controllers/Admin/CaptchaController.php` | Settings > Login captcha: Google reCAPTCHA keys, and the switch that needs one solved captcha. | 2 |
| `app/Http/Controllers/Admin/ClientController.php` | Admin › Clients: list, search, detail, edit, wallet, login details, role. | 13 |
| `app/Http/Controllers/Admin/CouponController.php` | /admin/coupons: promo codes for the cart (billing staff). A code takes money off the first invoice only; Promotions::evaluate() decides whether it applies, on prices from PricingService. | 6 |
| `app/Http/Controllers/Admin/DashboardController.php` | Revenue, workload and automation health. Owner 2026-12-19: each revenue card shows ALL sales converted into its currency (rates from Admin > Pricing, currencies.exchange_rate), with the amount actually billed in that … | 1 |
| `app/Http/Controllers/Admin/DnsController.php` | DNS manager: every zone, and a full zone editor per domain (records, nameservers, provider, import/export). | 12 |
| `app/Http/Controllers/Admin/DnsProviderController.php` | DNS providers (Cloudflare API, PowerDNS VPS) and the default nameservers. Secrets are write-only. | 10 |
| `app/Http/Controllers/Admin/DomainController.php` | WHMCS-grade admin domains manager: scalable paginated table, filters, bulk actions, CSV/Excel export, dedicated /admin/domains/{domain} management screen, manual queue, EPP requests, and registrar API sync. | 8 |
| `app/Http/Controllers/Admin/DomainMappingController.php` | Domain mapping (owner 2026-12-15). Every active domain with its client and registrar account, mapped or not. Staff map a domain one by one: choose the client who owns it and the registrar account (API saved at Registr… | 9 |
| `app/Http/Controllers/Admin/DomainSearchSettingsController.php` | Domain search source at /{admin path}/settings#domain-search: RDAP, a registrar API, WhoisXML API or a custom JSON API, plus a test that checks a taken and a free name with the saved settings. The API key is write-only. | 2 |
| `app/Http/Controllers/Admin/EmailProviderSettingsController.php` | Settings > Email provider: the ResellerClub account that Titan Business Email and Google Workspace are bought from. Shows the ResellerClub balance (funds can only be added in the ResellerClub panel: there is no API fo… | 2 |
| `app/Http/Controllers/Admin/EmailTemplateController.php` | WHMCS-style Admin Email Template Editor at /{admin}/email-templates. Supports viewing/editing subject & body overrides, sending a test email, and resetting back to built-in defaults. | 5 |
| `app/Http/Controllers/Admin/GatewayController.php` | Payment Gateways configuration UI at /{admin}/gateways. Lets admins enable/disable Razorpay, Stripe, Dodo Payments, and Offline Bank/UPI and store encrypted credentials in site_settings without editing .env manually. | 3 |
| `app/Http/Controllers/Admin/InvoiceController.php` | Admin › Invoices: list, detail, mark paid, cancel, add payment. | 13 |
| `app/Http/Controllers/Admin/MailSettingsController.php` | Settings > Outgoing email (SMTP): the mail account every client and staff email is sent from. | 2 |
| `app/Http/Controllers/Admin/ManualInvoiceController.php` | Staff create an invoice for a client and email it (owner 2026-12-28): renewals of the client's items and free lines. | 3 |
| `app/Http/Controllers/Admin/MassMailController.php` | WHMCS-style Mass Mail tool at /{admin}/mass-mail: filter clients by status, active services, plan group, or billing currency, preview the exact recipient count, and queue personalized plain-text emails. | 2 |
| `app/Http/Controllers/Admin/MigrateController.php` | /admin/migrate-whmcs: source check, dry run / import (queued), and the log of every run. | 9 |
| `app/Http/Controllers/Admin/NotificationSettingsController.php` | Order alerts at /{admin path}/settings#order-alerts: Telegram bot token (write-only, encrypted) and chats, sales and domain-team emails, reminder interval. The form lives in admin.partials.order-alerts on the settings… | 3 |
| `app/Http/Controllers/Admin/OrderController.php` | WHMCS-style Orders: list (status filter + search), order detail, Accept / Cancel / Fraud / Pending / Delete, and "Add new order" for a client. Permissions (config/permissions.php): admin.orders + admin.orders.show nee… | 8 |
| `app/Http/Controllers/Admin/PricingController.php` | Products & pricing, laid out like WHMCS (owner 2026-12-14): a list of products per group, one edit page per plan (Details / Pricing / Setup: manual or automatic, panel, server, package / Specs), and domain pricing on … | 8 |
| `app/Http/Controllers/Admin/ProfileController.php` | A staff member's own profile in the admin: name and login email. A new email is changed only after the current password and a 6-digit code sent to the NEW address (so two-step codes are sure to arrive there). Audited. | 5 |
| `app/Http/Controllers/Admin/QuoteController.php` | WHMCS-style Sales Quotes at /{admin}/quotes. | 7 |
| `app/Http/Controllers/Admin/RegistrarController.php` | Registrar accounts. Secret fields are write-only (encrypted JSON); a blank secret on save keeps the stored one. "How each extension is bought" (owner 2026-12-14): per TLD, Manual (staff buy it and press Mark active) o… | 4 |
| `app/Http/Controllers/Admin/RenewalController.php` | Renewals (owner 2026-12-28): what expires soon, what has expired, and which expiry email each client got. | 2 |
| `app/Http/Controllers/Admin/ReportController.php` | Plan-wise sales for 7 days / 30 days / 12 months per currency, the status report, and a CSV export (reports.view). | 2 |
| `app/Http/Controllers/Admin/SaluteHostController.php` | SaluteHost reports (owner 2026-12-16): administrators read the SaluteHost database (same server, other cPanel account) from this dashboard: sales by date and month, domains, hosting, VPS, WHM servers and accounts. Rea… | 3 |
| `app/Http/Controllers/Admin/ServerController.php` | cPanel/WHM and DirectAdmin servers. WHM signs in with an API token (recommended) or the root password; DirectAdmin with a login key or password. The credential is write-only: encrypted at rest, never shown again, neve… | 13 |
| `app/Http/Controllers/Admin/ServiceBillingController.php` | WHMCS-style billing edit on a service (services.manage, via admin.services.*): first payment, recurring amount, billing cycle and next due date. Audited with the old and new values. Renewal invoices raised later use t… | 1 |
| `app/Http/Controllers/Admin/ServiceController.php` | All hosting services, with manual lifecycle actions that run the same Provisioner as the automation, and one service's screen: details, "Retry provisioning" / "Create VM now", and for a VPS the live control panel (Adm… | 10 |
| `app/Http/Controllers/Admin/ServiceDetailsController.php` | WHMCS "Products/Services" edit (owner 2026-12-16): staff assign a service to a server + account username, change its product (plan), domain, dedicated IP, status and stored panel password. Saving changes only this rec… | 1 |
| `app/Http/Controllers/Admin/SettingsController.php` | White-label settings: brand, contact, GST identity and the active frontend theme. Applied site-wide at once. | 9 |
| `app/Http/Controllers/Admin/StaffController.php` | Staff members: add (new account or an existing one), change role, disable / enable, remove staff access. At least one active Administrator always remains, and nobody can lock themselves out from here. | 5 |
| `app/Http/Controllers/Admin/StaffRoleController.php` | Staff roles (WHMCS "Administrator Roles"): a name plus a permission checklist (config/permissions.php). System roles cannot be deleted; the Administrator role always has every permission and cannot be edited. | 6 |
| `app/Http/Controllers/Admin/SuspensionController.php` | Is a suspended service really suspended? (owner 2026-12-30). Services came from WHMCS with only the status "Suspended" while the account kept running. This page asks one server for the real state of our clients' accou… | 2 |
| `app/Http/Controllers/Admin/ThemeController.php` | /admin/themes: gallery of installed themes, preview, 1-click activation (admins only). Uploading a theme ZIP was removed (owner 2026-12-22: a theme is code that runs on the server). | 3 |
| `app/Http/Controllers/Admin/TicketController.php` | Admin › Tickets: queue, reply, assign, status. | 7 |
| `app/Http/Controllers/Admin/TransactionController.php` | Payment history (owner, 2026-12-12): every money movement in one list, so staff can check any transaction ID. Invoice payments (`payments`: Razorpay, Stripe, manual bank/UPI with its reference, wallet) and wallet move… | 3 |
| `app/Http/Controllers/Admin/TransferController.php` | Permanent log of service / domain transfers between client accounts (rows are never deleted), and the staff step for transfers between accounts billed in different currencies: set the new currency + renewal price, the… | 4 |
| `app/Http/Controllers/Admin/UsdtController.php` | USDT payments of all clients; staff decide only the ones whose amount differs. | 3 |
| `app/Http/Controllers/Admin/VpsController.php` | Staff side of the VPS control panel at /{admin}/services/{service}: the same VpsManager calls as the client page (each one audited with the staff member as actor). A new root password or VNC password is shown only in … | 5 |
| `app/Http/Controllers/Admin/VpsNodeController.php` | /admin/vps-nodes: Virtualizor, Proxmox VE and SolusVM panels. API secrets are write-only (encrypted at rest, a blank field keeps the stored value). Also links a client's VPS service to its VM (node + VM id). | 8 |
| `app/Http/Controllers/Admin/WalletController.php` | Client wallets (billing staff). The sales team takes the payment (WhatsApp, UPI, bank), then adds it here against the client with the payment's transaction ID (unique); corrections need a reason, and a credit a refere… | 3 |


### 3.5 Middleware, form requests, validation rules
| File | What it does |
|---|---|
| `app/Http/Middleware/ApplyTheme.php` | Per-request theme choice, on top of the active theme registered at boot: - /admin always renders with the default theme, so a broken theme can never lock staff out. - Staff can preview any installed theme with ?previe… |
| `app/Http/Middleware/AuthenticateMcp.php` | Guards /mcp: the admin switch, the Origin header (DNS rebinding, MCP spec) and a Bearer token from the Authorization header only (never the URL). The token's owner must be an open client account (never staff). |
| `app/Http/Middleware/AuthenticateSession.php` | Ends sign-ins that must no longer work, at their next request: a closed account, and every session opened with an older password (after a change or a reset; the session that changed it goes on). While staff are signed… |
| `app/Http/Middleware/BlockWhileImpersonating.php` | While staff are signed in as a client ("Log in as client"), changes that only the client may make are locked: password, support PIN, two-step, AI access, transfers, EPP codes and service passwords. Reading pages stays… |
| `app/Http/Middleware/CompressResponse.php` | Gzips text responses (HTML, JSON, XML) when the browser accepts it and the web server has not done it already (owner 2026-12-21: the cPanel server sent 290 KB pages uncompressed). Outermost global middleware, so it se… |
| `app/Http/Middleware/EnsureEmailVerified.php` | `email.code`: a client account must confirm its email with the 6-digit code before the client area and checkout. Staff are never asked; the whole check is off while EmailVerification::required() is false (admin settin… |
| `app/Http/Middleware/EnsureStaff.php` | Guards /admin. Clients (and disabled staff) get a 404, so the admin area is not advertised. What a staff member may open is decided by permissions (config/permissions.php, staff roles at /{admin}/staff/roles): the rou… |
| `app/Http/Middleware/ForceHttps.php` | Pages opened over http:// go to https:// in production (owner 2026-12-28), so a password is never typed on an open connection. Only when APP_URL is https, and never when a proxy in front already serves https (would lo… |
| `app/Http/Middleware/ResolveCurrency.php` | Decides the visitor's currency, in priority order: ?currency=USD -> ah_currency cookie (written by the JS switcher) -> the billing country of a logged-in client (owner 2026-12-30: India INR, EU EUR, others USD) -> ses… |
| `app/Http/Middleware/SecurityHeaders.php` | Browser hardening on every web response: no framing by other sites (clickjacking on login / payment pages), no MIME sniffing, referrers trimmed to the origin cross-site, unused device APIs off, and HSTS on HTTPS in pr… |
| `app/Http/Requests/AccountRequest.php` | Validation for the client account / billing details form. |
| `app/Http/Requests/Admin/StoreClientRequest.php` | "Add new client" in the admin (owner 2026-12-16): the billing address a GST invoice needs (BillingDetailsRequest) plus the login email, account type and an optional password. Blank password = the client sets one later… |
| `app/Http/Requests/BillingDetailsRequest.php` | Name, contact and billing address, as a GST invoice needs them. Used by registration, the account page and checkout. Indian addresses pick a GST state (its code decides CGST+SGST vs IGST) and the PIN code must belong … |
| `app/Http/Requests/RegisterRequest.php` | Short sign-up: account type (personal / business), name, email, phone with country code, password. Business accounts add the company name and, optionally, a GSTIN (India) or VAT / tax ID (elsewhere). The billing addre… |
| `app/Rules/Gstin.php` | A well-formed GSTIN (15 characters, valid check digit), optionally registered in a given state. |
| `app/Rules/PhoneNumber.php` | A phone number people type: digits, spaces, dashes, brackets, optional +. An Indian one must have 10 digits after +91 or 0. |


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
| `app/Services/Billing/CreditNotePdf.php` | Pure-PHP A4 PDF 1.4 generator for GST Credit Notes (zero external dependencies). |
| `app/Services/Billing/ExpiryReminders.php` | Expiry emails (owner 2026-12-28, compulsory). No renewal invoice is ever raised by itself: the client gets these mails, contacts the support or sales team, or presses Renew (that raises the invoice). domains 15, 7 and… |
| `app/Services/Billing/InvoiceEditor.php` | Staff edit an invoice (owner 2026-12-30): descriptions, note, and while it is unpaid also amounts and the due date. The amounts of a paid invoice never change. WHMCS invoices, combined payments and wallet invoices can… |
| `app/Services/Billing/InvoicePdf.php` | Pure-PHP A4 PDF of an invoice, without any package. The layout follows the owner's WHMCS invoice (2026-12-30): logo, status ribbon, seller, grey number box, "Invoiced to", items, totals, transactions, on one page. Onl… |
| `app/Services/Billing/QuoteService.php` | Custom sales quotes with GST/export calculation and idempotent conversion to a payable Proforma Invoice. |
| `app/Services/Billing/RefundService.php` | Refunds against paid / partially refunded GST invoices with sequential FY GST Credit Notes (CN/2026-27/00001). Proportionally reverses taxable value and CGST / SGST / IGST, optionally credits the client wallet atomica… |
| `app/Services/Billing/TaxCalculator.php` | GST engine. Place of supply is the customer's billing address (B2C and B2B online services): |
| `app/Services/Billing/WalletService.php` | Client wallet (WHMCS "credit balance"). Funds come in through staff (`/admin/clients/{user}`) after the sales team has received the money, always with the payment's transaction ID, or as USDT confirmed on the public c… |


### 4.4 Payments (`app/Services/Payments`)
| File | What it does |
|---|---|
| `app/Services/Payments/DodoGateway.php` | Dodo Payments hosted Checkout Sessions (INR, USD, EUR: global cards, Apple Pay, Google Pay, wallets). Uses Standard Webhooks verification (webhook-id, webhook-timestamp, webhook-signature) and server-side lookup on re… |
| `app/Services/Payments/GatewayManager.php` | Picks the gateways that can take a payment in a currency: preferred first, offline/simulator last. |
| `app/Services/Payments/OfflineGateway.php` | Offline Bank Transfer / UPI payment choice configured at /{admin}/gateways. Leaves the invoice unpaid so staff mark it paid once the UTR / bank reference clears. |
| `app/Services/Payments/PaymentGateway.php` | A way to pay an invoice. begin() returns the page or redirect that collects the payment. |
| `app/Services/Payments/PaymentGatewaySettings.php` | Admin-managed payment gateway settings stored in site_settings, with config/services.php (.env) fallback. All API secrets and webhook secrets are encrypted at rest and write-only (never returned to Blade views or forms). |
| `app/Services/Payments/RazorpayGateway.php` | Razorpay Standard Checkout (INR: UPI, RuPay, cards, net banking, wallets). begin() creates a Razorpay order for what is left to pay on the invoice; the checkout modal posts back a signature that RazorpayGateway::verif… |
| `app/Services/Payments/SalesTeamGateway.php` | Card or bank payment through the sales team (owner 2026-12-25). GatewayManager offers it only for a currency no online card gateway takes, so checkout is never a dead end. No order is placed at checkout: the page send… |
| `app/Services/Payments/StripeGateway.php` | Stripe Checkout (USD / EUR cards for international customers: every active currency except INR, which is Razorpay's). begin() opens a hosted Checkout Session; the return URL re-reads the session from Stripe (never tru… |
| `app/Services/Payments/TestGateway.php` | Simulated gateway so checkout works end to end on a laptop or in tests. It shows "Simulate a successful payment" / "Simulate a failed payment" buttons. It is unavailable when APP_ENV=production, whatever PAYMENTS_TEST… |
| `app/Services/Payments/UsdtGateway.php` | USDT on BEP20 / TRC20, for an invoice in any currency. The invoice is paid by UsdtPayments once the chain shows the transfer. |


### 4.5 Domain search (`app/Services/Domains`)
| File | What it does |
|---|---|
| `app/Services/Domains/ChecksAvailability.php` | A domain availability source for the public domain search (Admin > Settings > Domain search). Registrar drivers that can answer it implement this too, so a saved registrar account can power the search. |
| `app/Services/Domains/DomainAvailability.php` | Native domain availability (no WHMCS). The source is chosen at Admin > Settings > Domain search (DomainSearchSettings): a registrar API, WhoisXML API, a custom JSON API, or the default public RDAP lookup (HTTP 404 -> … |
| `app/Services/Domains/DomainSearchSettings.php` | Where the public domain search (/domains, /domains/check, the homepage and transfer pages) gets its answers. Saved in site_settings at /{admin path}/settings#domain-search; config ambition.domains.availability_driver … |
| `app/Services/Domains/Lookup/CustomApiLookup.php` | Any JSON availability API, set up at Admin > Settings > Domain search: URL https://api.example.com/check?domain={domain}&key={key} ({domain} required; without {key} the key is sent as "Authorization: Bearer …") Field … |
| `app/Services/Domains/Lookup/ResellerClubLookup.php` | Domain availability from ResellerClub, with the reseller ID + API key saved under Settings > Email provider: GET domains/available.json?domain-name=mybrand&tlds=com&tlds=in -> {"mybrand.com": {"status": "available" / … |
| `app/Services/Domains/Lookup/WhoisXmlLookup.php` | WhoisXML API Domain Availability (https://domain-availability.whoisxmlapi.com/api/documentation/making-requests): GET /api/v1?apiKey=…&domainName=…&outputFormat=JSON -> {"DomainInfo": {"domainAvailability": "AVAILABLE… |
| `app/Services/Domains/NameserverCheck.php` | Reads a domain's live nameservers from public DNS and labels them: ours = every NS is one of ours (billing nameservers, a hosting server's, a DNS provider's, the zone's own), waiting = nameservers were saved here (cli… |
| `app/Services/Domains/PrimaryDomain.php` | Checks the primary domain of a hosting order (owner 2026-12-25): a control panel account needs a real main domain, never a subdomain or an IP address, and one that is not on our hosting yet. It need not be registered:… |


### 4.6 Registrar integration (`app/Services/Registrars`)
| File | What it does |
|---|---|
| `app/Services/Registrars/Contact.php` | Registrant contact from the client's billing details, in the shapes registrars expect. |
| `app/Services/Registrars/DomainOperations.php` | Domain lifecycle against the registrar chosen for each domain: the one it is already on, else the registrar picked for its extension (Registrars > How each extension is bought, domain_tlds.registrar_id), else an activ… |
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
| `app/Services/Dns/Drivers/VpsBindDriver.php` | DNS on a small VPS of our own with only its root login: we SSH in, install BIND once ("Set up server"), and write one zone file per domain. The zone file is generated from our dns_records table on every change (our da… |
| `app/Services/Dns/Drivers/WhmDnsDriver.php` | WHM / cPanel DNS-Only Zone Editor (WHM API 1 on port 2087). |
| `app/Services/Dns/NsLookup.php` | Live nameserver lookup (public DNS), cached for a few minutes. Swappable in tests. |
| `app/Services/Dns/RecordRules.php` | Validation and normalising for one DNS record, shared by the client and admin zone editors. |
| `app/Services/Dns/RemoteShell.php` | Runs a shell script on a DNS server (SSH in production, a fake in tests). |
| `app/Services/Dns/SshShell.php` | SSH to a DNS VPS with the root password (or a private key) saved on the provider. The server's host key is remembered on first login (dns_providers.host_key) and checked on every later login, so a swapped server canno… |
| `app/Services/Dns/SshShellFactory.php` | Makes the shell for a root-login VPS provider. Tests bind a fake factory in the container. |


### 4.8 Hosting automation (`app/Services/Provisioning`)
| File | What it does |
|---|---|
| `app/Services/Provisioning/Drivers/CpanelDriver.php` | cPanel & WHM through WHM API 1 (https://api.docs.cpanel.net/whm/introduction): GET https://host:2087/json-api/<function>?api.version=1 Authorization: whm <user>:<API token> or, when the server is set to root password … |
| `app/Services/Provisioning/Drivers/DirectAdminDriver.php` | DirectAdmin legacy CMD_API_* endpoints (https://docs.directadmin.com/developer/api/), HTTP basic auth with the admin/reseller username and a login key. Responses are url-encoded: error=0 means success, details in "tex… |
| `app/Services/Provisioning/PaidSetups.php` | Paid orders whose account was never made because the plan was still Manual when the money came (owner 2026-12-30). As soon as the plan is Automatic (saved in Products & pricing) they are built like a fresh payment; `s… |
| `app/Services/Provisioning/Provisioner.php` | Runs the hosting lifecycle against the right control panel. A plan is automated when hosting_plans.server_module (cpanel / directadmin, or vps for a virtual machine through VpsManager) and server_package are set at /a… |
| `app/Services/Provisioning/ProvisioningException.php` | A control panel refused or failed an action. The message is safe to show staff (no credentials). |
| `app/Services/Provisioning/ServerDriver.php` | One control panel API. Implementations: Drivers\CpanelDriver (WHM API 1), Drivers\DirectAdminDriver. Every method throws ProvisioningException on failure; callers record the error on the service. |


### 4.9 VPS automation and control (`app/Services/Virtualization`)
| File | What it does |
|---|---|
| `app/Services/Virtualization/Drivers/HttpDriver.php` | Shared HTTP plumbing: base URL, TLS verification per node, timeouts and readable errors. |
| `app/Services/Virtualization/Drivers/KvmDriver.php` | Self-hosted, license-free KVM virtualization driver talking to scripts/kvm-agent (FastAPI + libvirt + QEMU + noVNC). Auth: Authorization: Bearer <api_token> on HTTPS port 8443. |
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
| `app/Services/Notify/EmailOrderAlerts.php` | Team alerts for email products bought from ResellerClub: Telegram (team chat) + email to the sales addresses and the support desk. Sent when an order is held (low balance, API error, not set up) and when one went live… |
| `app/Services/Notify/NotifySettings.php` | Order-alert settings: saved in site_settings at /{admin path}/settings > Order alerts, config/notify.php as fallback. The Telegram bot token is stored encrypted and is write-only: it is never returned to a form or a p… |
| `app/Services/Notify/OrderAlerts.php` | Tells the team about orders: - a new order (placed) and its payment: Telegram to the team chat, email to sales, and to the domain team (email + optional domain chat) when the order has a domain; - a reminder every Not… |
| `app/Services/Notify/OverdueAlerts.php` | Tells billing staff about renewals that reached their due date unpaid (billing:process-overdue): one Telegram message to the team chat and one email to the sales + billing addresses per run. The bell in the admin area… |
| `app/Services/Notify/RenewalDigest.php` | Daily renewal summary for the team Telegram chat (owner, 2026-12-15, billing:renewals-digest): today's unpaid invoices (number, client, email, amount, the domains / services on it), domains expiring today and services… |
| `app/Services/Notify/Telegram.php` | Telegram Bot API sender (sendMessage, parse_mode HTML). Never throws at the caller: a failure is logged and audited (with the token stripped) and the call returns false. With no token or no chat configured it does not… |
| `app/Services/Notify/WhmcsSyncAlerts.php` | While WHMCS still runs (owner, 2026-12-15): what the live sync brought in that is NEW in WHMCS (a client who signed up there, an order, a ticket, a client's reply on a ticket) goes to the team Telegram chat, one messa… |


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
| `app/Services/Auth/OneTimeCode.php` | 6-digit codes emailed for one purpose at a time: "login" (client two-step sign-in) and "transfer" (confirm a service/domain transfer). Kept in the cache as an array (hash, expiry, tries, sent at): 10 minutes, 5 tries,… |
| `app/Services/Auth/Totp.php` | RFC 6238 time-based one-time passwords (30 s, 6 digits, SHA-1): works with any authenticator app. |
| `app/Services/Auth/TwoFactor.php` | Two-factor sign-in for clients and staff: TOTP authenticator apps plus single-use recovery codes. |


### 4.15 Brand and themes (`app/Services/Brand`)
| File | What it does |
|---|---|
| `app/Services/Brand/BrandService.php` | White-label brand engine. Settings saved at /admin/settings (site_settings table) overlay the defaults in config/ambition.php at boot, so every view, email and GST invoice that reads config('ambition.*') follows them … |
| `app/Services/Brand/ThemeManager.php` | Plug-and-play frontend themes, like WHMCS /templates. |


### 4.16 Visitor country (`app/Services/Geo`)
| File | What it does |
|---|---|
| `app/Services/Geo/CountryResolver.php` | Best-effort visitor country (ISO 3166-1 alpha-2) for the default currency on a first visit. |


### 4.17 WHMCS import (`app/Services/Whmcs`)
| File | What it does |
|---|---|
| `app/Services/Whmcs/WhmcsCrypt.php` | WHMCS's own reversible encryption (its encrypt() / decrypt() helpers), keyed by $cc_encryption_hash from the WHMCS configuration.php. WHMCS stores service passwords (tblhosting.password) this way. Used only by the imp… |
| `app/Services/Whmcs/WhmcsImporter.php` | Copies a WHMCS database into this app: clients (with their WHMCS password hashes and currency), servers, services, domains, invoices + items, payments and tickets + replies. |
| `app/Services/Whmcs/WhmcsSource.php` | The WHMCS database the importer and live sync read (owner, 2026-12-14): entered by an admin at /{admin}/migrate-whmcs instead of .env. A read-only MySQL user (SELECT only) is enough. Saved in site_settings; the passwo… |


### 4.18 Events, listeners, jobs, mail
| File | What it does |
|---|---|
| `app/Events/InvoicePaid.php` | Fired once, after an invoice is paid and its services/domains are marked active. Hook point for provisioning (cPanel/WHM, VPS, registrar) and receipt emails. |
| `app/Events/OrderPlaced.php` | Fired by BillingService::placeOrder() once the order and its first invoice are committed (paid or not). |
| `app/Listeners/FormatOutgoingEmail.php` | Every outgoing email (owner, 2026-12-12): no links (web addresses are removed from the text) and a tidy branded HTML version built from the text by MailHtml (code in a copy-friendly box, details as a table). Mails kee… |
| `app/Listeners/LogSentEmail.php` | Automatically records every outgoing email in email_logs so staff can audit and resend emails from /admin/clients/{user} (WHMCS Client Email Log parity). Sensitive OTPs and passwords are redacted. |
| `app/Listeners/ProvisionPaidInvoice.php` | Runs the automation for a paid invoice, on the queue (php artisan queue:work), after the payment commits: create hosting accounts, apply plan changes, unsuspend renewed services. Domains are bought by hand: register /… |
| `app/Listeners/ProvisionRightAfterPayment.php` | Creates the hosting account in the same request that took the payment, as soon as the page has been sent, instead of waiting for the queue cron (owner 2026-12-25). Only cPanel / DirectAdmin plans. The queued Provision… |
| `app/Listeners/SendOrderAlerts.php` | New order and order paid: Telegram to the team, email to sales (and the domain team for domain orders). Queued so checkout never waits on Telegram or SMTP; OrderAlerts sends each alert once. |
| `app/Listeners/SendPaymentReceipt.php` | Emails the client a payment receipt for every paid invoice (owner 2026-12-25). A combined payment sends one receipt per invoice in it, never one for itself. Invoices WHMCS still bills are left to WHMCS. |
| `app/Jobs/ChangeServiceState.php` | Suspends or unsuspends one service at its panel; many ticked services become one job each, so the page never waits. |
| `app/Jobs/RunWhmcsImport.php` | Runs an import started from /admin/migrate-whmcs on the queue worker, one at a time. |
| `app/Mail/Concerns/HasTitle.php` | A headline for the HTML version of a text mail. FormatOutgoingEmail prints it and removes the header before sending. |
| `app/Mail/DomainPurchased.php` | To the client when a paid registration or transfer is active: date, domain, period, amount and next due date. |
| `app/Mail/DomainTeamAlert.php` | A task for the domain team (EPP code requested, automatic registration failed). Plain text, no EPP codes or credentials. Reply-To is the client when given. |
| `app/Mail/EmailServiceReady.php` | The client's business email is live. No password in the email: the dashboard shows the login details. |
| `app/Mail/EmailVerificationCode.php` | The 6-digit code that verifies a new account's email address (App\Services\Auth\EmailCode). |
| `app/Mail/ExpiryReminderMail.php` | Expiry email for a domain or service (App\Services\Billing\ExpiryReminders), text from the admin email templates. |
| `app/Mail/HostingReady.php` | Sent when a hosting account has been created. No password in it: the client opens it in the client area. |
| `app/Mail/InquiryReceived.php` | Notifies the team of a new enquiry. Reply-To is the customer. |
| `app/Mail/InvoiceMail.php` | An invoice staff send to the client by hand, with its PDF (Admin\ManualInvoiceController). |
| `app/Mail/InvoiceReminder.php` | Client emails for an unpaid invoice (staff press Send reminder, billing:process-overdue): raised the renewal invoice is ready (first reminder, sent with the invoice) reminder a reminder before the due date final the l… |
| `app/Mail/MassMailMessage.php` | Custom / mass / resent plain-text email dispatched from the Admin panel. |
| `app/Mail/OneTimeCodeMail.php` | A 6-digit sign-in or transfer code (App\Services\Auth\OneTimeCode). The code is not in the subject, so logs never hold it. |
| `app/Mail/OrderConfirmation.php` | To the client: an order staff placed for them (admin "Add new order", "Send order confirmation email"). No EPP codes. |
| `app/Mail/OrderReceived.php` | Tells sales (or the domain team) that an order came in or was paid. $summary is OrderAlerts::summary(): plain data, no EPP codes or passwords. Reply-To is the client. |
| `app/Mail/OverdueRenewalsAlert.php` | Staff email: renewals that reached their due date unpaid ($rows from App\Services\Notify\OverdueAlerts). |
| `app/Mail/PaymentReceipt.php` | Payment receipt for a paid invoice (App\Listeners\SendPaymentReceipt): lines with their period, tax, total, payment. |
| `app/Mail/ServiceTransferMail.php` | Service / domain transfer notices: requested, accepted, received, declined, cancelled, review (staff finishing), rejected (by staff). |
| `app/Mail/StaffAlert.php` | A plain-text task for the team (sales / support). No passwords or API keys. |
| `app/Mail/StaffInviteMail.php` | A new staff account was added without a password: tell them how to choose one (owner 2026-12-19). No link and no password: they use "Forgot password?" on the staff login page and get a 6-digit code. |
| `app/Mail/TicketReplied.php` | Tells a client that support answered their ticket (or opened one for them: $opened). Reply-To is the support desk. |
| `app/Mail/TicketUpdated.php` | Tells the support desk a client opened or replied to a ticket. Reply-To is the client. |
| `app/Mail/VpsLoginReady.php` | Staff handed over a VPS by hand (owner 2026-12-14): tells the client the server is ready and that the login details are in their support ticket. Never carries the password itself. |
| `app/Mail/VpsReady.php` | Sent when a paid VPS has been built. It carries no password (CLAUDE.md: root passwords are shown only in the response to the POST that set them): the client opens the panel and uses "Reset root password", or reinstall… |
| `app/Mail/WelcomeMail.php` | Welcome email for a new client (text from the "welcome_client" template; sent at once, logged in email_logs). |


### 4.19 Support classes, enums, auth, providers
| File | What it does |
|---|---|
| `app/Support/AdminTable.php` | Shared high-scale table helpers for WHMCS-style Admin lists: selectable page sizes (25 / 50 / 100 / 250) and streamed UTF-8 BOM CSV/Excel exports with formula-injection protection. |
| `app/Support/Audit.php` | Writes the audit log. Never throws: an audit failure must not break the action being audited. |
| `app/Support/BillingSummary.php` | The WHMCS-style billing summary of a service or domain: registration date, first payment, recurring amount, billing cycle, next due date, payment method and status. Read by components/billing-summary (admin + client). |
| `app/Support/ClientSearch.php` | The search box above every list of the client area (owner 2026-12-25), also used by the search of the whole account. Each method narrows a query that already belongs to one client; an empty search leaves it alone. Bin… |
| `app/Support/EmailVerification.php` | Whether new client accounts must enter the 6-digit email code (email.code middleware, sign-up). Switched at /{admin}/settings#email-code (site_settings.email_verification), default on. Turn it off until SMTP works, so… |
| `app/Support/Icons.php` | Lucide icons (ISC licence), vendored as SVG child markup in resources/icons/lucide.php. Regenerate after using a new icon name: `npm run icons` (scans Blade views and config). |
| `app/Support/Impersonation.php` | "Log in as client" (owner 2026-12-19, like WHMCS): a staff member opens a client's own client area to help them (e.g. fix the billing address). The staff id is kept in the session; "Back to admin" signs the staff memb… |
| `app/Support/IndianAddress.php` | Checks and lists for Indian addresses: PIN code against the GST state, and the cities of a state (config/india.php). |
| `app/Support/InvoiceNumber.php` | Numbers of paid invoices (owner 2026-12-30): plain numbers like WHMCS (133818), one series for GST and normal invoices, set by an admin at /{admin}/settings#invoice-number. Never set: they start in the next free lakh … |
| `app/Support/JsonLd.php` | Encodes a schema.org JSON-LD object for a <script type="application/ld+json"> tag. Views never write the "@context" key themselves: since Laravel 12.75 Blade compiles `@context` as a directive, even inside an echo, wh… |
| `app/Support/MailHtml.php` | Turns the plain-text body of any outgoing email into a tidy, branded HTML version (owner, 2026-12-12), so every mail (codes, welcome, orders, invoices, tickets, alerts, admin-edited templates) looks organised without … |
| `app/Support/Mcp.php` | Client MCP switches (owner 2026-12-18), at /{admin}/settings#mcp. - enabled(): emergency switch. Off = /mcp and the OAuth endpoints refuse every request at once; tokens are kept, so switching it back on restores the c… |
| `app/Support/NumberSequence.php` | A running number staff can set in Settings: optional text and digits at the end ("1001", "AH-1001"), kept in site_settings under $key. Used for order numbers (OrderNumber) and invoice numbers (InvoiceNumber). |
| `app/Support/OrderNumber.php` | Numbers of new orders (owner 2026-12-25): short and in sequence, from the "next order number" an admin sets at /{admin}/settings#order-number (site_settings.order_next). It may carry text in front, e.g. "AH-1001" => A… |
| `app/Support/OtherDashboards.php` | Other admin dashboards of the owner (e.g. the SaluteHost Laravel admin), listed in the admin top bar "Switch" menu and opened in a new tab: staff sign in there with their own login (nothing is passed or stored). Edite… |
| `app/Support/PasswordRules.php` | One password rule for every account password (owner 2026-12-25): 12 characters or more, with a letter, a number and a special character. Used at sign-up, password reset, the client account page, the hosting panel pass… |
| `app/Support/Permissions.php` | The staff permission catalogue (config/permissions.php): names, groups and the admin route => permission map. |
| `app/Support/Phone.php` | Phone / WhatsApp numbers stored as digits with the country code (919876543210). |
| `app/Support/SetupLinks.php` | Partner setup links for a plan card (config ambition.setup_links.{group}), e.g. AI Agent VPS → DeveloperJet, built like the live ambitionhost.in/agent-hosting page. Returns null for groups without partner links. links… |
| `app/Support/StaffAccess.php` | Who may change a staff account (owner 2026-12-22): one rule for the Staff page and the client pages. A disabled staff account counts too. |
| `app/Support/Status.php` | One place that maps a record status to its label and light-theme pill class (CLAUDE.md §6 status pills). |
| `app/Support/TransactionIds.php` | One payment = one transaction ID (owner, 2026-12-12): the same UTR / UPI reference cannot be added to a wallet and also recorded against an invoice (or twice), so a single bank payment is never counted twice. Upper / … |
| `app/Support/WhmcsPassword.php` | Verifies a password against a hash imported from WHMCS (tblclients.password / tblusers.password): |
| `app/Support/WhmcsSync.php` | WHMCS live sync (owner, 2026-12-14): while the old WHMCS still runs, `whmcs:sync` re-runs the idempotent import every N minutes, so clients, services, domains, invoices, payments and tickets changed in WHMCS follow he… |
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
| USDT (TRC20, BEP20) | USDT | Built, one real payment confirmed | A small TRC20 payment |
| Invoices | INR / USD / EUR | GST and normal invoice, one line 18.00% GST, PDF | CA to confirm the GST display |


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

Tailwind CSS v4 (`resources/css/app.css`), vanilla JS modules (`resources/js`), Blade views and components. Light "Daylight & Cobalt" design.

### Home and top-level pages (1)
| View | Notes |
|---|---|
| `home.blade.php` | Home |


### Admin portal (91)
| View | Notes |
|---|---|
| `admin/activity.blade.php` | Admin › activity |
| `admin/audit.blade.php` | Admin › audit |
| `admin/clients/create.blade.php` | Admin › clients › create page |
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
| `admin/domains/map.blade.php` | Admin › domains › map |
| `admin/domains/mapping.blade.php` | Admin › domains › mapping |
| `admin/domains/show.blade.php` | Admin › domains › detail page |
| `admin/email-templates/edit.blade.php` | Admin › email templates › edit page |
| `admin/email-templates/index.blade.php` | Admin › email templates › list |
| `admin/gateways.blade.php` | Admin › gateways |
| `admin/invoices/create.blade.php` | Admin › invoices › create page |
| `admin/invoices/edit-dialog.blade.php` | Edit an invoice (owner 2026-12-30): descriptions and the note always; amounts and due date only while it is unpaid. |
| `admin/invoices/index.blade.php` | Admin › invoices › list |
| `admin/invoices/lines-popup.blade.php` | Opens by itself after a service got another domain or plan (InvoiceEditor::offer()): put the new name on its invoices too? |
| `admin/invoices/show.blade.php` | Admin › invoices › detail page |
| `admin/login.blade.php` | Staff sign-in on the admin path (config admin.path, changeable at Admin > Brand > Admin URL). Standalone page: no marketing header or footer. Clients cannot sign in here (LoginController::adminStore). |
| `admin/mass-mail.blade.php` | Admin › mass mail |
| `admin/migrate-run.blade.php` | Admin › migrate run |
| `admin/migrate.blade.php` | Admin › migrate |
| `admin/orders/cancel-fields.blade.php` | What happens to the live items when an order is cancelled or marked as fraud. $key keeps the ids apart. |
| `admin/orders/create.blade.php` | Admin › orders › create page |
| `admin/orders/index.blade.php` | Admin › orders › list |
| `admin/orders/show.blade.php` | Admin › orders › detail page |
| `admin/partials/accept-first.blade.php` | "Please accept the order first" with a button to that order (owner 2026-12-30). $item: a Service or Domain that is not active yet. |
| `admin/partials/audit-table.blade.php` | Audit rows. $logs: AuditLog collection or paginator; $flush: inside a card (no outer border). |
| `admin/partials/awaiting-activation.blade.php` | Paid orders with a service or domain not active yet (OrderAlerts::awaiting()). Telegram reminds about these too. |
| `admin/partials/bulk-bar.blade.php` | Shared bulk-action toolbar + total counter + JS select-all binder for high-scale Admin tables. |
| `admin/partials/captcha.blade.php` | Settings > Login captcha (Google reCAPTCHA v2). The secret key is write-only. |
| `admin/partials/domain-bulk-bar.blade.php` | "With selected" toolbar for ticked domains: the domain list and the order page share it (admin.domains.bulk). Rows add <input type="checkbox" name="ids[]" form="{{ $formId }}" class="{{ $rowClass }}">; $selectAllId ti… |
| `admin/partials/domain-search.blade.php` | Domain search source: what answers the public domain search (/domains, homepage, transfer page). The API key is write-only. |
| `admin/partials/email-provider.blade.php` | ResellerClub account that Titan Business Email and Google Workspace are bought from. The API key is write-only. |
| `admin/partials/order-alerts.blade.php` | Order alerts: Telegram + team emails for new orders, reminders for paid orders not active yet. The bot token is write-only. |
| `admin/partials/other-dashboards.blade.php` | Settings > Other dashboards: admin panels of other projects (e.g. SaluteHost). Open = new tab, where staff sign in with their own login. Only name + address are kept. "Add dashboard" adds a row (ui-kit.js data-add-row… |
| `admin/partials/pager.blade.php` | Pagination for admin lists: $items->links('admin.partials.pager'). Same as the app default (vendor/pagination/ui). |
| `admin/partials/period-switch.blade.php` | Period links for the sales report (plain GET links, no JS), as a segmented control. $period: active key; $route: route name; $anchor: optional fragment. |
| `admin/partials/sales-table.blade.php` | One currency's plan-wise sales. $code: currency; $data: SalesReport::sales()[$code]; $limit: rows to show (null = all); $periodLabel: caption text. Amounts are the taxable value (before GST); currencies are never mixed. |
| `admin/partials/search.blade.php` | GET filter bar (toolbar above a table). $filters: [name => [label, options]] selects; $selected: [name => value]; $placeholder: search box; $q: search text. $advanced (optional, WHMCS-style "Advanced search"): [name =… |
| `admin/partials/server-config.blade.php` | What was ordered: CPU, RAM, storage… of a VPS, so staff can order the same server (owner 2026-12-30). $service: any Service; prints nothing for the rest. |
| `admin/partials/service-bulk-bar.blade.php` | Services list: tick rows (or "all found" for the whole search) and suspend / unsuspend them in one press (owner 2026-12-30). |
| `admin/partials/smtp.blade.php` | Settings > Outgoing email (SMTP). Every email (password reset, codes, invoices, tickets, alerts) is sent from this account. The password is write-only. |
| `admin/partials/status-report.blade.php` | Status report (SalesReport::status()): active clients and services, near renewal, suspended. Links need services.view. $tiles (default true): the KPI row. The dashboard passes false because its own KPI row already sho… |
| `admin/partials/theme-preview-bar.blade.php` | Injected after <body> by ApplyTheme while a staff member previews a theme. Lives under admin/, which themes cannot override. |
| `admin/pricing/domains.blade.php` | Admin › pricing › domains |
| `admin/pricing/edit.blade.php` | Admin › pricing › edit page |
| `admin/pricing/index.blade.php` | Admin › pricing › list |
| `admin/pricing/nav.blade.php` | Sub-navigation of Products & pricing (like WHMCS: products and domain pricing are separate screens). |
| `admin/profile.blade.php` | Admin › profile |
| `admin/quotes/create.blade.php` | Admin › quotes › create page |
| `admin/quotes/index.blade.php` | Admin › quotes › list |
| `admin/quotes/show.blade.php` | Admin › quotes › detail page |
| `admin/registrars.blade.php` | Admin › registrars |
| `admin/renewals.blade.php` | Admin › renewals |
| `admin/reports/sales.blade.php` | Admin › reports › sales |
| `admin/salutehost/index.blade.php` | Admin › salutehost › list |
| `admin/security.blade.php` | Admin › security |
| `admin/servers/form.blade.php` | Admin › servers › create / edit form |
| `admin/servers/index.blade.php` | Admin › servers › list |
| `admin/servers/partials/accounts.blade.php` | Accounts cell of the servers list (also re-rendered by the live refresh). |
| `admin/servers/partials/host.blade.php` | Host + nameservers cell of the servers list (also re-rendered by the live refresh). |
| `admin/servers/partials/row.blade.php` | One row of the servers list (active table and the folded Inactive servers table). |
| `admin/servers/partials/suspension-client.blade.php` | Admin › servers › partials › suspension client |
| `admin/servers/suspensions.blade.php` | Admin › servers › suspensions |
| `admin/services-show.blade.php` | Admin › services show |
| `admin/services.blade.php` | Admin › services |
| `admin/settings.blade.php` | Admin › settings |
| `admin/staff/index.blade.php` | Admin › staff › list |
| `admin/staff/role-form.blade.php` | Admin › staff › role form |
| `admin/staff/roles.blade.php` | Admin › staff › roles |
| `admin/themes.blade.php` | Admin › themes |
| `admin/tickets/create.blade.php` | Admin › tickets › create page |
| `admin/tickets/index.blade.php` | Admin › tickets › list |
| `admin/tickets/partials/reply.blade.php` | Reply box of the admin ticket page: on top when the newest message is shown first, below the thread otherwise. |
| `admin/tickets/show.blade.php` | Admin › tickets › detail page |
| `admin/transactions/index.blade.php` | Admin › transactions › list |
| `admin/transactions/proofs.blade.php` | Admin › transactions › proofs |
| `admin/transfers/index.blade.php` | Admin › transfers › list |
| `admin/transfers/show.blade.php` | Admin › transfers › detail page |
| `admin/ui.blade.php` | Admin › ui |
| `admin/vps-nodes/form.blade.php` | Admin › vps nodes › create / edit form |
| `admin/vps-nodes/index.blade.php` | Admin › vps nodes › list |
| `admin/wallet/index.blade.php` | Admin › wallet › list |
| `admin/wallet/usdt.blade.php` | Admin › wallet › usdt |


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


### Shared UI components (40)
| View | Notes |
|---|---|
| `components/add-to-cart.blade.php` | "Buy" button: posts the plan choice to the internal cart (route cart.add). The price is never posted; the cart recalculates it from PricingService. variant: kit names (primary / outline / secondary / default) or the l… |
| `components/auth-shell.blade.php` | Auth / standalone screen shell (login, register, password reset, email code, 2FA, gateway pages): light hero canvas, one kit card with an icon chip, title and description, and (aside=true) a brand panel beside it with… |
| `components/billing-summary.blade.php` | WHMCS-style billing summary of a service or domain (App\Support\BillingSummary): admin service / domain screens and the client area. The slot is appended under the figures. |
| `components/captcha.blade.php` | Google reCAPTCHA box (App\Services\Security\Captcha). Prints nothing while it is off; `force` shows it on the settings page for the test. |
| `components/checkout-steps.blade.php` | Checkout progress: Cart → Billing address → Review and pay. A real sequence, so the steps are numbered. |
| `components/converted-price.blade.php` | A fixed amount in the default currency (offer prices in config `ambition_pricing.domain_offers`), shown in the visitor's currency and switched live by the currency switcher (converted with currencies.exchange_rate). q… |
| `components/cookie-bar.blade.php` | Cookie question (owner 2026-12-30, on all our websites): a small bar that comes up from the bottom edge, two small buttons, nothing else. initCookieBar() in ui.js shows it until the visitor chooses. The site sets only… |
| `components/copy-button.blade.php` | Icon button that copies $value: the copy icon turns into a green tick and "Copied" (resources/js/ui.js initCopy). Hidden until JS runs. |
| `components/copy.blade.php` | A value with a copy icon beside it (the icon appears once JS runs; the text is always selectable). `label` adds words to the icon. |
| `components/cta-band.blade.php` | The one saturated band per page (CLAUDE.md §6): cobalt → indigo gradient, white text, two actions. Copy comes from config('ambition.cta.{copy}') = [title, text, primary label, secondary label]; any of them can be over… |
| `components/currency-switcher.blade.php` | Components › currency switcher |
| `components/cycle-toggle.blade.php` | Components › cycle toggle |
| `components/domain-search.blade.php` | Components › domain search |
| `components/faq.blade.php` | FAQ accordion (shadcn accordion look on native <details>: works without JS and with the keyboard). items: [[question, answer], ...] from config/ambition.php. |
| `components/feature-card.blade.php` | Feature card for marketing grids (why us, use cases, what's included, how it works): a small coloured tile. icon (Lucide), title, tone (cobalt / indigo / emerald / violet / rose / cyan / amber; empty = the colour foll… |
| `components/flash.blade.php` | Session messages after a form post, inline (auth pages, standalone screens): success and error as x-ui.alert. The admin and client shells use x-ui.toaster instead; do not print both on one page. |
| `components/logo.blade.php` | Brand mark (white-label). With a logo URL in /admin/settings it shows that image. Otherwise the built-in wordmark, drawn after the owner's AmbitionHost logo (2026-12-12) in the site's cobalt → indigo instead of green:… |
| `components/lucide.blade.php` | Lucide icon: <x-lucide name="server" class="size-5 text-cobalt" />. Decorative unless a label is given. |
| `components/modal.blade.php` | Modal dialog on the native popover API (opens and closes without JS, Esc and light-dismiss built in). Open it with <button type="button" popovertarget="{{ $id }}">. Light theme: white card on a frosted pale backdrop. |
| `components/money.blade.php` | An amount in a fixed currency (invoices, services): 2 decimals, tabular. Never a hardcoded symbol. |
| `components/page-hero.blade.php` | Inner-page hero on the light canvas (hero-light + hero-grid). title, intro, optional badge (sentence-case pill above the title, e.g. "New"), optional aside slot (illustration, form, mock-up). Slot = actions under the … |
| `components/password-checklist.blade.php` | The four password rules (owner 2026-12-25), shown wherever a password is created, each with a live tick or cross while the person types (resources/js/ui.js, initPasswordChecklists). Same rules as App\Support\PasswordR… |
| `components/password-reveal.blade.php` | The eye inside a password box: shows / hides what is typed (resources/js/ui.js, data-reveal). Put it in a `relative` wrapper with the input. |
| `components/payment-badges.blade.php` | Components › payment badges |
| `components/payment-logos.blade.php` | Payment logos of the footer's last line (owner 2026-12-26): UPI, PayPal, Visa, Mastercard, Discover, RuPay. Drawn here, no outside images. |
| `components/plan-card.blade.php` | Pricing card (kit card look). Price hierarchy: big price for the period, per-month line, renewal line, then the add-to-cart button. Every amount is an <x-price all-cycles> that follows the surrounding [data-cycle-scop… |
| `components/price.blade.php` | Components › price |
| `components/pricing-boot.blade.php` | Hands the currency config to resources/js/currency.js. Include once, in <head>. |
| `components/rating-badge.blade.php` | Public review rating badge. Renders ONLY when a real aggregate score and a link to its source are configured (AMBITION_RATING_SCORE / _COUNT / _SOURCE / _URL), so we never show an invented rating. |
| `components/renewal-notice.blade.php` | Owner 2026-12-28, compulsory: after paying a renewal the client must contact the support team. paid = with contact buttons. |
| `components/reviews.blade.php` | Customer reviews: real, permissioned reviews only (config('ambition.reviews.items')). Hidden when empty. |
| `components/risk-badge.blade.php` | Fraud check result of an order (App\Services\Orders\FraudCheck): low / medium / high with the score; nothing when not checked. |
| `components/section-heading.blade.php` | Public section heading: one consistent title + intro block for every marketing section. title, intro (optional), id (for aria-labelledby), as (h2 default), align (left / center), size (default / lg). Slot `actions` si… |
| `components/status-indicator.blade.php` | Components › status indicator |
| `components/status.blade.php` | Components › status |
| `components/tax-note.blade.php` | Tax note beside prices. Owner (2026-12-12): GST is mentioned only at sign-up and on the billing address / checkout, so public pages print nothing here. Kept as a component so themes that use <x-tax-note /> still render. |
| `components/tld-price.blade.php` | Components › tld price |
| `components/tld-ticker.blade.php` | Live TLD price ticker. Prices come from PricingService and follow the currency switcher. Each item is a button that fills the domain search named by `for` and runs it (resources/js/ui.js). Scrolls continuously; pauses… |
| `components/usdt-networks.blade.php` | Network choice for a USDT payment (config usdt.networks, only the ones with an address in the admin). |
| `components/wallet-option.blade.php` | "Pay from wallet" radio tile for checkout and invoice pages (same look as x-ui.radio variant="card"). Disabled (with a link to add funds) when the balance is short. |


### Components: admin (1)
| View | Notes |
|---|---|
| `components/admin/staff-links.blade.php` | Web addresses WHMCS staff wrote on an invoice line (payment screenshots…): staff only, never on the client's invoice. |


### Components: art (14)
| View | Notes |
|---|---|
| `components/art/about-network.blade.php` | About hero: the brand at the centre of its server locations (ambition.about.locations), traffic flowing along the links, slow orbit rings and two fact chips. Decorative (aria-hidden); the facts are repeated in the pag… |
| `components/art/contact-channels.blade.php` | Contact hero aside: the real ways to reach the team as a floating stack of link cards (support WhatsApp, sales WhatsApp, 24/7 ticket, email) around a pulsing headset. Real links, so not aria-hidden. |
| `components/art/datacenter.blade.php` | Sky-tinted "Indian data center" band: server rack + network topology illustrations, facility facts (config('ambition.home.datacenter')) and the software stack as chips. |
| `components/art/empty-cart.blade.php` | Light illustration for the empty cart: a shopping bag with a server and a globe waiting to go in. |
| `components/art/inbox.blade.php` | Webmail inbox preview for the email page (light), with authentication checks. Example messages. |
| `components/art/iops-chart.blade.php` | 4K random-read IOPS by storage type: one series, three bars, NVMe highlighted in the cobalt-to-indigo brand gradient, others neutral slate. Typical single-drive figures from enterprise drive spec sheets; it is NOT a p… |
| `components/art/legal-doc.blade.php` | Hero illustration for the legal pages: a policy sheet on a small stack, its key points ticking in one by one, a round stamp and a small note card floating beside it. Decorative (aria-hidden): the page text is the cont… |
| `components/art/lscache-panel.blade.php` | Interactive LiteSpeed Cache plugin preview (light). Each optimisation is a real checkbox feeding the same speed model as the hero (resources/js/ui.js). Illustrative figures, labelled on the card. |
| `components/art/network-topology.blade.php` | Network topology: the brand data center linked to Indian metros and upstream networks. Metro positions are a loose geographic arrangement, deliberately NOT a map outline. Packet flow is a CSS dash animation (stopped b… |
| `components/art/panel-showcase.blade.php` | "Migration & control panel" showcase: accessible tabs (resources/js/ui.js) with a mock UI per tab. Tab titles/descriptions: config('ambition.home.showcase'). Mock UIs use example data and say so. Without JS every pane… |
| `components/art/sales-chat.blade.php` | Sales hero: an example WhatsApp-style chat with the sales team (messages appear one by one, then a typing indicator). Labelled "Example"; decorative (aria-hidden). Lines come from ambition.sales.chat. |
| `components/art/server-rack.blade.php` | Decorative server rack (SVG), light: white-to-sky panels with sky borders, cobalt/indigo/emerald LEDs and meters. Hex values mirror the palette tokens (paper, cloud, cloud-deep, line, line-sky, line-strong, cobalt, in… |
| `components/art/speed-visualizer.blade.php` | Interactive "server stack & speed" card (light glass). Each layer is a real checkbox; switching it off adds back the time it saves. Figures are an ILLUSTRATIVE model from config('ambition.home.speed'), and the card sa… |
| `components/art/status-pulse.blade.php` | Status hero: radar pulse around a status mark, the 30-day uptime figure and the services from ambition.status. Real data only (config), decorative copy of the list below (aria-hidden). |


### Components: dns (3)
| View | Notes |
|---|---|
| `components/dns/nameservers.blade.php` | Nameservers the domain must use, with copy buttons and the live lookup result (DnsManager::nameserverStatus). |
| `components/dns/record-form.blade.php` | Add / edit one DNS record in a modal (included by zone-editor). |
| `components/dns/zone-editor.blade.php` | DNS zone editor (client and admin). Records list with type filter + search, add / edit in modal dialogs (native popover, no JS needed), type-aware hints, Cloudflare proxy toggle, export. routes: route-name prefix with… |


### Components: domains (1)
| View | Notes |
|---|---|
| `components/domains/ns-status.blade.php` | Components › domains › ns status |


### Components: form (2)
| View | Notes |
|---|---|
| `components/form/billing-fields.blade.php` | Name, contact and billing address, as a GST invoice needs them (BillingDetailsRequest validates). Indian addresses choose a GST state, then a city of that state (or type one), and the PIN code must be in that state; e… |
| `components/form/field.blade.php` | Labelled input with its validation error (kept for older views). Delegates to x-ui.field; extra attributes go on the <input>. |


### Components: home (1)
| View | Notes |
|---|---|
| `components/home/hero.blade.php` | Homepage hero (centred). A component so a theme can replace just the hero (resources/themes/{slug}/views/components/home/hero.blade.php) and keep the rest of the homepage. The domain search sits in the middle at full … |


### Components: icon (4)
| View | Notes |
|---|---|
| `components/icon/check.blade.php` | Components › icon › check |
| `components/icon/chevron.blade.php` | Components › icon › chevron |
| `components/icon/cross.blade.php` | Components › icon › cross |
| `components/icon/eye.blade.php` | Show / hide password eye (owner 2026-12-25): an arc over a ring; `off` adds the line through it. |


### Components: product (13)
| View | Notes |
|---|---|
| `components/product/architecture.blade.php` | Layered infrastructure stack, top (what visitors touch) to bottom (hardware), with the server rack illustration. Sky-tinted band. layers: [[name, detail, lucide icon?], ...] |
| `components/product/compare.blade.php` | Full technical comparison matrix for a pricing group: 1. headline specs (plan `specs`), 2. server resources (plan `resources`), 3. feature rows (config 'compare'). All values come from PricingService; prices in the he… |
| `components/product/cross-sell.blade.php` | "Complete your setup": cards for other products with a live "from" price. items: product group keys (config ambition_pricing groups) and/or 'domains' / 'transfer'. |
| `components/product/faq-section.blade.php` | FAQ band: heading + contact prompt on the left, accordion on the right, plus FAQPage JSON-LD. |
| `components/product/hero-cta.blade.php` | Hero actions: "See plans" button + live "from" price for a group (PricingService). Slot = extra buttons. |
| `components/product/ladder.blade.php` | "Where this product fits": three product groups side by side, the current one marked "You are here". items: [[group, when, why, lucide icon], ...]; current = this page's group (links to #plans). Prices from PricingSer… |
| `components/product/plans.blade.php` | Plan cards for one pricing group, with billing-cycle toggle. Everything priced through PricingService. carousel: one swipeable row with previous / next arrows and a plan counter (ui.js initCarousels), like the live am… |
| `components/product/schema.blade.php` | Schema.org Product + AggregateOffer for a pricing group, priced from PricingService in the default currency. |
| `components/product/setup-links.blade.php` | One-click app setup links for a plan card (config ambition.setup_links.{group}, built by App\Support\SetupLinks); renders nothing for other groups. AI Agent VPS: "Setup n8n / Hermes / OpenClaw / AI Bundle" open the sa… |
| `components/product/steps.blade.php` | A real sequence (migration, staging, transfer), so numbered markers are meaningful here. steps: [[title, detail, lucide icon?], ...]. surface: bg-paper / bg-cloud. |
| `components/product/use-cases.blade.php` | "Made for what you're building": items [[icon, title, text], ...] from config('ambition.products.{key}.use_cases'). |
| `components/product/vps-card.blade.php` | One VPS plan card (live ambitionhost.in layout: region + storage chips, name, monthly price, specs, order). |
| `components/product/why-us.blade.php` | "Why choose {brand}" cards. set = a key of config('ambition.why_us') (hosting, domains, vps, managed, email). stats: show the trust strip (uptime, support, data center) from config('ambition.trust'). surface: bg-paper… |


### Components: ticket (2)
| View | Notes |
|---|---|
| `components/ticket/attachments-input.blade.php` | File picker for ticket attachments (validated by TicketService::attachmentRules()). |
| `components/ticket/attachments.blade.php` | Files on a ticket message. $route: dashboard.tickets.attachment (client) or admin.tickets.attachment (staff). |


### Components: ui (42)
| View | Notes |
|---|---|
| `components/ui/alert.blade.php` | Alert (shadcn/ui alert): an inline callout with an icon, optional title and description (slot). variant: default / info / success / warning / destructive. icon overrides the variant icon (icon=false hides it). destruc… |
| `components/ui/avatar.blade.php` | Avatar (shadcn/ui avatar): image when `src` is set, otherwise up to two initials from `name`. size: sm / default / lg. variant: gradient (cobalt→indigo, white text; staff) / soft (cobalt tint; clients). <x-ui.avatar :… |
| `components/ui/badge.blade.php` | Badge (shadcn/ui badge) on the status-pill colours: tint background, *-strong text (bright shades are dots only). variant: default (cobalt tint) / solid (cobalt, white text) / secondary / outline / success / warning /… |
| `components/ui/breadcrumb.blade.php` | Breadcrumb (shadcn/ui breadcrumb). :items = [[label, url], …, [label]]; the last item is the current page. <x-ui.breadcrumb :items="[['Clients', route('admin.clients')], [$client->name]]" /> |
| `components/ui/button.blade.php` | Button (shadcn/ui button). Renders <a> when `href` is given, otherwise <button> (type defaults to "submit", like HTML). variant: default (solid cobalt) / primary (cobalt→indigo CTA gradient) / secondary (cobalt tint) … |
| `components/ui/card/action.blade.php` | Card action: buttons/links placed top-right in the card header. |
| `components/ui/card/content.blade.php` | Card body. flush=true removes the side padding (tables). |
| `components/ui/card/description.blade.php` | Card description: one muted line under the title. |
| `components/ui/card/footer.blade.php` | Card footer: actions row with a hairline above. |
| `components/ui/card/header.blade.php` | Card header: title + description, with an optional x-ui.card.action on the right. `border` adds a hairline under it. |
| `components/ui/card/index.blade.php` | Card (shadcn/ui card): white panel, sky hairline, soft blue elevation. Either use the sub-components (x-ui.card.header / .title / .description / .action / .content / .footer) or the shorthand props `title`, `descripti… |
| `components/ui/card/title.blade.php` | Card title (h2 by default; `as` changes the heading level). |
| `components/ui/checkbox.blade.php` | Checkbox (native input, shadcn/ui look). With `label` (and optional `description`) it renders the whole row; without, just the box. Attributes go on the <input>. Pair with a hidden input if the unchecked value must po… |
| `components/ui/dialog/confirm.blade.php` | Confirm dialog (shadcn/ui alert-dialog) for destructive or irreversible actions: posts a form when confirmed. Props: id, title, action (URL), method (POST / PUT / PATCH / DELETE / GET), confirm (button label), variant… |
| `components/ui/dialog/index.blade.php` | Dialog (shadcn/ui dialog) on native <dialog>: modal top layer, focus trapped, Esc closes, focus returns to the opener. Open with any element carrying data-dialog-open="{id}" (ui-kit.js); close with data-dialog-close, … |
| `components/ui/dropdown/index.blade.php` | Dropdown menu (shadcn/ui dropdown-menu) on the native popover API: the trigger works without JS; ui-kit.js places the menu under the trigger (align start / end), focuses the first item and adds Arrow / Home / End keys… |
| `components/ui/dropdown/item.blade.php` | Dropdown item: <a> with href, otherwise <button> (type="button" unless you pass type="submit" inside a form). icon: Lucide name; shortcut: hint on the right; variant="destructive" paints it red; disabled greys it out. |
| `components/ui/dropdown/label.blade.php` | Dropdown group heading (not focusable). |
| `components/ui/dropdown/separator.blade.php` | Hairline between dropdown groups. |
| `components/ui/empty-state.blade.php` | Empty state: icon chip, title, one line of help and an optional `actions` slot (or the default slot). <x-ui.empty-state icon="globe" title="No domains yet" description="Search for a name to get started."> <x-ui.button… |
| `components/ui/field.blade.php` | Form field: label + control + hint + validation error, wired with aria-invalid / aria-describedby. With an empty slot it renders the control from `type`: any input type, "textarea" or "select" (with :options). With a … |
| `components/ui/input.blade.php` | Text input (shadcn/ui input). Every attribute goes on the <input>. `icon` puts a Lucide icon inside on the left, `invalid` (or aria-invalid) turns the border and focus ring red. Use x-ui.field for label + hint + error… |
| `components/ui/kbd.blade.php` | Keyboard key hint (shadcn/ui kbd): <x-ui.kbd>/</x-ui.kbd>. |
| `components/ui/label.blade.php` | Form label (shadcn/ui label). `for` links it to a control; `required` adds a red asterisk (screen readers rely on the control's `required`). <x-ui.label for="email" required>Email</x-ui.label> |
| `components/ui/list-search.blade.php` | Small GET search above a long list (client domains, services...). Keeps the other query values (another tab's search or page) and drops this list's page so a new search starts at page 1. `anchor` reopens a hash tab af… |
| `components/ui/page-header.blade.php` | Page header for client/admin pages: a soft colour banner (owner, 2026-12-12) with optional breadcrumb, h1 title, description and an `actions` slot (right on wide screens, below on phones). With `icon` the title gets a… |
| `components/ui/pagination.blade.php` | Pagination for a Laravel paginator (renders the shared view vendor/pagination/ui, also the app default for ->links()). <x-ui.pagination :paginator="$invoices" /> |
| `components/ui/partials/toast.blade.php` | One toast (x-ui.toaster). $tone good / warn / bad / info. |
| `components/ui/progress.blade.php` | Progress / usage meter (shadcn/ui progress). value of max; level auto turns amber at 80% and red at 95% (pass level="good/warn/bad" to force it, auto=false to keep cobalt). label + showValue render a caption row. <x-u… |
| `components/ui/radio.blade.php` | Radio (native input, shadcn/ui radio-group item). Group them in a <fieldset> with a <legend>. variant="card" renders a selectable tile (border turns cobalt when checked). <x-ui.radio name="cycle" value="annually" labe… |
| `components/ui/select.blade.php` | Native <select> styled like shadcn/ui select (keeps native keyboard, mobile pickers and form posting). Either pass :options (value => label, or value => [group label => [value => label]]) + :selected + placeholder, or… |
| `components/ui/separator.blade.php` | Separator (shadcn/ui separator). orientation: horizontal / vertical. decorative (default) hides it from screen readers. |
| `components/ui/sheet.blade.php` | Sheet (shadcn/ui sheet): a side drawer on native <dialog> (focus trap, Esc, backdrop click closes). Same open/close hooks as x-ui.dialog: data-dialog-open="{id}" / data-dialog-close. side: left / right. Used for mobil… |
| `components/ui/skeleton.blade.php` | Skeleton placeholder (shadcn/ui skeleton) while content loads: <x-ui.skeleton class="h-4 w-40" />. Pulse stops under reduced motion. |
| `components/ui/stat.blade.php` | KPI tile: label, big value, optional delta and hint, icon chip. Renders as a link when `href` is set. tone (icon chip): cobalt / indigo / emerald / amber / danger. trend: up / down / flat (colours the delta; `good` fl… |
| `components/ui/switch.blade.php` | Switch (shadcn/ui switch) as a native checkbox with role="switch": posts like a checkbox, Space toggles it. With `label` it renders a row (label left, description below, switch right). <x-ui.switch name="auto_renew" v… |
| `components/ui/table.blade.php` | Data table (shadcn/ui table). Wraps a <table class="ui-table"> in a bordered, horizontally scrolling card. Slots: `head` (the <tr> of <th>s), default (tbody rows), optional `foot`. Right-align numbers with class="num"… |
| `components/ui/tabs/index.blade.php` | Tabs (shadcn/ui tabs, WAI-ARIA tablist). :tabs = [name => label] or [name => [label, icon, count]]; panels are x-ui.tabs.panel with the same `name`. Arrow keys / Home / End move between tabs (resources/js/ui.js initTa… |
| `components/ui/tabs/panel.blade.php` | One tab panel of x-ui.tabs (`name` matches a key of the parent's :tabs). |
| `components/ui/textarea.blade.php` | Multi-line text (shadcn/ui textarea). Slot = initial value (or pass :value). Attributes go on the <textarea>. <x-ui.textarea name="message" rows="5">{{ old('message') }}</x-ui.textarea> |
| `components/ui/toaster.blade.php` | Toaster (shadcn/ui sonner): one fixed stack bottom-right for session messages (status, success, warning, error) and for toasts raised from JS: window.uiToast('Copied', { tone: 'good' / 'warn' / 'bad' / 'info', title }… |
| `components/ui/tooltip.blade.php` | Tooltip (shadcn/ui tooltip, CSS only): shows `text` on hover and keyboard focus. ui-kit.js links it to the first focusable element in the slot with aria-describedby. side: top / bottom / right. Never put essential inf… |


### Components: vps (1)
| View | Notes |
|---|---|
| `components/vps/panel.blade.php` | The live VPS control panel (status, power, telemetry, console, root password, OS reinstall), shared by the client page (dashboard/vps/show) and the staff screen (admin/services/show). $routes names the endpoints: ['st… |


### Client area (25)
| View | Notes |
|---|---|
| `dashboard/account.blade.php` | Dashboard › account |
| `dashboard/domains/index.blade.php` | Dashboard › domains › list |
| `dashboard/domains/renew.blade.php` | Dashboard › domains › renew |
| `dashboard/domains/show.blade.php` | Dashboard › domains › detail page |
| `dashboard/index.blade.php` | Dashboard › list |
| `dashboard/invoices/index.blade.php` | Dashboard › invoices › list |
| `dashboard/invoices/show.blade.php` | GST invoice. Unpaid: "Proforma invoice" (no tax invoice number yet). Paid: "Tax invoice" with the sequential financial-year number, when we have a GSTIN; without one it is titled "Invoice". Print / Save as PDF uses th… |
| `dashboard/mcp.blade.php` | Dashboard › mcp |
| `dashboard/order.blade.php` | Dashboard › order |
| `dashboard/quotes/index.blade.php` | Dashboard › quotes › list |
| `dashboard/quotes/show.blade.php` | Dashboard › quotes › detail page |
| `dashboard/search.blade.php` | Dashboard › search |
| `dashboard/security.blade.php` | Dashboard › security |
| `dashboard/servers/show.blade.php` | Dashboard › servers › detail page |
| `dashboard/services/index.blade.php` | Dashboard › services › list |
| `dashboard/services/show.blade.php` | Dashboard › services › detail page |
| `dashboard/tickets/create.blade.php` | Dashboard › tickets › create page |
| `dashboard/tickets/index.blade.php` | Dashboard › tickets › list |
| `dashboard/tickets/show.blade.php` | Dashboard › tickets › detail page |
| `dashboard/transfers.blade.php` | Dashboard › transfers |
| `dashboard/usdt/invoice.blade.php` | Dashboard › usdt › invoice |
| `dashboard/usdt/show.blade.php` | Dashboard › usdt › detail page |
| `dashboard/vps/index.blade.php` | Dashboard › vps › list |
| `dashboard/vps/show.blade.php` | Dashboard › vps › detail page |
| `dashboard/wallet.blade.php` | Dashboard › wallet |


### docs (2)
| View | Notes |
|---|---|
| `docs/index.blade.php` | Docs › list |
| `docs/show.blade.php` | Docs › detail page |


### Error pages (6)
| View | Notes |
|---|---|
| `errors/404.blade.php` | Errors › 404 |
| `errors/419.blade.php` | Errors › 419 |
| `errors/429.blade.php` | Errors › 429 |
| `errors/500.blade.php` | Errors › 500 |
| `errors/503.blade.php` | Errors › 503 |
| `errors/layout.blade.php` | Error pages (404, 419, 500, 503). Standalone on purpose: it renders without the web middleware, the session, the database or the active theme, so an error never cascades into a second one. Light canvas, kit card, real… |


### Hosting product pages (8)
| View | Notes |
|---|---|
| `hosting/agency.blade.php` | Agency hosting (/hosting/agency): cPanel accounts for an agency's clients. Copy: config('ambition.products.agency'), plans and prices: PricingService (group "agency", edited in /admin/pricing). |
| `hosting/agent-vps.blade.php` | AI Agent VPS (/ai-vps; the live URL /agent-hosting 301s here): self-managed VPS plans for AI agent and workflow tools. Copy: config('ambition.products.agent'), prices: PricingService (group "agent"). The tools are ind… |
| `hosting/cloud.blade.php` | Hosting › cloud |
| `hosting/managed-vps.blade.php` | Hosting › managed vps |
| `hosting/shared.blade.php` | Hosting › shared |
| `hosting/unlimited.blade.php` | Hosting › unlimited |
| `hosting/vps.blade.php` | Hosting › vps |
| `hosting/wordpress.blade.php` | Hosting › wordpress |


### GST invoice document (2)
| View | Notes |
|---|---|
| `invoices/document.blade.php` | The invoice (client area and admin), laid out like the owner's WHMCS invoice (2026-12-30) and printed on one page. Only what is on that invoice is printed; the seller follows Invoice::isGst(). The PDF twin is App\Serv… |
| `invoices/mass-pay.blade.php` | A combined "Pay all" payment. Not a tax document: each invoice it pays keeps its own GST invoice and number. Needs $invoice and $linkRoute. |


### Page layouts (header, footer, shells) (6)
| View | Notes |
|---|---|
| `layouts/admin.blade.php` | Admin panel shell (standalone, no marketing header), shadcn "sidebar-07" on the UI kit: grouped sidebar that collapses to an icon rail on lg (saved per browser) and is an off-canvas sheet below lg; top bar with breadc… |
| `layouts/app.blade.php` | Master layout: sticky glass mega-menu header + enterprise footer. RULE (zero broken links): every href is route('...') for a route that exists in routes/web.php. Menu content is built from PricingService groups + conf… |
| `layouts/client.blade.php` | Client portal shell (UI kit, same family as the admin shell but lighter): sidebar that collapses to an icon rail on lg and is an off-canvas sheet below lg, top bar (global search, currency, cart, support PIN, notifica… |
| `layouts/document.blade.php` | Long-form text pages (legal, about). Set $title, $intro, $updated (and $cta = a key of ambition.cta) and fill section('document'). |
| `layouts/partials/head.blade.php` | <head> contents shared by the site, client and admin layouts: SEO meta, Organization JSON-LD, pricing boot, theme assets. |
| `layouts/partials/menu-panels.blade.php` | Product mega-menu panels for the given $keys (hosting, cloud, security). Data from the layout: $menu, $productLink, $icons (Lucide names, config ambition.group_icons). |


### Legal pages (4)
| View | Notes |
|---|---|
| `legal/aup.blade.php` | DRAFT: have a lawyer review before launch. |
| `legal/privacy.blade.php` | Wording copied as is from the live site (ambitionhost.in/privacy.php). Brand and emails come from config. |
| `legal/refund.blade.php` | The 30-day section is the owner's own text, word for word (2026-12-29); it replaced the 7-day / existing-customer cases. The rest is the live site's wording. |
| `legal/terms.blade.php` | Wording copied as is from the live site (ambitionhost.in/terms.php). Brand and emails come from config. |


### Email templates (21)
| View | Notes |
|---|---|
| `mail/domain-purchased.blade.php` | Mail › domain purchased |
| `mail/domain-team-alert.blade.php` | Mail › domain team alert |
| `mail/email-service-ready.blade.php` | Mail › email service ready |
| `mail/email-verification-code.blade.php` | Mail › email verification code |
| `mail/hosting-ready.blade.php` | Mail › hosting ready |
| `mail/inquiry-received.blade.php` | Mail › inquiry received |
| `mail/invoice-reminder.blade.php` | Mail › invoice reminder |
| `mail/invoice.blade.php` | Mail › invoice |
| `mail/one-time-code.blade.php` | Mail › one time code |
| `mail/order-confirmation.blade.php` | Mail › order confirmation |
| `mail/order-received.blade.php` | Mail › order received |
| `mail/overdue-renewals-alert.blade.php` | Mail › overdue renewals alert |
| `mail/payment-receipt.blade.php` | Mail › payment receipt |
| `mail/plain-custom.blade.php` | Mail › plain custom |
| `mail/service-transfer.blade.php` | Mail › service transfer |
| `mail/staff-alert.blade.php` | Mail › staff alert |
| `mail/staff-invite.blade.php` | Mail › staff invite |
| `mail/ticket-replied.blade.php` | Mail › ticket replied |
| `mail/ticket-updated.blade.php` | Mail › ticket updated |
| `mail/vps-login-ready.blade.php` | Mail › vps login ready |
| `mail/vps-ready.blade.php` | Mail › vps ready |


### mcp (2)
| View | Notes |
|---|---|
| `mcp/authorize.blade.php` | OAuth consent for the client MCP (owner 2026-12-18): what the app can do, the two optional rights (ticked once, here; unticked = not allowed) and what AI apps can never do. |
| `mcp/problem.blade.php` | Mcp › problem |


### mcp-pages (2)
| View | Notes |
|---|---|
| `mcp-pages/guide.blade.php` | /mcp-server/{slug} (owner 2026-12-18): one step-by-step MCP guide per AI app. Copy: config('mcp_guides.guides'). |
| `mcp-pages/index.blade.php` | /mcp-server (owner 2026-12-18): the MCP landing page. Copy: config('mcp_guides.landing') via McpPageController. |


### Company and domain pages (9)
| View | Notes |
|---|---|
| `pages/about.blade.php` | Pages › about |
| `pages/contact.blade.php` | Pages › contact |
| `pages/domain-pricing.blade.php` | Pages › domain pricing |
| `pages/domain-transfer.blade.php` | Pages › domain transfer |
| `pages/domains.blade.php` | Pages › domains |
| `pages/offers.blade.php` | Pages › offers |
| `pages/partials/domain-prices.blade.php` | Register / renew / transfer price of every extension: on /domains and on its own page /domains/pricing. Needs $tlds. |
| `pages/sales.blade.php` | Pages › sales |
| `pages/status.blade.php` | Pages › status |


### partials (2)
| View | Notes |
|---|---|
| `partials/impersonation-bar.blade.php` | Shown while staff are signed in as this client from the admin ("Log in as client", App\Support\Impersonation). |
| `partials/security.blade.php` | Two-step sign-in cards, shared by the client area (dashboard.security) and the admin (admin.security). $routes = route name prefix. |


### Email / workspace product pages (2)
| View | Notes |
|---|---|
| `products/email.blade.php` | Products › email |
| `products/workspace.blade.php` | Products › workspace |


### seo (1)
| View | Notes |
|---|---|
| `seo/sitemap.blade.php` | Seo › sitemap |


### vendor (2)
| View | Notes |
|---|---|
| `vendor/pagination/simple-ui.blade.php` | Simple (Previous / Next) pagination in the UI kit look (Paginator::defaultSimpleView). |
| `vendor/pagination/ui.blade.php` | Default pagination view (AppServiceProvider: Paginator::defaultView('pagination::ui')), shadcn/ui pagination look: "Showing x to y of z", Previous, numbered pages with ellipses, Next. Works for length-aware paginators… |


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
| `resources/js/ui-kit.js` |
| `resources/js/ui.js` |
| `resources/css/app.css` |


## 8. Scheduled jobs and commands
| File | What it does |
|---|---|
| `app/Console/Commands/AdminUser.php` | Creates a staff account or changes a user's role (the first administrator is made here). |
| `app/Console/Commands/CaptchaOff.php` | Recovery from the shell when nobody can sign in (for example the keys were deleted at Google). |
| `app/Console/Commands/CheckNameservers.php` | Looks up the live nameservers of client domains, oldest check first, a batch per run (scheduler: every 30 minutes). |
| `app/Console/Commands/Concerns/RecordsHeartbeat.php` | Wraps a scheduled command so /admin can show when it last ran and whether it worked (cron health). |
| `app/Console/Commands/InvoiceSetup.php` | Saves the seller details printed on invoices (same as Settings > Brand). They stay in the database, never in git. "/" starts a new line. |
| `app/Console/Commands/ProcessOverdue.php` | Overdue automation, run daily (days counted after the invoice's due date, config billing.automation): - renewal invoices (raised by the client with Renew) with suspend_unpaid off, the default (owner 2026-12-28): one s… |
| `app/Console/Commands/ProvisionPaid.php` | Every minute: makes the account of paid orders still waiting although their plan is Automatic (PaidSetups). |
| `app/Console/Commands/RemindPendingOrders.php` | Telegram reminder for every PAID order that still has a service or domain not active (pending, failed setup, VPS not linked, domain waiting for the domain team), at most once per reminder interval (admin settings, def… |
| `app/Console/Commands/RenewalsDigest.php` | Daily Telegram summary of today's renewals: unpaid invoices due, domains expiring, services due (team chat). |
| `app/Console/Commands/SendExpiryReminders.php` | Daily expiry emails for domains and services; running it again the same day sends nothing twice. |
| `app/Console/Commands/SyncDomains.php` | Pulls expiry date, lock and nameservers from the registrar for every live domain on a connected registrar. |
| `app/Console/Commands/ThemeUse.php` | Lists themes or activates one from the shell (recovery if a theme breaks the site): php artisan theme:use default |
| `app/Console/Commands/UsdtCheck.php` | Every minute: reads the public chains while a USDT payment is open, and credits the ones that arrived. |
| `app/Console/Commands/UsdtSetup.php` | The same as Payment gateways > USDT, from the shell: the addresses go into the database, never into the code or git. |
| `app/Console/Commands/WhmcsImport.php` | php artisan whmcs:import [--chunk=500] [--dry-run] [--only=clients,services] [--products] [--map="pid:plan-slug,..."] |
| `app/Console/Commands/WhmcsSync.php` | php artisan whmcs:sync [--force] [--full] |
| `app/Console/Commands/WhmcsVerify.php` | php artisan whmcs:verify [--client=email or WHMCS client id] [--credit] |


Production cron: `* * * * * php artisan schedule:run` (expiry mails, overdue, domain sync, WHMCS sync, USDT, order reminders, queue worker).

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
| `config/docs.php` |
| `config/email_providers.php` |
| `config/filesystems.php` |
| `config/fraud.php` |
| `config/india.php` |
| `config/logging.php` |
| `config/mail.php` |
| `config/mcp_guides.php` |
| `config/notify.php` |
| `config/permissions.php` |
| `config/queue.php` |
| `config/registrars.php` |
| `config/services.php` |
| `config/session.php` |
| `config/usdt.php` |
| `config/virtualization.php` |
| `config/whmcs.php` |


## 10. Automated tests (638)
| Test file | Tests |
|---|---|
| `tests/Feature/Admin/AdminDomainsTest.php` | 7 |
| `tests/Feature/Admin/AdminLoginTest.php` | 5 |
| `tests/Feature/Admin/AdminOpenTicketTest.php` | 4 |
| `tests/Feature/Admin/AdminProfileTest.php` | 3 |
| `tests/Feature/Admin/AdminSecurityAndNewClientTest.php` | 3 |
| `tests/Feature/Admin/AdminTest.php` | 10 |
| `tests/Feature/Admin/AdvancedSearchTest.php` | 2 |
| `tests/Feature/Admin/CancelDeleteRenameTest.php` | 4 |
| `tests/Feature/Admin/ClientIdentityTest.php` | 6 |
| `tests/Feature/Admin/ClientLogTest.php` | 5 |
| `tests/Feature/Admin/DomainMappingTest.php` | 4 |
| `tests/Feature/Admin/DomainYearsTest.php` | 2 |
| `tests/Feature/Admin/HighScaleAdminOpsTest.php` | 4 |
| `tests/Feature/Admin/InactiveServersTest.php` | 1 |
| `tests/Feature/Admin/InvoiceEditTest.php` | 5 |
| `tests/Feature/Admin/LoginAsClientTest.php` | 2 |
| `tests/Feature/Admin/LongListsTest.php` | 4 |
| `tests/Feature/Admin/ManualInvoiceTest.php` | 4 |
| `tests/Feature/Admin/Milestone3CommunicationAndPdfTest.php` | 5 |
| `tests/Feature/Admin/OrderGateTest.php` | 5 |
| `tests/Feature/Admin/OrdersTest.php` | 17 |
| `tests/Feature/Admin/PaymentGatewaysAdminTest.php` | 6 |
| `tests/Feature/Admin/PaymentProofsAndWalletTest.php` | 3 |
| `tests/Feature/Admin/ProductPricingTest.php` | 3 |
| `tests/Feature/Admin/SalesReportTest.php` | 4 |
| `tests/Feature/Admin/SaluteHostReportTest.php` | 2 |
| `tests/Feature/Admin/ServerListTest.php` | 1 |
| `tests/Feature/Admin/ServiceDetailsTest.php` | 1 |
| `tests/Feature/Admin/SmtpSettingsTest.php` | 2 |
| `tests/Feature/Admin/StaffAccountsTest.php` | 3 |
| `tests/Feature/Admin/StaffRolesTest.php` | 10 |
| `tests/Feature/Admin/SuspensionCheckTest.php` | 8 |
| `tests/Feature/Admin/ThemeTest.php` | 6 |
| `tests/Feature/Admin/TicketOrderAndSwitchTest.php` | 3 |
| `tests/Feature/Admin/WhmcsClosingTest.php` | 19 |
| `tests/Feature/Admin/WhmcsImportTest.php` | 26 |
| `tests/Feature/Admin/WinBackAndFraudTest.php` | 4 |
| `tests/Feature/AgentVpsTest.php` | 6 |
| `tests/Feature/Automation/AutomationTest.php` | 8 |
| `tests/Feature/Automation/DomainBlueprintTest.php` | 8 |
| `tests/Feature/Automation/DomainBuyingAndHostingTest.php` | 9 |
| `tests/Feature/Automation/OrderAlertsTest.php` | 10 |
| `tests/Feature/Automation/RegistrarDriversBatchATest.php` | 16 |
| `tests/Feature/Automation/RegistrarDriversBatchBTest.php` | 17 |
| `tests/Feature/Automation/RegistrarPolicyTest.php` | 8 |
| `tests/Feature/Automation/RenewalDigestTest.php` | 2 |
| `tests/Feature/Automation/ServerAuthTest.php` | 8 |
| `tests/Feature/Billing/AuthTest.php` | 8 |
| `tests/Feature/Billing/BillingBlueprintTest.php` | 5 |
| `tests/Feature/Billing/CartCouponTest.php` | 11 |
| `tests/Feature/Billing/CheckoutTest.php` | 10 |
| `tests/Feature/Billing/ClientAreaTest.php` | 9 |
| `tests/Feature/Billing/ClientPortalTest.php` | 6 |
| `tests/Feature/Billing/ExpiryRemindersTest.php` | 6 |
| `tests/Feature/Billing/InvoiceKindTest.php` | 9 |
| `tests/Feature/Billing/OrderFlowTest.php` | 26 |
| `tests/Feature/Billing/PaymentEdgeCasesTest.php` | 10 |
| `tests/Feature/Billing/PaymentGatewayTest.php` | 5 |
| `tests/Feature/Billing/RecurringAmountTest.php` | 3 |
| `tests/Feature/Billing/RefundDueAndPromoTest.php` | 5 |
| `tests/Feature/Billing/RefundsAndQuotesTest.php` | 3 |
| `tests/Feature/Billing/TransferAndTwoStepTest.php` | 6 |
| `tests/Feature/Billing/TransferMailFailureTest.php` | 1 |
| `tests/Feature/Billing/TransferPageDomainsOnlyTest.php` | 1 |
| `tests/Feature/Billing/UsdtTest.php` | 9 |
| `tests/Feature/Billing/WalletTest.php` | 9 |
| `tests/Feature/CatalogueTest.php` | 12 |
| `tests/Feature/CompressResponseTest.php` | 2 |
| `tests/Feature/ContactEmailsTest.php` | 3 |
| `tests/Feature/CookieBarTest.php` | 1 |
| `tests/Feature/CurrencyAndCartTest.php` | 8 |
| `tests/Feature/CurrencyTest.php` | 15 |
| `tests/Feature/Dns/DnsManagerTest.php` | 13 |
| `tests/Feature/DocsTest.php` | 1 |
| `tests/Feature/DomainSearchSettingsTest.php` | 10 |
| `tests/Feature/EmailFormatTest.php` | 5 |
| `tests/Feature/Email/ResellerClubEmailTest.php` | 10 |
| `tests/Feature/JsonLdTest.php` | 1 |
| `tests/Feature/LightThemeTest.php` | 4 |
| `tests/Feature/LongestValuesTest.php` | 5 |
| `tests/Feature/Mcp/McpActionsTest.php` | 10 |
| `tests/Feature/Mcp/McpTest.php` | 7 |
| `tests/Feature/OldClientAddressTest.php` | 2 |
| `tests/Feature/OverhaulTest.php` | 6 |
| `tests/Feature/PagesAndAuthTest.php` | 5 |
| `tests/Feature/PhaseThreeTest.php` | 8 |
| `tests/Feature/PricingServiceTest.php` | 5 |
| `tests/Feature/RefundPolicyTest.php` | 1 |
| `tests/Feature/RouteAuditTest.php` | 1 |
| `tests/Feature/SavedDatesTest.php` | 3 |
| `tests/Feature/Security/ArrayInputTest.php` | 3 |
| `tests/Feature/Security/LoginAttackTest.php` | 7 |
| `tests/Feature/Security/LoginCaptchaTest.php` | 7 |
| `tests/Feature/Security/LoginSecurityTest.php` | 5 |
| `tests/Feature/Security/SecurityHeadersBaselineTest.php` | 1 |
| `tests/Feature/Security/SessionEndTest.php` | 8 |
| `tests/Feature/ServerAddressTest.php` | 2 |
| `tests/Feature/Vps/KvmDriverTest.php` | 3 |
| `tests/Feature/Vps/ManualVpsHandoverTest.php` | 1 |
| `tests/Feature/Vps/SshServerPanelTest.php` | 4 |
| `tests/Feature/Vps/VpsControlTest.php` | 9 |
| `tests/Feature/Vps/VpsProvisioningTest.php` | 10 |
| `tests/Feature/WhiteLabelTest.php` | 3 |


## 11. What is left

| # | Task | Who |
|---|---|---|
| 1 | Live checks from the table in section 1 | Owner + developer |
| 2 | Closing WHMCS: `WHMCS-MIGRATION.md` step 9 | Owner + developer |
| 3 | Permanent audit log on a subdomain | Planned |
| 4 | WHMCS features that are not here: database backup command, old ticket attachments, mail replies into tickets, saved replies and private staff notes, disk / bandwidth usage of cPanel accounts, extra contacts per client, announcements | Owner decides |

