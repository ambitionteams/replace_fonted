# AmbitionHost.in — Live Progress Tracker

> Updated at the end of every task (see `CLAUDE.md` › Handoff rule). Newest status first.

## Pending work (owner: do later) — check this list when the owner asks "what is left?"

1. **Full audit log + permanent audit log on a subdomain** (owner, 2026-12-18: "बाद में करेंगे", after testing). Plan agreed in chat:
   - Log **everything**, client and admin and system: every POST / PUT / DELETE by staff or clients automatically (who, when, IP, page,
     record, before → after, secrets redacted), logins / logouts / failed logins / 2FA, payments, ticket replies, NS / DNS changes,
     VPS power, MCP calls, cron and webhooks. Each line says **who**: client, staff (name + role), MCP app, cron or gateway webhook;
     the actor's name / email / role is copied into the line so it survives a deleted user (today `audit_logs.user_id` is nulled).
   - **Never deleted:** a separate MySQL database (cPanel) with a user that has only INSERT + SELECT, details in `.env` (not the admin,
     so a hijacked admin cannot switch it off); every line carries the hash of the previous line (hash chain), `php artisan audit:verify`
     + the viewer flag any edit or gap; optional daily copy off the server. Honest limit: root / SSH can still drop the database, but
     the chain shows it.
   - **Viewer on a subdomain** (e.g. `audit.ambitionhost.com`, cPanel subdomain → this app's `public`, AutoSSL, `Route::domain()`):
     read-only search / filters (user, client, action, date) / CSV export, no edit or delete anywhere, own sign-in with 2FA.
   - **Open questions for the owner:** subdomain name; who may open it (only the owner or all Administrators).
2. Load balancing (owner, 2026-12-18: not now). When needed: Cloudflare first; later ticket uploads on shared storage (S3-style) and
   the scheduler on one server only, so 2+ app servers can sit behind a load balancer (sessions / cache / queue are already in the DB).
3. Check with the owner: WordPress plan specs say 14 / 30 restore points, the owner says backups are kept 7 days.
4. Server log 2026-12-18: `Namecheap namecheap.domains.getInfo failed: Domain is invalid` (domain sync) — find which domain (wrong name
   or not in that Namecheap account) and fix its registrar / mapping.
5. Try the client MCP live once (switch on at Settings > AI assistants, add the connector in Claude / ChatGPT) and adjust the docs steps.
6. Docs facts still unknown: who adds MX records for business email, the VPS OS list.

> Plain overview in Hindi (what exists, what is done, what is left): `notes/HANDOFF.md`. Update it together with this file.

## Current status

### 2027-01-01: Windows RDP and Residential VPS, two new pages (owner)

- **Pages:** `/windows-rdp` (`hosting.rdp`) and `/residential-vps` (`hosting.residential`) from the owner's pc.html and residential-vps.html, in our design. Plans 4 Core / 8 GB 699, 8 Core / 16 GB 1299, 16 Core / 32 GB 2599 INR a month on both; 1, 3, 6, 12 months. Migration `2027_01_01_000002`.
- **Where:** header VPS menu (and phone menu), home product tiles, footer Hosting, VPS page (cross-sell), client Order page, sitemap, help article `/docs/windows-rdp`.
- **Order to login:** our cart (not WhatsApp); paid orders wait for staff; the service page form hands over SSH or Remote Desktop; the client sees computer address, username, Show password and how to connect.
- **Refund (owner 2027-01-01):** Windows RDP and Residential VPS are non-refundable once active; said on both pages, the FAQ and the help docs.
- **Captcha box (owner 2027-01-01):** the frame is exactly as wide as Google's own box, no empty space and no shield icon, on every form (`x-captcha`). Refund policy and terms now name Windows RDP and Residential VPS as non-refundable.
- **GST computation for CA (owner 2027-01-02):** `/{admin}/reports/gst` (`GstSheet`, `GstSheetFile`, `GstSheetController`, `gst:check`): one month of paid GST invoices on screen and as .xlsx in the owner's layout, with three checks. Next step (owner): pull, `php artisan optimize`, `php artisan gst:check 2026-12 --list`, compare with his own sheet.
- **Captcha look and RDP guide (owner 2027-01-02):** `x-captcha` wears the owner's sample: our face over Google's real checkbox (clicks go through; it comes off when Google does not answer). Help docs, Windows RDP: optional commands that keep the client's own drives out of the remote computer (new docs block `code` with a copy button). Next step (owner): pull, `php artisan optimize`; then `notes/OPEN-QUESTIONS.md`.
- **Full check in the browser (owner 2027-01-01):** public, client and admin pages, tickets with pictures both ways, sign-up to paid invoice, staff RDP order to login details. Two faults fixed: the staff payment forms (field `method`) did not lock their button after a click (`initBusySubmit()` in `ui-kit.js`); staff saw links their role cannot open (now plain text, guarded by `StaffRolesTest`). Next step (owner): `notes/OPEN-QUESTIONS.md`, real payment / registrar / server check, closing WHMCS.
- **USDT only adds wallet funds (owner 2027-01-01):** removed from checkout and invoices (`UsdtGateway`, `dashboard.usdt.invoice*` gone); requests opened earlier still settle. Next step: storage and bandwidth of the RDP / Residential plans from the owner.
- **Wallet and GST invoice by staff (owner 2027-01-01):** Sales and Support add wallet money again (migration `2027_01_01_000005`); with "Price + 18% GST" staff type a missing GSTIN (`OrderManager::addGstin()`) and the client gets a GST invoice. `notes/FEATURES.md` + PDF are updated with every feature.
- **Orders by staff with a transaction ID (owner 2027-01-01):** `orders.accept` for Sales and Support (migration `2027_01_01_000004`); "Payment received" in Add new order and the Accept dialog on the order page (`x-admin.payment-received`, `OrderManager::recordPayment()`); RDP / Residential VPS renewals only through the team (`admin.services.renew-paid`). Homepage section has its own picture (`art/task-night`) and the benefits of a residential IP.
- **Monthly only + homepage (owner 2027-01-01):** Windows RDP and Residential VPS are sold month by month only; `components/home/cloud-computer` (copy `ambition.cloud_computer`) took the place of the domain price section on the homepage.
- **RDP and Residential VPS through WhatsApp (owner 2027-01-01):** no website order: "Order on WhatsApp" buttons, payment and screenshot there; sales adds the client, wallet money, order; sales or support enters the login details in the admin.
- **Free domain and refund (owner 2027-01-01):** once the free domain of a yearly plan is taken, the hosting is not refundable: refund policy, terms, FAQ, help docs, `RefundPolicyTest`. Staff check it by hand before a refund. Next: owner pulls and runs `php artisan optimize`; storage / bandwidth of RDP and Residential VPS still to come.
- **Linux on request:** form on the RDP page (`POST /windows-rdp/linux`, name, email, phone, requirement), mail to the support address.
- **Sales places orders:** new permission `orders.create`, given to the Sales role by migration `2027_01_01_000003`; no price change, no Mark paid, no Accept.
- **Architecture:** groups `rdp`, `residential` in `Service::SERVER_GROUPS` + `HAND_BUILT_GROUPS`; `usesRemoteDesktop()`, `desktopAddress()`, `hasShellControl()`.
- **Next step:** owner gives storage / bandwidth and confirms that these servers are non-refundable like a VPS.

**2027-01-01 (free domain of yearly plans).** (a) New `app/Services/Cart/FreeDomains.php`, `tests/Feature/Billing/FreeDomainTest.php`; changed Cart, CartController, CheckoutController, `BillingService::createOrder()` (meta `free_service`), OrderManager (staff orders), cart / checkout / admin service and new order pages, `domain-search` ("Free for the first year"), Terms clause 19, docs. Plan cards: `components/product/free-domain` follows the cycle toggle, migration `2027_01_01_000001` takes the free domain out of taglines and feature lists. No route, new build. (b) Rule in CLAUDE.md 4a; the free line is worked out again at every read, nothing is stored in the cart. Plans bought in WHMCS are not tracked. Owner: existing invoices and their 18% GST stay untouched; Super Intelligence stays a coming soon page. (c) Next step (owner): database backup, pull, `composer install --no-dev`, `php artisan migrate --force`, `php artisan optimize`; answer `notes/OPEN-QUESTIONS.md`.

**2027-01-01 (2026 to 2027 on the website).** (a) "Last updated" of Terms and Acceptable use is 1 January 2027; sample numbers on the Business Email page and in the admin email preview are 2027. The footer year was already automatic (`date('Y')`). Real dates of old invoices, the financial year 2026-27, code notes and history stay. No route, no migration, no new build. (b) Sitemap pages opened locally: no 2026 left. The live site does not have `/super-intelligence` yet (404), so the last commits are not pulled there. (c) Next step (owner): database backup, pull, `composer install --no-dev`, `php artisan migrate --force`, `php artisan optimize`; answer `notes/OPEN-QUESTIONS.md`.

**2026-12-31 (second night audit, eight reviews).** (a) About 120 defects fixed in money, orders, provisioning, domains / DNS, security, WHMCS import, website text, admin panel, client area and mails; new `App\Support\ErrorText`, `Registrars\NameserversNotSet`, `Drivers\SetsNameserversAfterwards`, migration `2026_12_31_000001` (web addresses out of saved connection errors), `tests/Feature/Audit/*`. No new route. Tested: all 115 test files green on SQLite and on MariaDB 10.4 (750 tests, 14051 checks); guest, client and admin pages opened in a browser at phone and desktop size. (b) CLAUDE.md 4a "Night audit rules"; queue worker `--timeout=900`, `retry_after` 1200. `WhmcsImporter::VERSION` 4: the next sync reads all once. (c) Next step (owner): database backup, pull, `php artisan migrate --force`, `php artisan optimize`; answer `notes/OPEN-QUESTIONS.md`.

**2026-12-31 (Super Intelligence, coming soon).** (a) Route `super-intelligence` (`/super-intelligence`), `pages/super-intelligence`, `resources/js/horizon.js`, link in the header and the phone menu. (b) Header is on two rows below 1280px: seven items do not fit beside the logo. (c) Next step (owner): pull, `php artisan optimize`; say what Super Intelligence will be.

**2026-12-31 (Total sales and Total refund side by side; TLD prices confirmed).** (a) `SalesReport::{SOLD,refunds()}`, sales report page + CSV, dashboard revenue cards, paid sum of the invoice list. No route, no migration. (b) Before, any refund took the whole invoice out of the sales. WHMCS-refunded invoices have no credit note: counted in full on the day they were paid.
Owner: ambitionhost.in/pricings is the right TLD list; compared again the same day, 40 of 40 equal. Five more are sold here only: .org.in .firm.in .dev .app .cloud. (c) Next step (owner): pull, `php artisan optimize`, then the live tests (gateways, registrars, suspend / unsuspend).

**2026-12-31 (a registered domain is never ordered again; security updates; contact form mailbox).** (a) `Services/Domains/{DomainOrderRule,Lookup/WhoisLookup}`, `Domain::scopeHeld()`, `DomainAvailability::checkMany(fresh:)`, lock per name in `BillingService::placeOrder()`, `OrderManager::takenMeanwhile()`, `DomainOrderRuleTest`. No route, no migration.
(b) Found on the way: without a registrar API answer the search called registered .io / .co / .me / .us / .it names available (rdap.org answers 404 for registries it does not know); these now ask the registry's WHOIS. On the live site only .it was wrong (Namecheap answers the others). `composer update` of symfony, guzzle, phpseclib, email-validator, commonmark, carbon, nette: no advisory left. Extension we do not sell = "contact our sales team" + WhatsApp. Contact form mails go to support@.
Prices compared 2026-12-31: all 40 extensions of ambitionhost.in/pricings are the same here (register, renew, transfer). The WHMCS cart list (66 extensions) differs from that page in 17 and has 22 more: owner decides which list is right.
(c) Next step (owner): database backup, pull, `composer install --no-dev`, `migrate --force`, `optimize`. WHMCS features still not built: database backup command, files of old tickets, ticket replies by mail, saved replies / staff notes, cPanel disk and bandwidth, extra contacts, announcements.

**2026-12-31 (night audit, three rounds).** One developer agent worked, the manager read every change and tested again on MariaDB.
(a) New: `Support/StaffAccess`, `Middleware/AuthenticateSession`, `OldClientAddressController`, `TransactionIds::once()`, `DomainOperations::{buyOnce,nameserverResult}`, `WhmcsSync::{busy,seen,settleImported}`,
route `admin.invoices.refund-done`; migrations `2026_12_30_000004` (MariaDB moved saved dates) and `000005` (`invoices.status`, `services.username` too short); tests `SavedDatesTest`, `LongestValuesTest`, `WhmcsClosingTest`,
`RefundDueAndPromoTest`, `StaffAccountsTest`, `SessionEndTest`, `OldClientAddressTest`. (b) Rules in CLAUDE.md 4a ("audit 2026-12-30"). `WhmcsImporter::VERSION = 3`: the first sync after the deploy reads every row once.
Checked: whole suite on SQLite and MariaDB, truly parallel requests, a made-up WHMCS closed and followed for 21 days, about 2,200 route calls by role, 1366 / 360px in a browser. Not checked: real gateways, registrars, panels, captcha.
(c) Next step (owner): database backup, pull, `migrate --force`, `optimize`, and `notes/WHMCS-MIGRATION.md` 9.
Waiting for the owner: refunds made at a gateway are not read; revenue leaves out partly refunded invoices; blocking a sync after closing; domain name in the expiry mail subject; WHMCS features not here (STATUS-REPORT section 11).

**2026-12-30 (suspended means suspended on the server).** Imported WHMCS services had only the status; Suspend did nothing on them. New: `/{admin}/servers/suspended`
(compare + suspend / unsuspend ticked accounts), Services list with Suspend / Unsuspend for ticked rows or all found, `ServerDriver::suspensions()`, `ChangeServiceState` job.
Tested with a fake WHM and in a browser (1366 / 360px); not yet run against the live server. Not pushed (owner). Next: fix what the QA audit finds, full suite, update the PDFs.

- Names in mails (2026-12-30): a name or company with ' or & was printed as `&#039;` / `&amp;` in every mail; `FormatOutgoingEmail` now decodes the text first and `MailHtml` escapes the HTML part. No migration. Next step (owner): pull, `optimize`.
- Payment > Accept > Active; dates, edit and notes on invoices (owner, 2026-12-30). (a) `Services/Orders/OrderGate` (model guard on `Service` / `Domain`), `admin/partials/accept-first`, `Services/Billing/InvoiceEditor`, `InvoiceItem::period()`, `Invoice::printedNotes()`, `admin/invoices/{edit-dialog,lines-popup}`; routes `admin.invoices.update`, `admin.invoices.lines`; migration `2026_12_30_000003` (`invoices.notes`, older own lines reworded with period and today's domain, amounts untouched); `OrderGateTest`, `InvoiceEditTest`. Also fixed: windows that open by themselves after a page load never opened when the DNS script ran (`ui.js`), Unsuspend reached the server before the order check. VPS configuration for staff on the order and service pages (`Service::serverConfig()`, `admin/partials/server-config`). (b) Services stay pending at payment; the Provisioner activates automatic ones. (c) Next step (owner): pull, `migrate --force`, `optimize`; order 60305: set the service back to Pending, or record its payment.
- Full check of the live site (owner, 2026-12-30): 135 addresses, 50 pages on computer and 360px. (a) `PaidSetups` + `services:provision-paid` + plan save hook (paid orders are built when their plan turns Automatic; reason shown on the order), `.htaccess` + `public/.htaccess` (no `/public/...` addresses, MCP sign-in addresses answer 200), `docs/` folder renamed to `notes/`, captcha panel, MCP guides fit 360px, `notes/FEATURES.md` + PDF. (b) No migration. (c) Next step (owner): pull, `optimize`, set plans to Automatic, switch MCP on.
- Dollar prices of .org.in, .firm.in, .dev, .app, .cloud and WordPress follow the exchange rate; sitemap without machine addresses (owner, 2026-12-30). (a) migration `2026_12_30_000002_follow_the_dollar_rate`, seed config, `SeoController::publicRoutes()`, tests in `CurrencyTest`. (b) No typed USD / EUR price is left on anything sold; all come from the rate. (c) Next step (owner): pull, `migrate --force`, `optimize`.
- Cookie bar; staff invoices print alone on one page from the admin (owner, 2026-12-30). (a) `components/cookie-bar`, `initCookieBar()` / `cookieConsent()` in `ui.js`, `CookieBarTest`. No route, no migration. (b) Shown on public pages until Accept or Reject is pressed, remembered for a year. (c) Next step (owner): pull, `php artisan optimize`.
- GST / normal invoices, invoice look and numbers, dollar rate, EUR for the EU (owner, 2026-12-30). (a) `Invoice::{isGst,seller,heading,transactions,balance}`, `Support/{InvoiceNumber,NumberSequence}`, `invoice:setup`, new `InvoicePdf` and `invoices/document`, `BillingService::refreshGstin()`; routes `admin.settings.invoice-number`, `admin.invoices.number`; migration `2026_12_30_000001` (1 USD = 93.60, 1 EUR = 99.80); `billing.currency_by_country` with the 27 EU countries; `InvoiceKindTest`. (b) CLAUDE.md 4a. Strictly the owner's PDF: one line "18.00% GST" everywhere (invoice, checkout, quotes, mails), no CGST / SGST / IGST, one plain number series. The company of GST invoices is gone from the contact page, JSON-LD, footers and mails. (c) Next step (owner): pull, migrate, `invoice:setup` with the company details, optimize; check the rate at Domain pricing now and then; ask the CA about charging GST on invoices that show no GSTIN.

- Refund policy text (owner, 2026-12-29): the section on `/refund-policy` is now the owner's own "30-Day Refund Policy for New Customers"; the 7-day and existing-customer cases are gone. Terms, FAQ, home, cart, product pages and docs say the same; `RefundPolicyTest`. Kept from before: yearly plans only, Shared + Cloud. No migration. Next step: owner pulls on the server.
- Log of every client and of all clients (owner, 2026-12-28). (a) `Services/Audit/ActivityLog`, `Admin\ActivityLogController`, `Observers/ClientChangeObserver`, `/{admin}/clients/{id}/log`, `/{admin}/client-log`, migration `2026_12_28_000002` (`audit_logs.client_id`, older lines filled in). (b) Emails, tickets, invoices, orders and wallet lines are read from their own tables, so old ones show too; old and new values of changed details are recorded from now on. (c) Next step (owner): pull, `php artisan migrate --force`, `php artisan optimize`. The permanent audit log on a subdomain (Pending work 1) is still open.
- Staff create an invoice for a client and email it (owner, 2026-12-28). (a) `Admin\ManualInvoiceController`: `/{admin}/invoices/create`, `POST /invoices`, `POST /invoices/{invoice}/email`; `BillingService::staffInvoice()`, `Mail/InvoiceMail` (PDF attached); buttons on Invoices, client page, invoice page, Renewals. (b) Renewals are priced by the app and extend the item when paid; free lines are typed before tax. (c) Next step (owner): pull, `php artisan optimize`.
- Expiry emails, never an automatic renewal invoice (owner, 2026-12-28). (a) `Services/Billing/ExpiryReminders`, `renewals:send-reminders` (10:00 IST), table `expiry_reminders` (migration `2026_12_28_000001`), page `/{admin}/renewals` (`Admin\RenewalController`), templates `domain_expiring|expired|deletion`, `service_expiring|expired`, `<x-renewal-notice>`; removed `billing:generate-renewals`, `billing:send-reminders`, `RenewalReminders`. (b) Domains 15 / 7 / 1 day before, 1 and 5 days after (both say "will be deleted soon", owner); other services 5 / 1 day before, 1 day after; the client's Renew raises the invoice and says "after payment contact support, mandatory"; nothing is suspended or terminated by itself (`BILLING_AUTO_SUSPEND` off). Refund page and Terms say: 30 days only when our team does not resolve the issue or does not contact the client; no issue from our end = no refund. (c) Next step (owner): pull, `php artisan migrate --force`, `php artisan optimize`; decide on Renewals whether imported WHMCS clients get these mails.
- Refund rules (owner, 2026-12-28): new customers 7 days, existing customers 30 days, Shared + Cloud only, when a problem is not resolved; refund page, terms, FAQ, home, cart, product pages, docs; `RefundPolicyTest`. Yearly plans only, not monthly (owner). Open question: WordPress hosting. (c) Next step (owner): pull, `php artisan optimize`.
- Login security (owner, 2026-12-28): reCAPTCHA v2 on client + staff login (`Services/Security/Captcha`, `components/captcha`, `Admin/CaptchaController`, settings#captcha, `captcha:off`), account-wide limit on wrong two-step codes, `ForceHttps`; `LoginCaptchaTest`. Old branch `claude/confident-goodall-a38udz` removed (everything in it is in `main`). (c) Next step (owner): pull, `php artisan optimize`, make the keys at google.com/recaptcha/admin, save and switch on in Settings > Login captcha.
- GitHub "Run failed" mails (owner, 2026-12-28): the daily run tested the old default branch `claude/confident-goodall-a38udz`; the tests failed there because `.env.example` has `ADMIN_REQUIRE_2FA=true`, now set to false for tests in `phpunit.xml`. `tests.yml` now runs on a push to `main`, not daily; `pull-requests.yml` (Laravel's own repo helper, failed on every PR) removed. Default branch is `main` since 2026-12-28.
- Footer last line like the old site (owner, 2026-12-26): copyright + `ambition.footer_note` left, "We Accept:" with `components/payment-logos` (own SVGs) right. (c) Next step (owner): pull, `php artisan optimize`.
- No discounts on any plan (owner, 2026-12-26: 12 months of a 2,000 plan showed 25,188). (a) `CatalogCompiler::fixedTerms()` + `fillStandardCycles()`, `Admin\PricingController` + `admin/pricing/edit` (only the monthly price is typed), `plan-card` (both themes) without crossed-out price and Save badge, `config/ambition_pricing.php`. No route, no migration. (b) 3 / 6 / 12 months = monthly x months; old yearly rows in the database are ignored, not deleted. Addresses follow the page names: `/hosting/premium`, `/business-email`, `/business-gmail`, new page `/domains/pricing` (`pages/domain-pricing`, `partials/domain-prices`); old ones 301; no # in the address bar (`initAnchorSettle()`). (c) Next step (owner): pull, `php artisan optimize`; decide the WordPress and Google Workspace renewal prices (higher than the first term). Then: renewal mails + suspension of WHMCS clients (waiting for the sales team's mail texts).
- Tables never scroll sideways, admin and client (owner, 2026-12-25). (a) `initTableFit()` in `resources/js/ui-kit.js`, `[data-fit]` rules at the end of `app.css`. No route, no migration. (b) A table too wide for its card gets tighter, then each row opens into labelled fields; it measures again on resize, browser zoom, sidebar and new rows. (c) Next step (owner): pull, `php artisan optimize`, reload the page once with Ctrl+F5.
- Invoice for every wallet top-up + full transaction IDs (owner, 2026-12-25). (a) `WalletService::invoiceTopUp()`, `Invoice::{isTopUp,topUp,idFromNumber,scopeOrPaidWith}`, migration `2026_12_25_000003` (gives earlier top-ups their invoice), transactions / invoice / wallet views, PDF. (b) `invoices.type = topup`: an advance, outside sales, GST and totals. The owner's first real USDT payment (BEP20) was confirmed by itself. (c) Next step (owner): pull, `php artisan migrate --force`, `php artisan optimize`; a small TRC20 payment.
- Smallest USDT top-up is 1 USDT by default (owner, 2026-12-25; `config/usdt.php`), still changeable at Payment gateways > USDT. Next step (owner): pull, `php artisan optimize`, a real 1 USDT test.
- USDT payment page guides the client (owner, 2026-12-25). (a) `dashboard/usdt/show`, `initUsdtStatus()` in `ui.js`: countdown, "I have sent the payment" opens a waiting screen with a running clock over the page, a question before leaving, after 5 minutes Support WhatsApp / ticket with the details filled in (`tickets.create?usdt=`). No route, no migration. (b) The client can still leave: the cron confirms payments by itself; staff find a payment by its ID (USDT-12). (c) Next step (owner): `git pull origin main`, `php artisan optimize`, one small real payment per network.
- Search and pages on every client list (owner, 2026-12-25). (a) `app/Support/ClientSearch.php`; tickets, invoices, wallet transactions, domains, services, VPS, quotes and transfer history; the account search uses the same rules. No route, no migration. (b) Invoices: number, amount, status, domain or product; wallet: invoice, transaction ID, amount; tickets: number, subject, department. VPS list 12 a page (live status per server). (c) Next step (owner): `git pull origin main`, `php artisan optimize`.
- USDT addresses set from the shell (owner, 2026-12-25). (a) `app/Console/Commands/UsdtSetup.php`: `php artisan usdt:setup {TRC20} {BEP20}` checks both checksums, saves, switches USDT on and tests the chains. (b) No address in git, because the GitHub repository is public; a scan of the files and history found no .env, key or password. (c) Next step (owner): pull, migrate, optimize, run the command on the server; make the repository private (the server then needs a deploy key to pull).
- Unpaid orders cannot be accepted, sales team at checkout places no order (owner, 2026-12-25). (a) `Order::awaitsPayment()`, `OrderManager::accept()` (also bulk), order page shows "Open unpaid invoice"; checkout and invoice page show "Contact sales on WhatsApp" instead of the pay button when the sales team is chosen. No route, no migration. (b) CLAUDE.md 4a. (c) Next step (owner): pull, `php artisan optimize`; orders accepted unpaid earlier: Set back to pending.
- USDT payments and wallet currencies (owner, 2026-12-25). (a) `app/Services/Usdt/*`, `app/Services/Payments/{Usdt,SalesTeam}Gateway.php`, `usdt:check` (every minute), `config/usdt.php`, migration `2026_12_25_000002` (`usdt_payments`, `usdt_transfers`); routes `dashboard.usdt.*`, `admin.wallet.usdt*`; settings at Payment gateways > USDT; wallet page tabs INR / USD / EUR / USDT. (b) TRC20 is read from TronGrid, BEP20 from a public BNB Smart Chain node; the exact amount credits by itself, any other amount waits for staff; a currency without a card gateway offers the sales team at checkout. Real transfers were read from both chains, no real payment was made yet. (c) Next step (owner, server): back up the database, `git pull origin main`, `php artisan migrate --force`, `php artisan optimize`, enter the addresses, Test connection, then try a small real payment on each network.
- Indian clients choose the currency they pay in (owner, 2026-12-25). (a) `TaxCalculator::currencyFor()`, checkout 'Pay in' buttons, staff orders. (b) GST follows the address, so a USD invoice to India carries GST; checkout bills the currency the page showed (`billed_in`); clients abroad are never billed in INR. (c) Next step (owner): `git pull origin main`, `php artisan optimize`; a USD gateway (Stripe or Dodo) must be on, Razorpay takes INR only.
- WordPress hosting sold like the rest (owner, 2026-12-25). (a) The 36 month term is gone from every hosting and VPS plan (`CatalogCompiler`, seed, admin plan page); WordPress opens on 12 months. (b) Old 36 month price rows stay in the database, unused; clients on such a term renew at their own amount. (c) Next step (owner): `git pull origin main`, `php artisan optimize`; set WordPress plans to Automatic at Products & pricing > Set-up.
- Billing periods 1 / 3 / 6 / 12 months (owner, 2026-12-25). (a) `CatalogCompiler::fillStandardCycles()` for hosting, VPS, managed VPS, AI agent and agency plans: product pages, cart, staff orders and the admin plan page. (b) No new price rows: empty terms follow the monthly price. (c) Next step (owner, server): `git pull origin main`, `php artisan optimize`; type lower 3 / 6 / 12 month prices at Products & pricing for a discount.
- Primary domain rules and cancel both ways (owner, 2026-12-25). (a) An unregistered primary domain is accepted; one already on our hosting (main, addon or alias, asked live with `ServerDriver::domainOwner()`) is refused with a support message; cancelling the last service / domain of an order cancels the order (`Order::closeIfDead()`), overdue new orders too. (b) CLAUDE.md 4a. (c) Next step: server steps of the entries below; try an addon domain at checkout on the live server.
- Hosting ready at once, primary domain check, mail greeting (owner, 2026-12-25). (a) `app/Listeners/ProvisionRightAfterPayment.php`, `app/Services/Domains/PrimaryDomain.php`, `Order::settle()`; the client service page reloads itself while an automatic plan is being created; mails greet the person only. Passwords need four things everywhere (letter, number, special character, 12 characters: `PasswordRules`, `x-password-checklist`) and every password box has a show / hide eye (`x-password-reveal`, `x-icon.eye`). (b) CLAUDE.md 4a. (c) Next step: same server steps as the entry below, then place one real order on an Automatic plan and see how long the account takes.
- Order cancel, order numbers, wallet invoices (owner, 2026-12-25). (a) Cancel order now cancels the active hosting too (`OrderManager::cancel()`, dialog fields `admin/orders/cancel-fields`): account suspended / deleted / left; an order cancelled earlier with an active service shows a warning + "Cancel its active services". Route `PUT settings/order-number` + `App\Support\OrderNumber`: next number set in Settings, default = plain sequence from the highest order ID. Wallet-paid invoices carry no GST (web, PDF, receipt mail); migration `2026_12_25_000001` rewrites the first wallet invoices (old figures in the audit log). (b) CLAUDE.md 4a. (c) Next step (owner, server): database backup, `git pull origin main`, `php artisan migrate --force`, `php artisan optimize`; set the order number at Settings > Order number; open order 60299 > Cancel its active services.
- Copy buttons (owner, 2026-12-25: the login details said "Press Ctrl+C" and copied nothing). (a) `copyText()` in `resources/js/ui.js` falls back to the old copy command when the browser has no / refuses the clipboard API; new `<x-copy-button>` (copy icon, then green tick + Copied), used by `<x-copy>`, nameservers, support PIN, email login. Also: clock times in admin, invoices and CSV exports are IST, the support PIN key icon shows on phones, no sideways overflow at 360px. No route, no migration. (b) See CLAUDE.md 4a. (c) Next step (owner, server): `git pull`, `php artisan optimize`.
- Order flow fixes (owner, 2026-12-25). (a) Files / routes: no new route, no migration. **Passwords** 12+ characters with letters and numbers everywhere, live checklist (`PasswordRules`, `<x-password-checklist>`, `initPasswordChecklists()`): sign-up, reset, client account, staff security, new client, new staff. **Regenerate PIN**: the confirm dialog now sits in `layouts/client`, so the key icon works on every page. **Wallet** pays the price only (₹675 stays ₹675): `WalletService::priceOf()` / `applyWalletPrice()`, `TaxCalculator::inclusive()`; checkout and invoice totals switch with the payment choice. **Primary domain** compulsory for hosting (checkout + staff order). **Hosting stays pending until its account exists** (`BillingService::apply()`, `Provisioner`: built = server and username), so "Create account" is offered also when staff only chose the server; login card shows the server's nameservers. **Address**: `config/india.php`, `IndianAddress`, `PhoneNumber`: state, city list or own city, PIN checked against the state. **Mails**: `PaymentReceipt`, `DomainPurchased`, `HostingReady`, new `MailHtml` look (headline, items table, clean code box). Tests: `OrderFlowTest`. (b) Architecture: see CLAUDE.md §4a (wallet price, hosting pending, purchase mails). (c) Next step (owner, server): `git pull`, `php artisan optimize`; for service #13104 check the plan's Set-up (Automatic, server, package), then press Create account on its admin page.
- Security audit fixes (owner, 2026-12-22; two audit agents, local only): (1) theme ZIP upload removed (Blade is PHP: the deny-list could be bypassed to write files / read APP_KEY): no upload / starter kit / delete routes, `ThemeInstaller` deleted, `ThemeManager::roots()` = `resources/themes` only, so a theme left in storage/app/themes never loads; (2) a stale upgrade invoice can no longer buy the bigger plan for a new term: raising a renewal cancels the unpaid upgrade, no upgrade while a renewal is open or the term is over, paying a renewal cancels open upgrades, and an upgrade applies only to the plan + term (`meta.term_end`) it was priced for (else audit `service.upgrade_stale`, staff refund); (3) only an Administrator gives / takes the Administrator role or changes / disables / removes an Administrator, nobody changes their own role, and a non-admin cannot edit their own role's permissions; (4) password reset answers one message for wrong / expired / unknown email (6-digit code, 10 minutes, unchanged); (5) a field sent as a list (email[]=x, q[]=x) gets "Something in the form was not valid" (redirect / 422) instead of a 500 (`bootstrap/app.php` render). Tests: `ThemeTest`, `ClientAreaTest::test_an_old_upgrade_invoice_cannot_buy_the_bigger_plan_for_a_new_term`, `StaffRolesTest::test_only_an_administrator_gives_or_takes_the_administrator_role`, `AuthTest::test_password_reset_by_emailed_code`, `Security/ArrayInputTest`. Not changed on purpose (owner: leave the rest): impersonation root-password lock, reset-code brute-force lockout, CDN country header, staff on /login, free domain, manual plan status, refund wording, scale items.
- Contact emails (owner, 2026-12-22): only support@ambitionhost.com and sales@ambitionhost.com, and ambitionhost.in on no page. Code already used the two .com addresses; `config(ambition.domain)` and the example DNS on the Business email page now say ambitionhost.com, the unused abuse@ line left `.env.example`. Migration `2026_12_23_000004` resets a support / sales email saved at Settings on the .in domain (or billing@) to the .com default and rewrites ambitionhost.in / billing@ in saved email templates (SMTP settings untouched). Left as is: the default nameservers `ns1/ns2.ambitionhost.in` (real DNS; Admin > DNS providers overrides them) and code comments / test fixtures. `BrandService::apply()` also forces support@ / sales@ambitionhost.com when the server .env (AMBITION_SUPPORT_EMAIL etc.) or Settings still hold a .in, billing@ or abuse@ address (the live contact page showed .in from the server .env). Test: `ContactEmailsTest` (every sitemap page + docs article has no ambitionhost.in / billing@). Next: owner pulls + `migrate --force` + `optimize`.
- Email bought earlier (WHMCS) found at ResellerClub (owner, 2026-12-21): admin service page of a mail service > "Find at ResellerClub" looks the domain up with the saved API key, read-only GET calls only (`EmailProvisioner::findOrder()`, `email_providers.modules.*.lookup`: Titan REST `GET /restapi/product/titanmailindia|titanmailglobal?domain-name=` per the ResellerClub KB "Titan Email API", then classic `eelite/*/orderid.json`, Google `gapps/*/orderid.json`) and saves the order id, product key, status, expiry, mailboxes and DNS records (`ResellerClubClient`: a path starting with `/` is from the host root). Test mode on = live orders not found (said in the message). A live service imported from WHMCS is never bought / built again (`Provisioner::create()` no-op, no Buy button). Titan now runs on the Titan REST API (owner asked, automatic buying is on): add `POST /restapi/product/{titanmailindia|titanmailglobal}/order` (plan-id, noOfMonths, additional-param-json no_of_accounts; Global when the plan ID is 1762 / 1756 / 1757 / 1755), details `GET /restapi/product/{key}?order-id=` (+ `filter=dns_records`), renew `PATCH .../order/{id}/tenure/{months}`, suspend / unsuspend `PATCH`, delete `DELETE`; auth in the query string; `{"error": …}` is a failure. Titan has no mailbox call: the client's "Email admin (add mailboxes)" posts `dashboard.services.email-admin`, which fetches a one-use SSO link (`GET .../order/{id}/sso-url`) and redirects (locked while impersonating). An order found under an old key (`eelite/*`) keeps the classic calls. Google Workspace unchanged (classic `gapps/in`). Plan package at Pricing = Titan plan ID (India 1761 Professional, 1758 Business, 1759 Enterprise). Test: `ResellerClubEmailTest`.
- WHMCS products kept under their own name (owner, 2026-12-21: old VPS / business mail names do not match today's plans): Product mapping offers "Keep WHMCS name as VPS / server | Business email | Web hosting" and a "Keep WHMCS names for all N unmapped" button (group guessed from the WHMCS type / name). It makes a plan `whmcs-{name}` (inactive, never sold, `legacy_whmcs_pid`) only for those services; the saved mapping now wins over `legacy_whmcs_pid`. Importer reads plans through `planInfo()` (catalogue, else such a kept plan); `Service::name()` shows its name. Root login of such a VPS: admin service page > VPS login details (IP, port, root, password, Open ticket). Migrate WHMCS page keeps the WHMCS counts + product list 10 minutes (`cachedCheck()` / `cachedProducts()`, "Refresh WHMCS counts" = `?fresh=1`, cleared when the source changes): it ran 12 table counts + group-bys on WHMCS at every open. Saving the mapping also moves services already imported from a product whose plan changed (`WhmcsImporter::remapServices()`: plan + group only; the sync reads only changed rows). Titan mail mapped to a Google Workspace plan showed Google webmail / DNS: the provider follows the group (`workspace` = Google, `email` = Titan). Test: `WhmcsImportTest::test_a_whmcs_product_can_keep_its_own_name_and_its_vps_gets_the_root_login`.
- Years sold per domain extension (owner, 2026-12-21): Admin > Domain pricing has a "Years sold" column (ticks 1, 2, 3, 4, 5, 10 → `domain_tlds.sale_years`, migration `2026_12_23_000003`; shortest tick = `min_years`). Prices stay per year everywhere; the cart adds the shortest ticked term and shows "Register for" buttons with the total per term (`cart.years`, `Cart::setYears()`), any posted / stale term is lifted to an offered one (`PricingService::tldYears()` / `tldTerm()`, also staff orders); the domain search shows "N-year minimum". Transfers stay 1 year, renewals still up to `max_years`. Test: `DomainYearsTest`.
- Speed (owner, 2026-12-21): the live server sent pages and CSS uncompressed (290 KB homepage, ~12 s on a slow link) and every `optimize:clear` throws away compiled views. `CompressResponse` (outermost global middleware) now gzips HTML / JSON / XML over 1 KB when the browser accepts it. On the server after each pull run `php artisan optimize` (config + routes + views + events cached; `route:cache` works) instead of only `optimize:clear`, and switch on cPanel > Optimize Website > Compress all content for CSS / JS / fonts. Test: `CompressResponseTest`.
- Admin domains list (owner, 2026-12-21): active domains first, then pending ones, expired / cancelled last (then staff tasks, then expiry date); the Status filter still shows only that status. Test: `LongListsTest::test_admin_domain_list_shows_active_domains_before_expired_ones`.
- WHMCS VPS / business email services not showing (owner, 2026-12-21, client #18042 "Mega VPS"): services of a WHMCS product that is not mapped to a plan are skipped. Fix = Admin > Migrate WHMCS > Product mapping: pick a plan for every product with live services ("Not mapped" badge), Save mapping; the next sync brings them (live but missing here), with IP, username and the password (when the cc hash is entered). Root login for a hand-built VPS: admin service page > VPS login details.
- WHMCS sync missed domains (owner, 2026-12-21, aakritishristifoundation.org of client #5696): a WHMCS domain left out at first (Cancelled / not live) and made Active later by staff keeps its old id, and WHMCS often changes the status without touching `updated_at`, so the live sync (new ids + `updated_at` only) never read it again. Now every sync also reads the WHMCS domains and services that are live there but not here (`WhmcsImporter::missingLive()`), until they come over. Test: `WhmcsImportTest::test_live_sync_brings_a_domain_that_became_active_later_under_an_old_id`.
- WHMCS sync stuck (owner, 2026-12-21): the last sync run was saved hours in the future (the old portal folder kept time in another timezone), so `WhmcsSync::due()` / Sync now waited for it and nothing synced after the move. A last run dated in the future no longer holds the sync back (`due()`, `requested()`, `busy()`, `since()` clamp). Test: `test_a_last_sync_dated_in_the_future_does_not_hold_the_sync_back`.
- Long lists (owner, 2026-12-21): the admin client page tabs (services, domains, invoices, tickets, emails, activity) are paged 25 at a time (own page name each, `#tab` kept) with the real totals on the tabs; services / domains tabs get a search (name / username / WHMCS id) once there are more than 25. Client area My domains and My services: 25 a page + search. Reusable `x-ui.list-search`. Test: `LongListsTest`.
- Next step (owner, server): `git pull && /usr/local/bin/ea-php84 artisan optimize:clear`, then Admin > Migrate WHMCS > Sync now (the missed domains come in that pass). Fix the cron line (it was saved with an empty folder: `cd  &&`).
- Log in as client (owner, 2026-12-19): button "Log in as client" on `/{admin}/clients/{id}` (new permission `clients.login_as`, Administrators have it; give it to other roles at Staff > Roles). Staff land in the client's dashboard with an amber "Back to admin" bar (client area and public site), can fix the billing address at Account, place orders, open tickets; passwords, support PIN, two-step, AI access, transfers, EPP and service passwords are locked (`BlockWhileImpersonating`). Logout / Back to admin returns to that client's admin page. Audited (`client.login_as`, `client.login_as_ended`, `by_staff` on everything done meanwhile). The Access form no longer lets the browser refill a changed role (`autocomplete=off`). Test: `LoginAsClientTest`. Owner to check: client "priya" showed Role = Administrator in a screenshot; the code shows a client's real role, so check that account at Clients and set it back to Client if it is not staff.
- Admin dashboard revenue (owner, 2026-12-19): each card (INR / USD / EUR) now shows ALL paid sales converted into its currency at the Admin > Pricing rates (`currencies.exchange_rate`): this month, before tax, last month, unpaid and the 6-month chart; a line below gives what was actually billed in that currency. Test: `SalesReportTest`.
- Transfer picker for long lists (owner, 2026-12-19): search box, filters All / Hosting / Domains / Selected with counts, "Select all shown", Clear, grouped list with sticky headings scrolling inside a fixed-height box, "N of M selected" footer.
- Transfers, several at once (owner, 2026-12-19): `/dashboard/transfers` lists active services and domains as tick boxes with Select all and a count; one 6-digit code to the recipient moves all ticked items (one `service_transfers` row each, a different-currency item goes to staff as before). Every item is checked first: a bad email stops all, item problems are listed by name and nothing is sent. Old single `item` posts still work. Test: `TransferAndTwoStepTest`.
- Login as client fix (owner, 2026-12-19): while staff are signed in as the client, "Show login details" is not offered (note: only the client sees the password; staff set a new one at the admin service page > Product details), and locked actions now show a "Heads up" warning instead of "Something went wrong".
- Client domain page (owner, 2026-12-19): Renewal card and Registrar lock card removed (billing summary already shows expiry + renewal price; Renew now sits in the header, an open renewal invoice / grace warning shows at the top). Nameservers card = live nameservers + **Check live** + Change nameservers (4 boxes). Mapped domain: changed at the registrar at once. Not mapped (or the registrar refuses): saved as a **Pending** request (`domains.ns_requested`, migration `2026_12_23_000002`, manual task "Client asked: set nameservers to …" for the domain team) until staff set them (admin action / mapping page / Task done) or Check live / `domains:check-ns` sees them live. Get EPP code after 60 days already opens a ticket. Tests: `DomainBlueprintTest`, `DomainMappingTest`.
- Next step (owner, server): `git pull && php artisan migrate --force && php artisan optimize:clear`.
- Client service page (owner, 2026-12-19): "Show login details" (POST `dashboard.services.panel-login`, throttled, audited `service.panel_login_viewed`, locked while staff are logged in as the client) shows the cPanel / DirectAdmin URL (`https://{server}:2083` / `:2222`), username and password with Copy buttons, only in that POST response. No saved password (e.g. WHMCS import without the hash) = "set a new one below". The "Plan specs" card is gone from the bought service (the client knows the plan); billing summary, renewal and upgrade stay. Test: `DomainBuyingAndHostingTest`.
- Staff invite email (owner, 2026-12-19): adding staff without a password used Laravel's reset-link notification ("Laravel", a stripped link). Now `App\Mail\StaffInviteMail` (`mail/staff-invite`, plain text, no link, no password): login email, role, and the steps "Forgot password?" on the staff login page > 6-digit code. `BrandService` also sets `app.name` to the brand, so nothing says "Laravel" even if `.env` APP_NAME is left default. Test: `StaffRolesTest`.
- Next step (owner, server): `git pull && php artisan optimize:clear` (no migration).
- Live-site match + SEO before the ambitionhost.com launch (owner, 2026-12-19). Compared every live ambitionhost.in page (curl). **Prices**: Europe VPS Standard / Pro moved to the live figures (891 … 8,158 / 1,999 … 14,439), new **Business SSD VPS** series (Core … Quantum, USA 825 … 5,799, India 991 … 7,199; slugs `vps-bizssd-{usa,in}-*`, section `business-ssd` on `/hosting/vps`, 53 VPS plans), .shop 159, .tech 449 / 5,299, .co 599, new .ca / .health / .it. Migration `2026_12_23_000001_sync_live_catalogue_2026_12_19` adds the new plans / TLDs on the server and moves a price only while it still holds the old seed value (admin edits kept; fresh DB skipped). **Offers**: .com bulk 1 = 699, 5 = 675, 10 = 649, 20+ = 599 with a Best value badge (offer bar follows: .COM at 599). **Consistency** (an outside review of the live site): money-back = 30 days on Shared (Premium / Unlimited) and Cloud only (home plans intro, FAQ, terms no longer say every plan / VPS); refund page: migration is free (no "migration fees"); contact: Call us uses the sales hours, reply time = 30 minutes in business hours (as live), no "phone" in the description. WhatsApp was already right here (support 8696518872 + "Hello Support Team", sales 7688855600 + "Hello Sales Team"; the live site has them swapped on most pages and a third number). **SEO**: title gets " | Brand" only when it fits in 60 characters and does not already name the brand; shorter agency / MCP titles; meta descriptions <= 160 for managed VPS, AI VPS, MCP pages; own descriptions for terms / privacy / refund / acceptable use; `/docs/{slug}` articles added to the sitemap. Audit of all 30 sitemap pages: one H1, canonical, alt on every image, no duplicate titles or descriptions. Still for the owner: the refund page keeps the live line "7-Day Refund on Shared/Cloud Hosting (after 1 free support resolution attempt)" under the 30-day guarantee until the owner says which is right.
- Next step (owner, server): `git pull && php artisan migrate --force && php artisan optimize:clear`. For the .com launch: cPanel Document Root = the `public` folder, `.env` `APP_URL=https://ambitionhost.com` and `APP_ENV=production` (robots.txt then allows crawling), 301 www / ambitionhost.in / portal to the .com, then submit `https://ambitionhost.com/sitemap.xml` in Google Search Console.
- Bulk domain actions (owner, 2026-12-18; a client ordered 70-80 domains, some had to be activated, some cancelled): the order page (`admin/orders/show`) now has a tick box on each domain row, select all, and the shared "With selected" bar (`admin/partials/domain-bulk-bar`, count of ticked domains); the domain list uses the same bar. `admin.domains.bulk` gains **Mark active (registered by hand)**, **Cancel domains** and **Delete domains (not active)** next to lock / unlock / sync / check NS (`DomainController::BULK_ACTIONS`, `bulkMarkActive()` via `DomainOperations::markActive()`, `bulkCancel()`, `bulkDelete()`); skipped domains (already active, waiting renewal, already cancelled, active for delete) are named in the message; the browser asks before Mark active / Cancel / Delete. Invoices are not touched (refunds / credit stay by hand). Shown only to staff with `domains.manage`. Test: `AdminDomainsTest::test_ticked_domains_on_an_order_...`.
- Next step (owner, server): `git pull && php artisan optimize:clear`.
- MCP actions + MCP pages (owner, 2026-12-18): AI apps can now act on the client's own account, not only read. `ClientTools` tool levels: read; manage = `update_nameservers`, `add_dns_record`, `update_dns_record` (no delete), `renew_domain`, `renew_service` (invoice only), `open_ticket`, `reply_ticket`, `vps_power` (start / stop / reboot, confirm); `payments` = `pay_invoice_with_wallet` (confirm); `details` = `update_billing_details` (never the email). The two optional rights are ticked once on the OAuth consent screen (`mcp/authorize`) or the personal-token form (migration `2026_12_22_000002`: `mcp_tokens.scopes`, `mcp_auth_codes.scopes`; token response `scope`). Never: auth (EPP) codes, delete, cancel, passwords (`Mcp::NEVER`, shown on consent, client page and public pages). Admin `/{admin}/settings#mcp` gains **Allow actions** (off = every app read only). Every change audited `mcp.{tool}` (app name), 30 changes / hour / connection, 5 wallet payments / hour / client. Public SEO pages like Dynadot's: `/mcp-server` (what you can do, optional rights, never allowed, 3 steps, guides, example prompts, security, FAQ with FAQPage + SoftwareApplication JSON-LD) and guides `/mcp-server/{get-started,chatgpt,claude,claude-code,cursor,vs-code}` (HowTo + BreadcrumbList + FAQPage JSON-LD), copy in `config/mcp_guides.php`; `keywords` meta in the head partial; footer link and docs article point there; a browser opening `/mcp` is redirected to the page. Tests: `McpActionsTest` (9).
- Next step (owner, server): `git pull && php artisan migrate --force && php artisan optimize:clear`; then live-test ChatGPT and Claude with the guide pages (still pending).
- AI VPS page URL + DeveloperJet buy button (owner, 2026-12-18): the AI Agent VPS page is now `/ai-vps` (route `hosting.agent`, nav "AI VPS"); the live URL `/agent-hosting` 301s there (`legacy.agent-hosting`), like `/ai-hosting`. Every "Get {plan}" button on that page opens the same plan size on DeveloperJet in a new tab (the first Setup link, e.g. `developerjet.com/n8n?...&plan=n8n-rise#plan-n8n-rise`; Titan / Infinity = DeveloperJet plans page), never our cart, like the live site. Built by `App\Support\SetupLinks` (shared with `components/product/setup-links`), switched on by `ambition.setup_links.agent.get_on_partner`; other plan cards still add to cart. Test: `AgentVpsTest`.
- Next step (owner, server): `git pull && php artisan optimize:clear`.
- Many registrar accounts + map page (owner, 2026-12-15): `registrars.module` is no longer unique (migration `2026_12_21_000011`), so one registrar can have many accounts. `Registrar::accountLabel()` ("Namecheap · Reseller 2") and `primaryFor($module)` (the first account, which the Registrars page cards, Test connection and Domain search settings edit; `/{admin}/registrars` lists the others under "More registrar accounts"). On the map page (`admin.domains.mapping.show`) the client is fixed ("Wrong client? Choose another" folds away), "Add a registrar account" = choose registrar > account name + its API fields > `admin.domains.mapping.account` (permission `registrars.manage`) tests the API (`testConnection`) before saving ("Save anyway" keeps it when the test fails), keys encrypted, never echoed or logged, then the new account is preselected for Map domain. "Check live nameservers" (`admin.domains.mapping.check`, `domains.view`) reads public DNS now through `NameserverCheck`. Test: `DomainMappingTest` (3).
- Next step (owner, server): `git pull && php artisan migrate --force && php artisan optimize:clear`; on each domain: Check live nameservers > choose (or add) the Namecheap account that holds it > Map domain.
- Pricing, invoice links, wallet, domain mapping (owner, 2026-12-15). **Prices**: staff type only INR; every USD / EUR box on `/{admin}/pricing/domains` and `/{admin}/pricing/products/{plan}` shows the converted figure live in grey (`[data-auto-from]` + `data-rate`, `initAutoConvert()` in `resources/js/ui-kit.js`; empty = converted with `currencies.exchange_rate` on the site, as before), "Make all USD / EUR automatic" (`[data-auto-clear]`) empties fixed ones. **Domain years**: a 2- or 3-year registration / transfer costs the first-year price x years (`Cart::lines()`). **Invoice links**: `InvoiceItem::links()/publicDescription()/isStaffNote()`, `Invoice::billedItems()/staffLinks()`: a WHMCS line that is only a web address with no amount (payment screenshot) is never on the client invoice, PDF or emails, and URLs are stripped from other lines; staff see them on the admin invoice ("Links on this invoice (staff only)"), beside the payment on Transactions and on the new **Payment proofs** page (`admin.transactions.proofs`, nav under Transactions). Payments show the method and the real transaction ID (`Payment::methodLabel()/reference()`), never `whmcs-{row}`. **Wallet**: `/{admin}/wallet` = one "Held in wallets" card per currency (WHMCS share in the hint), tabs **Clients with funds** (search `who`, balance, WHMCS credit / Added here, last movement, Add funds, History) and **Wallet history** (WHMCS opening lines only with source=imported). Transactions leaves WHMCS opening balances out (kind `opening` shows them). **Domain mapping** (`Admin\DomainMappingController`, `/{admin}/domains/mapping`, nav under Domains, migration `2026_12_21_000010` `domains.mapped_at/mapped_by`): every active domain with client, registrar, Mapped / Not mapped, status, live NS; Map page = choose client (find by email…), choose a registrar account with API, the registrar must confirm (`DomainOperations::sync`), then expiry + NS are read and it is mapped; nameservers from there go to the API; "Add and map a domain that is not listed" creates it for a client. `DomainOperations::isMapped()/clientCanChangeNameservers()`: a mapped active domain lets the client change NS even with the global switch off. Changing the registrar on the domain page clears the mapping. **Auto-renew removed** from the admin domains list (column, filter, bulk, stat → Mapped count) and the client area ("How renewal works" box instead; route `dashboard.domains.auto-renew` gone); the domain page switch is now "Send renewal invoice" (same `auto_renew` column, renewal invoices unchanged). Tests: `DomainMappingTest`, `PaymentProofsAndWalletTest`.
- Next step (owner, server): `git pull && php artisan migrate --force && php artisan optimize:clear`; save the Namecheap (and other) API at `/{admin}/registrars`, then map domains at Domains > Domain mapping.
- Advanced search + WHMCS guest tickets (owner, 2026-12-15): `admin.partials.search` takes an `advanced` list (WHMCS-style "Advanced search" panel, opens when used). **Invoices**: the search box also finds a domain / plan on an invoice line and the client name; advanced = line item description, client (name / email / #number), payment method (`InvoiceController::GATEWAYS`, matches our gateway or the WHMCS module in `payments.payload`), invoice / due / paid date ranges, total range; a summary line shows how many invoices, per status, and total / paid / unpaid per currency; Export CSV keeps every filter (`InvoiceController::FILTERS`). **Services**: client, product group, cycle, server, next due and ordered date ranges, recurring amount range, found-per-status line (`ServiceController::FILTERS`). **Domains**: registered from / to and extension. Helpers `AdminTable::day/dateRange/amountRange/client`. **Tickets**: WHMCS guest tickets (no client) now come over (migration `2026_12_21_000009`: `tickets.user_id` nullable, `guest_name`, `guest_email`); a guest ticket whose email belongs to a client here goes to that client; `Ticket::requesterName()/requesterEmail()`; staff replies to a guest ticket send no email; admin ticket search also matches guest name/email and words inside messages (4+ characters); `whmcs:verify` counts all tickets. Tests: `AdvancedSearchTest`, `WhmcsImportTest` guest tickets.
- Next step (owner, server): `git pull && php artisan migrate --force && php artisan optimize:clear`, then `php artisan whmcs:import --only=tickets` (brings the guest tickets), then add the cron line from cPanel > Cron Jobs (see chat) so live sync and all jobs run.
- Live nameserver check + WHMCS pending domains (owner, 2026-12-15): `domains:check-ns` (scheduler every 30 min, 300 per run, oldest check first, heartbeat, in `admin.monitored_commands`) reads each active / pending / transferring domain's NS from public DNS through `NsLookup` and stores `domains.ns_live` / `ns_status` / `ns_checked_at` (migration `2026_12_21_000008`). `App\Services\Domains\NameserverCheck` labels it: **ours** (all NS in billing nameservers + any server's or DNS provider's nameservers + the zone's own), **waiting** (saved here / at the registrar but public DNS differs), **other**, **none**. `/{admin}/domains`: Live nameservers strip with counts (each a filter, + Not checked yet), Nameservers filter, a Live nameservers column (`<x-domains.ns-status>`), bulk "Check live nameservers", Export CSV adds Live Nameservers / Nameserver Check / Checked At; the domain page has "Live on public DNS" + Check now (`action=check_ns`). A client or staff nameserver change clears `ns_checked_at` so it is checked first on the next run. WHMCS **Pending / Pending Registration** domains now come over too (status `pending`, `WhmcsImporter::DOMAIN_STATUSES`); "Pending in WHMCS" pill/filter (`whmcs_pending=1`). Security: `composer update` laravel/framework 12.77, guzzle 7.18, pint (composer audit clean). Tests: `AdminDomainsTest::test_live_nameserver_check_...`, `WhmcsImportTest` pending domain.
- Next step (owner, server): `git pull && php artisan migrate --force && php artisan optimize:clear`, `php artisan whmcs:import --only=domains` (pending ones), `php artisan domains:check-ns --limit=2000` once; clients change nameservers themselves when a registrar API is added at `/{admin}/registrars` (imported domains need their registrar matched) and "Clients can change nameservers" is on at `/{admin}/dns/providers`.
- WHMCS import rules (owner, 2026-12-14): only Active/Suspended services, Active/Pending Transfer/Grace/Redemption domains and Paid/Unpaid/Refunded invoices (+ their payments; owner: refunded ones must stay visible to the client) come over; the rest is counted `left_out` (new column in run reports + CLI). A record already imported always follows WHMCS (later terminate/cancel updates it). **Imported clients get no email:** until "WHMCS is closed" (`admin.migrate.switch-over`, site_settings `whmcs_closed`, Undo allowed, also turns Live sync off and blocks Sync now) `WhmcsSync::onlyOurs()` makes renewals, reminders, overdue/suspension, domain expiry and mass mail skip every `legacy_whmcs_*` row, sync on or off. Test: `WhmcsImportTest::test_only_live_records_come_over_and_imported_clients_get_no_email`.
- WHMCS live sync (owner, 2026-12-14): `/{admin}/migrate-whmcs` has a **Live sync** card (on/off, every 15 min to once a day, last sync with counts + Details, "Sync now"). `whmcs:sync` (`app/Console/Commands/WhmcsSync.php`, scheduled every minute with `runInBackground` + `withoutOverlapping`) runs the idempotent `WhmcsImporter` when due or requested, at low CPU priority with a 200 ms pause per batch (`whmcs.sync_pause_ms`); runs are logged with `options.sync` ("Live sync" in Runs). `App\Support\WhmcsSync` (site_settings `whmcs_sync`, `whmcs_sync_minutes`, `whmcs_sync_requested`): while on, `billing:generate-renewals`, `billing:send-reminders` (`RenewalReminders::sendDue`), `billing:process-overdue` skip rows with a `legacy_whmcs_*` id (WHMCS bills them). The importer never turns an invoice paid here back to unpaid and keeps its paid date. Routes `admin.migrate.sync`, `admin.migrate.sync-now` (covered by `admin.migrate*`). Tests in `WhmcsImportTest`. Doc: `notes/WHMCS-MIGRATION.md` §8a.
- Next step: owner on the server: `.env` WHMCS_DB_* (read-only user) + `WHMCS_CC_ENCRYPTION_HASH`, `whmcs:import --products` → `WHMCS_PRODUCT_MAP`, registrars added, dry run, import, then switch Live sync on until WHMCS is closed.
- Wallet + payment history (owner, 2026-12-12): /{admin}/wallet has "Add funds to a client's wallet" (find by email, name, client #, domain or PIN, then amount, currency, paid by, **required transaction ID**, note; posts to `admin.clients.wallet` with `from=wallet`). New **Transactions** page `/{admin}/transactions` (`Admin\TransactionController`, permission `invoices.view`, nav under Wallet): one list (UNION of `payments` + `wallet_transactions`, wallet-paid invoices once) with client, invoice, method (Razorpay / Stripe / Manual: bank… / Wallet / Funds added…), transaction ID, recorded by, status, amount; search by email / client # / PIN / invoice number / transaction ID, filter kind + status, CSV export. One transaction ID = one use (`App\Support\TransactionIds::usedBy()`, case-insensitive): a wallet top-up and a manual invoice payment cannot reuse the same UTR. Test: `WalletTest::test_add_funds_from_the_wallet_page_and_every_payment_is_in_transactions`.
- Logo (owner, 2026-12-12): `components/logo` redrawn after the owner's AmbitionHost logo in cobalt→indigo (rising bars, target for the last "o", no swoosh line, "Host" in slate grey); favicon = the bars. Client top bar hides `[data-wordmark]` on phones. An uploaded logo URL in Settings still wins.
- Emails (owner, 2026-12-12): every outgoing mail gets a branded HTML version built from its text (`App\Listeners\FormatOutgoingEmail` + `App\Support\MailHtml`): brand header with a cobalt→violet line, white card, OTP codes in a large dashed box (select-all, "Tap and hold, or double-click, to copy"), `Label: value` lines as a details table, lists, signature, footer with legal name + support email. **No links in any email**: mail views and admin templates no longer contain URLs (they say where to go in the client area) and the listener strips any web address. Welcome email now really sends (`WelcomeEmail`, once, after the sign-up code or at sign-up when the code is off; admin template `welcome_client`, migration `2026_12_19_000003` `users.welcome_sent_at`). Forgot password now uses a 6-digit emailed code instead of a link (`PasswordResetController`, route `password.reset` has no token). Admin email-template page description no longer shows `&#123;` entities. Tests: `EmailFormatTest`, `AuthTest`.
- Offer prices follow the currency switcher (owner, 2026-12-12): the top offer bar, /offers (.in deal, .com bulk table per domain + totals) and Managed VPS add-ons were printed in INR always. Now `<x-converted-price :amount :quantity>` converts the INR offer from `ambition_pricing.domain_offers` / `managed_addons` with `currencies.exchange_rate` (`PricingService::convertedAmounts()`), with `data-amounts` so the switcher changes them live. Test: `CurrencyTest::test_offer_prices_follow_the_currency_switcher`.
- Transfers are AmbitionHost to AmbitionHost (owner, 2026-12-12): the client Transfers page says clearly it moves a service/domain to another AmbitionHost account, not to another company/registrar (EPP code for that). The recipient email is checked live while typing (`POST dashboard.transfers.lookup`, throttled, says only found / not found / your own); unregistered emails are refused. The 6-digit code goes to the **recipient's** registered email (`OneTimeCode` `transfer_in`, mail explains who sends what); the sender enters it and the item moves at once (`ServiceTransfers::sendConfirmed()` = request + accept). Different currency: the code puts it in `awaiting_admin` with a billing ticket. Older pending requests still have Accept/Decline. Tests: `TransferAndTwoStepTest`.
- Outgoing email in the admin (owner, 2026-12-12): `/{admin}/settings#smtp` "Outgoing email (SMTP)": on/off, server, port, TLS/SSL/none, username, password (encrypted, write-only, can be removed), from address, sender name, "Send test email" (to any address, server error shown with a hint, password masked). `App\Services\Mail\MailSettings` applies it at boot (overrides .env MAIL_*; off = .env). Routes `admin.settings.smtp` / `admin.settings.smtp.test` (permission `settings.notifications`), audited. Tests: `tests/Feature/Admin/SmtpSettingsTest.php`.
- Next step: owner fills Settings > Outgoing email on the server, sends a test, then switches on the sign-up email code and `ADMIN_REQUIRE_2FA`.

- Domain search "Buy now" (owner, 2026-12-12): every available result has "Buy now" (outline, zap icon) beside "Add to cart"; it adds the domain (same `cart.add` JSON) and goes straight to `checkout_url` (guests log in first, then land on checkout).
- GST only at sign-up and billing (owner, 2026-12-12): public pages, the cart and the footer no longer mention GST (`<x-tax-note>` prints nothing, `taxLabel` dropped from the JS config, copy in `config/ambition.php` and views reworded, contact page GSTIN field + footer GSTIN removed). The cart shows Subtotal/Total without tax and "Any tax is added at checkout from your billing address". GST stays on registration (business GSTIN), the checkout billing address/review, invoices, the client area and admin. Guarded by `CurrencyAndCartTest::test_gst_is_mentioned_only_at_sign_up`.

- Namecheap errors explain the fix (owner, 2026-12-12): "API Key is invalid" with Sandbox on says the sandbox is a separate account and to switch Sandbox off for the live key; without sandbox it points at API user / username (login name, not email); IP errors point at the whitelist + "Whitelisted server IP" field (`NamecheapDriver::hint()`). Sandbox checkbox label says "leave off for your live API key".

- Admin "Open ticket" (owner, 2026-12-12, WHMCS Open Ticket): `/{admin}/tickets/new` (`admin.tickets.create` / `admin.tickets.store`, permission `tickets.reply`), button on Tickets and on the client page. Find the client by email, name, client ID (#N), domain or support PIN (`User::search`), pick department, priority, related service (only that client's), subject, message, up to 5 attachments (5 MB each, `billing.attachments`), status after (default Answered) and "Email the client" (`TicketReplied` with `opened`). `TicketService::openForClient()`, audited `ticket.staff_opened`. Clients already attach files when opening and replying. Tests: `tests/Feature/Admin/AdminOpenTicketTest.php`.
- Scale: `User::search` matches domains/services with one IN subquery each instead of a correlated EXISTS per client; migration `2026_12_19_000002` indexes tickets (status, last_reply_at) and users (role, status), (role, created_at).
- Next step: owner to decide on the simpler WHMCS-style pricing screens (proposal in chat: Products list + per-plan pricing page; domain pricing table with one-row edit, auto-convert USD/EUR, bulk margin). Run `php artisan migrate --force` on the server.

- ResellerClub fixes (owner, 2026-12-12): a refused call (HTTP 403 HTML, the usual "IP not on the allow-list") now says so in plain words and shows the IP this server really connects from (`EmailProviderSettingsController::outgoingIp()`, `email_providers.ip_echo_url`), never the HTML. Customer ID is optional: blank = each client gets their own ResellerClub customer (looked up by email via `customers/details.json`, else `customers/v2/signup.json` from their billing details; saved in `provider_data.customer_id`), like ordering in the panel. Requests send repeated keys for lists (`ResellerClubClient::query()`).
- Domain search: new source "ResellerClub" (`Lookup\ResellerClubLookup`, `domains/available.json`, uses the Email provider account). Registrar API option now adds/updates the registrar right there (pick ConnectReseller / Namecheap / GoDaddy, enter its fields, sandbox; saved to Registrars and switched on), or picks a saved account.

- Email products bought from ResellerClub (owner, 2026-12-12): Titan Business Email and Google Workspace. Admin > Settings > Email provider (`#email-provider`, permission `servers.manage`, `ResellerClubSettings`): reseller ID, API key (encrypted, write-only), customer ID orders go under, test mode (test.httpapi.com), "Buy automatically after payment", minimum balance to keep, panel URL for "Add funds". "Check balance" reads the ResellerClub balance (cached, also the connection test); ResellerClub has no API to add funds, so the button opens its panel. "Check balance and retry" re-runs every paid email order that is waiting.
  - Plans: /admin/pricing Provisioning = `titan` or `gworkspace`, Server package = ResellerClub plan ID. API paths/params live in `config/email_providers.php` (written from memory of the ResellerClub HTTP API because its KB blocks automated reads: VERIFY with a test account, correct there, `config:clear`, Retry purchase).
  - Cart: email/workspace lines have a mailbox/user count (`Cart::setQuantity`, route `cart.quantity`, prices x qty, `services.quantity`). Checkout asks for the domain (required), first email address (admin login), first/last name and a recovery email (`email_setup`, stored in `services.provider_data.setup`).
  - Paid: `Provisioner::create` -> `EmailProvisioner::create`: balance check (above minimum) -> add order (domain, customer-id, months, no-of-accounts, plan-id, invoice-option NoInvoice) -> admin login (password generated, encrypted in services.password) -> details + DNS -> active, client email `EmailServiceReady` (link only, no password), Telegram "Email activated automatically". Anything else (not set up, auto off, low balance, API error) keeps it pending with the reason in `provisioning_error`, Telegram + `StaffAlert` mail to sales + support (`EmailOrderAlerts`); the client only sees "We're setting up your email". Paid renewals call the renew API (failure alerts staff). Suspend/unsuspend/terminate go through `orders/suspend|unsuspend` and the product delete path.
  - Client service page: "Your business email" card (Open webmail, Email admin, admin login, "Show password" = POST `dashboard.services.email-password`, shown in that response only; DNS records table). Admin service page: "Business email" card + manual form `admin.services.email` (order id, login, password, links, DNS lines, activate + email client) for orders bought by hand.
  - Tests: `tests/Feature/Email/ResellerClubEmailTest.php` (6). Migration `2026_12_19_000001` (services.quantity, provider_order_id, provider_data).
- Mobile header (owner, 2026-12-12): on phones (< md) the nav row is hidden; the menu button opens a drawer with the header's order (Domains, Hosting, VPS, AI VPS, Email, Contact sales) as an accordion, currency + Login at the bottom. Tablets (md to lg) keep the nav row under the logo; lg+ inline.
- Next step: run `php artisan migrate --force` on the server, save the ResellerClub details, press Check balance, link the email plans at Pricing, then place one test order with ResellerClub test mode on and fix any path in `config/email_providers.php` the API rejects.

- Domain search source (owner, 2026-12-12): Admin > Settings > Domain search (`#domain-search`, permission `registrars.manage`) picks RDAP (default), a registrar account (drivers implementing `App\Services\Domains\ChecksAvailability`: Namecheap, GoDaddy, ConnectReseller), WhoisXML API or a custom JSON API (URL with `{domain}`/`{key}`, answer field, "available" values). Key encrypted + write-only (`DomainSearchSettings`), RDAP fallback switch, "Test saved settings" (google.com taken + random free name, `DomainAvailability::diagnose()`). RDAP now asks each registry directly via the IANA bootstrap (`ambition.domains.rdap_bootstrap`, cached 1 day; off in phpunit) and retries rdap.org only for unanswered names.
- Domain results UI: exact-match card (available = big price + Add to cart; taken = "Own it? Transfer"), then the same name on other featured TLDs (available first, coloured TLD chips), skeleton loading, error state. `/domains/check` with a full name now also returns the other extensions (results.0 = exact) and transfer prices. Transfer page: live check (registered = can transfer; free = "Register it instead").


- Header (owner, 2026-12-12): the primary nav (Domains, Hosting, VPS, AI VPS, Email) is inline from lg up and a second header row on tablets; phones use the drawer (see Mobile header above). Currency switcher is a dropdown (`<details data-currency-menu>`, `align` prop; currency.js updates `[data-currency-label]`, closes on pick, outside click or Esc).
- Phone numbers are never printed on the site (owner, 2026-12-12): "Sales WhatsApp" / "Support WhatsApp" labelled links open wa.me; numbers stay editable in Admin > Settings. Test asserts the digits never appear in page text.


- Contact form: on desktop the message box grows to the card height, so no blank space under "Send message" (form `lg:flex-col`, field `lg:flex-1`).


**2026-12-12 (owner): colourful inner-page heroes, contact numbers, Workspace page.** Hero illustrations (`components/art/`):
`legal-doc` (legal pages via `layouts/document` `$art`: points tick in, stamp, note; hero `top` alignment + "Our policies" chips),
`about-network` (brand + locations from `ambition.about.locations`), `sales-chat` (Example chat, `ambition.sales.chat`),
`contact-channels` (real link cards), `status-pulse` (uptime + services from `ambition.status`); CSS in app.css "Inner-page hero scenes".
About is a full page now (`ambition.about`: since 2021, story, facts, reasons, values, connect; follows the live /about page).
Numbers from the live site: support WhatsApp `918696518872` (`contact.whatsapp`), sales `917688855600` (`contact.sales_whatsapp`,
now editable at /admin/settings), chat hours 9:00 am-11:59 pm IST (`contact.chat_hours`); `App\Support\Phone` formats them.
Support ticket links go to `dashboard.tickets.create` (guests sign in first): contact, sales, about, status, footer ("Submit a ticket"
+ a 2x2 help strip: sales WA, support WA, ticket, email). `x-product.plans`: a single plan no longer renders half width; with
`left`/`right` slots it is a centred spotlight (Workspace page, plus use cases, setup steps, Workspace vs free Gmail table).

**2026-12-12 (owner): legal pages + geo currency on cPanel.** `/terms`, `/privacy`, `/refund-policy` were word-checked against
ambitionhost.in/terms, /privacy, /refund (text identical); the domain conditions in Terms now carry the live numbering (1-9, 11-22,
the live page skips 10); `/refund` 301s to `legal.refund` (`ambition.live_redirects`). First-visit currency: the portal server has no
CDN country header, so visitors abroad got INR; `geo.lookup_url` now defaults to `https://api.country.is/{ip}` (blank env = on,
`GEOIP_LOOKUP_URL=off` disables, cached a day per IP, 1.5 s timeout, private IPs skipped). Test in `CurrencyTest`.

**2026-12-12 (owner): transfers between currencies go through staff.** When the recipient bills in another currency (INR
service -> USD account), `ServiceTransfers::check()` returns `needsAdmin` instead of refusing: the client sees "This transfer
needs our team" + "Send request to our team" (`admin_review=1`), confirms with the emailed code, a **billing ticket** is opened
(`service_transfers.ticket_id`), the recipient accepts (status `awaiting_admin`, nothing moves), then staff (clients.edit) open
`/admin/transfers/{id}`, set currency + renewal amount (prefilled from the catalogue: plan quote / TLD renew price) and
**Complete transfer** (`approve()`: moves the item, sets `currency` + `recurring_amount`, audits old/new, closes the ticket, emails both)
or **Reject** with a reason. Migration `2026_12_18_000002` (needs_admin, ticket_id, old/new currency + amount, admin_note); staff
sidebar badge + bell alert for transfers waiting for staff. Test added; suite 318 passed.
**2026-12-12 (owner): email two-step, staff-only email change, service/domain transfers, colourful portals.**
- Email two-step sign-in (clients): `users.email_two_factor_at`; toggle + password at `dashboard.security.email`; login sends a
  6-digit code (`App\Services\Auth\OneTimeCode`: cache array, hashed, 10 min, 5 tries, resend once a minute, `OneTimeCodeMail`,
  code never in the subject; `LogSentEmail` now also redacts subjects). Challenge view handles `method` app|email, resend route
  `two-factor.resend`. Authenticator apps are staff-only now (`security.start` 404 for clients; a client's old TOTP still works and can be turned off).
- Clients can no longer change their login email (`AccountRequest` has no email; account page shows it read-only + "Ask support").
  Staff: `admin.clients.email` (email + reason, audited old/new) and `admin.clients.two-factor` (on/off, also clears a client's old TOTP),
  "Login email & two-step" card on the client page (clients.edit; staff accounts need staff.manage).
- Transfers: `service_transfers` table (never deleted, email snapshots, IPs), `App\Models\ServiceTransfer`,
  `App\Services\Transfers\ServiceTransfers` (check/request/accept/decline/cancel/expireStale), `ServiceTransferMail`.
  Client `/dashboard/transfers`: pick an active service/domain + the recipient's registered email -> code emailed to the owner ->
  recipient accepts in their client area (7 days). Blocked by an unpaid invoice, an open transfer, staff/closed/self recipient or a
  different billing currency. Old invoices stay with the old owner. Admin: `/admin/transfers` log (clients.view) + Transfers tab on the client page.
- Portal colour: `x-ui.page-header` is a colour banner (`.page-banner`, `icon` + `tone` props, all admin/client headers have icons);
  cards get a cycling colour top strip and table heads a cobalt tint inside `.portal-glow`.
- Tests: `tests/Feature/Billing/TransferAndTwoStepTest.php`; TOTP test uses a staff user. Suite: 317 passed.
- Next step: set real SMTP in production `.env` (codes are emailed); optionally restyle the hand-built filter bars in admin lists.
**2026-12-12 (owner): login page + email code for the client area.** `x-auth-shell` puts the brand panel left and the form
right (aurora, colour strip, gradient chips) for login/register/reset. The `email.code` middleware now guards `/dashboard` and every
`dashboard.*` route, not only checkout: a new account opens its client area only after the 6-digit code (`EmailCode`, sent at
sign-up; imported WHMCS clients and staff are pre-verified). Test: `AuthTest::test_the_client_area_opens_only_after_the_email_code`.
Production needs real SMTP in `.env` (`MAIL_MAILER=smtp`, …; test from /admin/settings), locally codes go to the log.
Also fixed: client invoice/credit-note PDFs send `X-Robots-Tag: noindex`; refund over-limit errors land in the `refund` bag.
Full suite: 313 passed.

**2026-12-12 (owner): header like the live site.** Offer utility bar above the header (`ambition.offer_bar`, prices from
`ambition_pricing.domain_offers`, links to `/offers#special-offers`); primary nav Domains, Hosting, VPS, **AI VPS** (`hosting.agent`),
Email; Agency only in the footer; AI Hosting retired (`/ai-hosting` 301 → AI Agent VPS, removed from footer and sitemap; the `ai`
pricing group stays configured but has no page). Tests moved from the AI page to shared/cloud pages.

**2026-12-12: Colourful redesign (owner request) + speed + live legal text.**
- **Speed:** local TTFB 1.5–2.2 s → ~0.17 s by enabling OPcache in `C:\xampp\php\php.ini` (backup `php.ini.bak-2026-12-12`; `artisan serve`
  must be restarted to pick it up). `public/.htaccess` now compresses text (deflate/brotli) and caches `/build/assets/*` for a year
  (immutable); `layouts/partials/head` preloads the two first-paint fonts. Production still needs `php artisan optimize` + OPcache.
- **Homepage:** centred hero (`components/home/hero`: aurora glows, `.text-shine` headline, domain search in the middle with a
  `glow` gradient ring, 4 coloured product shortcuts, global copy from `ambition.home.headline/lead/shortcuts`), stats strip,
  coloured product tiles, compact plan cards, coloured TLD cards, speed model + checklist tiles, tabs showcase, FAQ, animated CTA.
  Removed from home: data-center art, IOPS chart, compare matrix (linked to `/hosting/shared#compare`).
- **Site-wide colour:** new tokens `rose`, `cyan`, `cyan-bright`, `amber-tint-deep`; classes `.tile/.tile-chip/.tile-wash/.feature-tile/
  .vps-tile/.aurora/.text-shine/.ring-spin/.float-y/.grad-move/.portal-glow` (CLAUDE.md §6). `x-feature-card`, `x-product.steps`,
  `x-ui.stat` are coloured tiles; `x-product.plans` is compact by default (`plan-card` `compact` + `accent`); `x-cta-band` animated by
  default; `x-page-hero` has the aurora; VPS cards have colour strips. Footer: one help panel, coloured column chips, no wordmark.
- **Admin + client portal:** gradient active sidebar link, sidebar icons coloured by position, animated gradient line under the
  topbar, `.portal-glow` canvas, coloured KPI tiles, coloured quick actions on the client dashboard.
- **Legal:** `/terms`, `/privacy`, `/refund-policy` now carry the live ambitionhost.in wording as is (brand/email from config).
  `/acceptable-use` is unchanged (the live site has no AUP page). Note: live Terms say the money-back covers VPS, the live Refund
  page says VPS is non-refundable: owner to decide which wording wins.
- **Next step:** owner review of inner pages; then restyle the remaining hand-built cards on individual pages (contact, domains,
  status, cart) and admin sub-pages (forms, tables) in the same tile style.

**2026-12-11: Milestone 3A — Client Email/Activity Logs, Email Template Editor, Mass Mail & Direct PDF GST Invoices complete.**
- **Automatic Email Log + Client Profile Tabs (`database/migrations/2026_12_17_000001`, `App\Listeners\LogSentEmail`, `EmailLog`, `admin/clients/show.blade.php`):** Automatically logs every outgoing mail via `MessageSent` (redacting 6-digit OTPs and passwords), adds full-width **Emails** (preview body + 1-click Resend via `admin.clients.emails.resend`) and **Activity** tabs to `/admin/clients/{user}`.
- **Admin Email Template Editor (`App\Services\Mail\EmailTemplateManager`, `EmailTemplateController`, `/admin/email-templates`):** Manages 6 built-in templates (`order_confirmation`, `invoice_reminder`, `invoice_overdue`, `ticket_replied`, `vps_ready`, `welcome_client`) with DB overrides, safe literal `strtr()` token rendering, rendered preview, send-test to staff, and reset-to-default (`mail.templates` RBAC).
- **Admin Mass Mail (`MassMailController`, `MassMailMessage`, `/admin/mass-mail`):** Filter clients by account status, service status, product group, or billing currency; preview live recipient count; queue personalized emails (`{{client_name}}`, `{{client_email}}`, `{{client_number}}`, `{{brand}}`) with `EmailLog` & `AuditLog` tracking.
- **Direct Downloadable PDF GST Invoices (`App\Services\Billing\InvoicePdf`):** Zero-dependency pure-PHP A4 `%PDF-1.4` generator with seller/client GSTIN, Place of Supply, SAC, CGST/SGST/IGST breakdown, LUT export note, and captured payments, wired to **Download PDF** on both Client (`dashboard.invoices.pdf`) and Admin (`admin.invoices.pdf`).
- **Verified & built:** Migrated DB (`59.40ms`), rebuilt Vite bundle (`npm run build`), warmed Blade views (`php artisan view:cache`), and passed **51 tests (934 assertions)** across `Milestone3CommunicationAndPdfTest` (5), `ClientIdentityTest` (6), `BillingBlueprintTest` (7), `CheckoutTest` (9), `AdminTest` (10), `StaffRolesTest` (9), `LightThemeTest` (4), and `RouteAuditTest` (1).

**2026-12-11: Module 3 — High-Scale Admin Operations (CSV Export, `25/50/100/250` Pagination, Bulk Actions) complete.**
- **Shared High-Scale Helper (`App\Support\AdminTable`, `resources/views/admin/partials/bulk-bar.blade.php`, `search.blade.php`):** Added `AdminTable::perPage()` (`25/50/100/250`, defaulting to `50`) and `AdminTable::streamCsv()` (UTF-8 BOM, cursor-streamed row-by-row for low memory, `csvSafe()` Excel formula-injection protection) plus reusable bulk-action bar with select-all JS.
- **5 Admin Modules Upgraded (Services, Clients, Invoices, Orders, Wallet):**
  - **Services (`admin.services.export`, `admin.services.bulk`):** Filtered CSV export, selectable rows/page, bulk `suspend / unsuspend / provision` (`services.manage`).
  - **Clients (`admin.clients.export`, `admin.clients.bulk`):** Filtered CSV export (never leaks `support_pin` or passwords), selectable rows/page, bulk `activate / deactivate / close` (`clients.edit`) with self & last-admin protection.
  - **Invoices (`admin.invoices.export`, `admin.invoices.bulk`):** Filtered CSV export, selectable rows/page, bulk `remind` (queues `InvoiceReminder`) & `cancel` (`invoices.manage`, skips paid invoices).
  - **Orders (`admin.orders.export`, `admin.orders.bulk`):** Filtered CSV export, selectable rows/page, bulk `accept / cancel / fraud` (`orders.manage`).
  - **Wallet (`admin.wallet.export`):** Filtered transaction ledger CSV export & selectable rows/page.
- **Verified & built:** Rebuilt Vite assets (`npm run build`), warmed Blade views (`php artisan view:cache`), and passed **HighScaleAdminOpsTest** (3/3, 63 assertions), **AdminTest** (10/10, 247 assertions), **StaffRolesTest** (9/9, 236 assertions), **LightThemeTest** (4/4, 17 assertions), and **RouteAuditTest** (1/1, 52 assertions) after final edit (plus `AdminDomainsTest`, `OrdersTest`, `ClientIdentityTest`, `WalletTest` earlier on identical backend).

**2026-12-11: Module 2 — Payment Gateways Admin UI (`/admin/gateways`) + Dodo Payments + Offline Bank/UPI complete.**
- **Admin Payment Gateways UI (`admin.gateways`, `admin.gateways.update`, `admin.gateways.test`):** Added `Payment gateways` under Settings in `layouts/admin.blade.php` with `gateways.manage` RBAC permission (`config/permissions.php`). Admins can enable/disable **Razorpay**, **Stripe**, **Dodo Payments**, and **Offline Bank / UPI**, store encrypted write-only API & webhook secrets in `site_settings` (`App\Services\Payments\PaymentGatewaySettings`), copy exact webhook URLs, toggle Dodo Test/Live mode, and test API connectivity with 1 click without editing `.env`.
- **Dodo Payments & Offline Drivers (`DodoGateway`, `OfflineGateway`, `GatewayManager`):** Implemented Dodo hosted Checkouts (`live.dodopayments.com` / `test.dodopayments.com`), server-side return verification (`invoices.dodo.return`), and Standard Webhooks verification (`webhooks.dodo`); added Offline Bank Transfer / UPI option that displays saved UPI ID, NEFT/IMPS/RTGS details, and instructions directly on unpaid client invoices (`dashboard/invoices/show.blade.php`).
- **Verified & built:** Rebuilt Vite bundle (`npm run build`), warmed Blade cache (`php artisan view:cache`), and passed **51 targeted tests (866 assertions)** across `PaymentGatewaysAdminTest` (6), `PaymentGatewayTest` (5), `CheckoutTest` (9), `BillingBlueprintTest` (7), `AdminTest` (10), `StaffRolesTest` (9), `LightThemeTest` (4), and `RouteAuditTest` (1).

**2026-12-10 (owner): Admin Pricing & TLDs shows only what is sold.** `PricingController::index` lists only plans in the catalogue
(`CatalogCompiler::fromConfig()`, 77 plans in 11 groups) and notes how many old plans are hidden. Migration
`2026_12_16_000004_remove_retired_plans` deletes retired plans (old VPS/managed/optimised, reseller, SSL, old cloud/email/shared) with
their prices when no service uses them; a retired plan still on a client service stays, off sale, for its renewals. TLDs unchanged (42 = catalogue).
**296 tests pass.** Live server: `php artisan migrate`.

**2026-12-10 (owner): AI Agent VPS plans live + DeveloperJet setup links + footer.** The 10 agent plans (Maple ₹799 … Infinity ₹16,549, same as
ambitionhost.in/agent-hosting) were in config but never in a seeded DB, so `/agent-hosting` showed no cards: migration
`2026_12_16_000003_add_agent_vps_plans` inserts only missing agent plans (existing admin prices untouched). Each card now has
"One-click setup on DeveloperJet" links like the live page (`components/product/setup-links`, map in `ambition.setup_links.agent`:
n8n / Hermes (cli, workspace) / OpenClaw / AI Bundle per plan size, UTM `agent_vps`; Titan/Infinity: "See DeveloperJet plans").
Our own "Get {plan}" add-to-cart stays. Agent plans render as a carousel like the live page (`x-product.plans carousel`,
"10 plans · … · 01–04 / 10" pill + ←/→ buttons, `initCarousels` in `resources/js/ui.js`). Footer layout kept as before (owner: only links
updated: Agency Hosting, AI Agent VPS, AI Hosting in the Hosting column).
**Live server:** `php artisan migrate` (adds agency + agent plans).

**2026-12-10 (owner): Agency hosting back in the top nav (in place of AI Hosting).** `/hosting/agency` (`hosting.agency`,
`hosting/agency.blade.php`, copy `ambition.products.agency`, CTA `ambition.cta.agency`), group `agency` in `ambition_pricing.php`:
Starter ₹2,325 / Growth ₹4,650 (popular) / Power ₹9,300 / Enterprise ₹18,600 a month (20 / 40 / 80 / 160 cPanel accounts, paid
upgrade to 250 / 500 / 1,000 / 2,000, 250–2,000 GB NVMe, 2c/4GB or 4c/8GB per account); yearly = 12 × monthly; USD/EUR auto-converted
(owner may set explicit prices in /admin/pricing). Migration `2026_12_16_000002_add_agency_plans` adds/updates only the agency plans on a
seeded DB (no other admin price touched); `/agency.php` 301s to the page. AI Agent VPS stays in the VPS menu; AI Hosting moved to the footer only.

**2026-12-10 (admin layout pass): Every admin page reorganized with full-width tables & unified toolbars.**
- **Full-width data tables (no side-card squeeze):** Reworked `admin/clients/index.blade.php` (moved `Verify a caller` inline beside Search/Role inside a unified top toolbar card; full-width 8-column table with email truncation + `Open` action), `admin/clients/show.blade.php` (full-width record tabs with domain links above a balanced `Details / Wallet / Access` grid), `admin/dns/providers.blade.php` (full-width providers table above a 2-column Nameservers + Setup guide grid), `admin/staff/index.blade.php` (full-width staff table above a 4-column Add staff card), and `admin/orders/show.blade.php` (`2xl:grid-cols-[minmax(0,1fr)_21rem]` so order items get full width at 1280px–1440px).
- **Consistent toolbars, truncation & pagination:** Wrapped `admin/partials/search.blade.php`, `admin/wallet/index.blade.php`, `admin/dns/index.blade.php`, and `admin/audit.blade.php` in matching `bg-paper border-line-sky rounded-xl shadow-xs` toolbar cards; added cell truncation (`title` tooltip) to `admin/invoices/index.blade.php`, `admin/tickets/index.blade.php`, and `admin/vps-nodes/index.blade.php`; standardized `admin.partials.pager` across Wallet & DNS Manager.
- **Verified & built:** Rebuilt Vite bundle (`npm run build`), warmed Blade views (`php artisan view:cache`), and passed **58 targeted tests (976 assertions)** across `AdminTest`, `ClientIdentityTest`, `AdminDomainsTest`, `StaffRolesTest`, `OrdersTest`, `DnsManagerTest`, `KvmDriverTest`, `LightThemeTest`, and `RouteAuditTest`.

**2026-12-10 (admin UI polish, owner request "premium"):** `layouts/admin` body has class `adm`; `app.css` admin block: 16px base
(public site stays 17px), 15rem sidebar with a cobalt→indigo active marker, page headers with a hairline, denser tables
(`.adm .ui-table`), button depth. Lists fit 1280px without sideways scroll (orders, services, client page, servers, staff,
audit, domains): long emails/domains truncate with a title tooltip, server Test / Load packages moved into the ⋯ menu,
domain auto-renew + lock in one column, DNS as an icon button. Pricing grid still scrolls by design; on phones tables scroll inside their card.

**2026-12-10 (performance pass): Admin load latency & DB scalability optimizations complete.**
- **Zero-scan `ThemeManager` boot path (`app/Services/Brand/ThemeManager.php`):** Added `resolveThemeDir()` so `exists()`, `assets()`, `stylesheets()`, and `use()` short-circuit for the `default` theme and check the exact theme directory without scanning every theme folder (`glob()` / `File::allFiles()`) or flushing the Blade view finder needlessly on every HTTP request.
- **`StaffNotifications` query aggregation + 20s cache (`app/Services/Admin/StaffNotifications.php`, `app/Providers/AppServiceProvider.php`):** Registered `StaffNotifications` as a singleton, consolidated 15–18 uncached admin sidebar/bell SQL queries (including duplicate `badges()` calls and the N+1 `CronRun` check) down to 6 compact aggregate queries, and added per-request memoization + 20-second `Cache::remember` in production (bypassed cleanly in `runningUnitTests()`).
- **SQLite WAL mode + 10k–50k+ composite DB indexes (`config/database.php`, `database/migrations/2026_12_16_000001_add_performance_indexes.php`):** Enabled `journal_mode=WAL`, `synchronous=NORMAL`, and `busy_timeout=5000` for SQLite; added portable composite indexes across `domains`, `services`, `invoices`, `orders`, `tickets`, `cron_runs`, and `audit_logs` (non-TEXT columns only for MySQL/MariaDB & SQLite compatibility).
- **Verified benchmark & tests:** Warmed Blade view cache (`php artisan view:cache`); warm HTTP kernel hits measured **8 SQL queries / 2.1ms SQL / 92.24ms total** on `/admin/clients` and **15 SQL queries / 3.23ms SQL / 161.09ms total** on `/admin/domains`. Passed 57 targeted tests across `AdminDomainsTest`, `AdminTest`, `StaffRolesTest`, `ThemeTest`, `OrderAlertsTest`, `DomainBlueprintTest`, `WhiteLabelTest`, `LightThemeTest`, and `RouteAuditTest`.

**2026-12-10 (late): Blueprint updated + Module 1 (Admin Domains) 100% finalized for 10,000+ domain scale.**
- **Blueprint (`notes/BLUEPRINT.md` §8):** Added the One-Module-at-a-Time WHMCS Competitor Finalization Roadmap (scalable high-density tables, pagination `25/50/100/250`, CSV/Excel export, bulk actions, 3-option DNS, Payment Gateways Admin UI for Razorpay/Stripe/Dodo, GitHub push per milestone).
- **Admin Domains (`admin.domains`, `admin.domains.show`, `admin.domains.export`, `admin.domains.bulk`):**
  - Replaced tall card lists on `/admin/domains` with a compact WHMCS-style data table, 5 clickable KPI summary tiles, clear labeled filters (search by domain/client/email/`#`, status, registrar, auto-renew, expiry window, staff queue, rows per page `25/50/100/250`), bulk actions (`auto_renew_on/off`, `lock_on/off`, `sync`), 1-click row toggles, and streamed UTF-8 BOM **CSV/Excel export** (`domains-YYYY-MM-DD.csv`).
  - Added dedicated `/admin/domains/{domain}` Manage page (Registrar selector, Status, Registration/Expiry dates, First/Recurring billing, Auto-renew & Registrar lock switches synced with API, NS1–NS4 editor + Reset to default NS, 1-time EPP code fetch, DNS Zone Editor link, and domain AuditLog).
- **Support PIN (owner, 2026-12-10):** every client account gets its own unique 6-digit PIN at creation (sign-up, admin order, WHMCS import: `User::booted()` `creating`); a staff account changed to client now also gets a PIN + client number (`updating`/`updated`, `ClientIdentityTest`).
- **Next module to execute:** **Payment Gateways Admin UI (`/admin/gateways`)** — configure, enable/disable, and test **Razorpay, Stripe, Dodo Payments**, and Offline Bank/UPI from the Admin panel without editing `.env`.

**2026-12-10: Milestone 1 (UI/UX Redesign + Starter Theme Kit) & Milestone 2 (License-Free KVM VPS + Workflow PDF) complete.**
- **Milestone 1 (UI/UX Redesign + Starter Theme Kit):** Finalized the shadcn-style Blade UI Kit (`resources/views/components/ui/*`, `notes/UI-KIT.md`) across public pages, client portal, and admin shell while keeping all `LightThemeTest` and `RouteAuditTest` guards green. Added conversion CTAs to `components/home/hero.blade.php`, WHMCS-style **New order** CTA on `admin/dashboard.blade.php`, **KVM VPS** quick action on `dashboard/index.blade.php`, and **Download starter theme** (`GET /{admin}/themes/starter-kit`, `ThemeController::starterKit()`) on `/admin/themes` so any company can customize Blade views while inheriting centralised Admin Pricing (`PricingService`, `<x-price>`, `<x-tld-price>`) and brand settings.
- **Milestone 2 (100% License-Free KVM VPS + 3-Option DNS + SMTP Test + Workflow Comparison PDF):**
  - Added `App\Services\Virtualization\Drivers\KvmDriver` (`driver = kvm`, HTTPS port `8443`, Bearer token auth) supporting full VM lifecycle: `create`, `status` (CPU/RAM/disk/I/O/bandwidth + IPv4/IPv6), `start/stop/reboot/powerOff`, `reinstall`, `resetPassword`, `console` (HTML5 noVNC URL), `suspend/unsuspend`, `resize`, and `terminate`.
  - Created open-source bare-metal KVM node agent in `scripts/kvm-agent/` (`agent.py` FastAPI + `libvirt` + `qemu-img` + `cloud-localds` + `noVNC`, `install.sh` for Ubuntu 24.04 / Debian 12, `requirements.txt`, `README.md`).
  - Extended `ProxmoxDriver` with optional `vnc_proxy_url` (noVNC websocket proxy) and `allow_reinstall=1` (clone/config/start rebuild) while keeping default behavior backward-compatible.
  - **3-Option DNS Hosting (`App\Services\Dns`):** Added `WhmDnsDriver` (`whm_dns`: WHM API 1 `adddns` / `dumpzone` / `addzonerecord` / `removezonerecord` / `killdns` — creates standalone DNS zones only without adding cPanel accounts), alongside `CloudflareDriver` and `PowerDnsDriver` + 1-click 2GB VPS installer (`scripts/dns-vps/install-powerdns.sh`). Marking a cluster provider Default auto-syncs its nameservers site-wide.
  - **1-Click SMTP Test (`admin.settings.alerts.test-mail`):** Added "Send test email (SMTP)" button next to Telegram test in `/admin/settings#order-alerts`.
  - Added `notes/WHMCS-VS-AMBITIONHOST-WORKFLOW.md` and `notes/WHMCS-VS-AMBITIONHOST-WORKFLOW.pdf` comparing every WHMCS workflow vs AmbitionHost.
- **Next step (Milestone 3):** WHMCS-parity admin & client additions: Client Activity Log & Email Log tabs on `/admin/clients/{user}`, Admin Email Template Editor + Mass Mail, Admin Payment Gateways configuration UI, downloadable PDF GST Invoices, and Credit Notes / Refunds / Quotes.

**Project status: 100% feature-complete for launch (Phase 7 + live catalogue sync done).** Every product, plan name and price
of https://www.ambitionhost.in (read 2026-12-06) is in the catalogue, monthly and yearly exactly as the live site (owner's
choice: no 1-year / 3-year discount invented; Business Email keeps the live 40% first-year yearly offer): Unlimited, Premium,
Cloud, the 39 named self-managed VPS plans in USA / India / Canada / Europe, Fully Managed VPS (Basic / Standard / Advanced:
a cPanel & WHM + server-team add-on for any VPS, not a separate server), Business Email, Business Gmail (Google Workspace), domain offers and the sales page; 37 TLDs,
the live `*.php` URLs 301 to the new pages, and the cart is a two-column page with in-place billing-period switching,
domain pairing, promo codes (`/admin/coupons`), estimated GST and a sticky summary. Checkout charges GST on the discounted
amount. Agency, WHM Reseller and Optimised VPS were removed on the owner's instruction (pages 301 to Cloud Hosting / VPS).
Client **wallet** (staff add funds with a mandatory transaction ID after sales takes payment; no GST on top-ups; pay checkout
or invoices from it) and a short **Personal / Business sign-up** with a 6-digit email code before checkout. SSL certificates removed (301 to home); a **management plan is sold only with a VPS** (or to a client who already has one).
**137 tests pass** (PHP 8.2.12, Windows) incl. `LightThemeTest`, `RouteAuditTest`, `CartCouponTest`, `CatalogueTest`.
Playwright (2026-12-06): `/cart` (empty and filled with a promo), `/hosting/vps`, `/admin/themes`, `/admin/coupons` and the
coupon form at 360 / 1280 px: no overflow, no AA contrast failures (the scan cannot measure text on the cobalt gradient
controls; those are white-on-cobalt by design). What is left is launch work with real credentials: see the checklist below.

**Phase 6: client portal, VPS control panel and plug-and-play themes: complete.** Laravel 12 (PHP 8.2+, `composer audit`
clean); sidebar client portal with KPI cards, Pay all, SSO quick actions; `/dashboard/vps/{service}` with Virtualizor,
Proxmox VE and SolusVM drivers; `/admin/themes` with a theme gallery, staff-only live preview, 1-click activation and a
validated ZIP installer; bundled themes `default` (the approved light UI) and `cloud-pro`.
**115 tests pass** (PHP 8.2.12, Windows), including `LightThemeTest`, `RouteAuditTest`, `ThemeTest` (every public page
renders under `cloud-pro`) and `VpsControlTest`. Playwright: no overflow at 360 / 1280 px on `cloud-pro` home, shared, VPS.

Fix (after Phase 6): the live VPS status was cached as a `VpsStatus` object, which Laravel 12 cannot unserialize
(`cache.serializable_classes = false`), so `/dashboard/vps` returned 500 with a file/database cache. It is now cached as an
array, and the test suite serializes the array cache like production so this class of bug fails in CI.

**Phase 5: WHMCS replacement backend: complete.** The app now runs the business end to end without WHMCS:
white-label brand + theme engine, geo-IP default currency, 2FA and legacy WHMCS passwords, automated provisioning
(cPanel/WHM, DirectAdmin) and registrars (Namecheap, ConnectReseller, Cosmotown), DNS / registrar lock / EPP, SSO into the
control panel, downgrades, ticket attachments, renewal + overdue crons, the `/admin` control center (roles, pricing grid,
servers, registrars, clients, services, domains, invoices, tickets, brand settings, audit log, cron health) and the
**WHMCS importer** (`php artisan whmcs:import` + `/admin/migrate-whmcs`).
**92 tests pass on PHP 8.2 (Docker `php:8.2-cli`) and PHP 8.3**, including `LightThemeTest` and `RouteAuditTest`.
Playwright: AA contrast passes and nothing overflows at 360 / 1280 px on the 19 new admin/client pages.

Earlier: bright "Daylight & Cobalt" theme approved by the owner (2026-12-06), keep it. Navbar is one line in the order
Logo · Domains · Hosting (Premium, Unlimited, WordPress, Cloud) · VPS (Self-managed, Fully managed) · AI Hosting · Email & Security · [INR | USD] · Cart · Client login.

✅ **Pushed to GitHub:** branch `claude/confident-goodall-a38udz` on `ambitionteams/replace_fonted` (Phases 1–5).

## 2026-12-09: owner's new rules (built with parallel agents, see `notes/SRS.md` for the full spec + status)
New account / new developer: read `CLAUDE.md`, then **`notes/SRS.md`** (requirements, status, open questions), then this file.
- **Domains: buying is manual, NS/DNS automatic.** A paid register/transfer/renew is never sent to a registrar: the domain keeps
  `pending_action` / `pending_years` / `pending_since` and appears first in `/admin/domains` ("Waiting for staff" banner, `?tasks=1`).
  Staff press **Mark active** (choose the registrar account + expiry) or **Mark renewed** (`admin.domains.action`: `mark_active |
  mark_renewed | task_done | expiry | sync`). Nameservers, DNS, lock, EPP and sync still go through the API (`DomainOperations`).
  **BigRock** = `'manual' => true`: NS/DNS/lock are saved and a `manual_task` line is raised for staff (Done button). Migration `2026_12_15_000001`.
- **Registrar modules live in `config/registrars.php`** (label, class, docs, fields, manual, experimental). Drivers: Namecheap,
  ConnectReseller (now ManagesDns), Cosmotown, Spaceship, Name.com, GoDaddy, Cloudflare Registrar (beta), Wix (experimental),
  Dynadot (api3), Porkbun, NameSilo, Epik (v2 Bearer), NameBright (OAuth), **Vebonix = LogicBoxes HTTP API**, **Sav.com** (the
  Postman API; NS only), BigRock (manual). Shared helper `RecordParts`. All tested with `Http::fake`; none tried on a live account yet.
- **Order alerts:** `OrderPlaced` (fired by `BillingService::placeOrder`) + `InvoicePaid` → `SendOrderAlerts` → `OrderAlerts`
  (Telegram via `App\Services\Notify\Telegram`, `OrderReceived` mail to sales, + domain team when a domain is in the order).
  `orders:remind-pending` (every 5 min) re-alerts paid orders not yet active every N minutes (default 30; unpaid orders: first alert only).
  Settings card "Order alerts" in `/admin/settings` (`admin.settings.alerts`, `.test`); `config/notify.php`; migration `000002`.
- **VPS automation:** `VpsDriverInterface` gained `create/suspend/unsuspend/terminate/resize` (Virtualizor, Proxmox, SolusVM, Simulator).
  Plans with `server_module = vps` are built by `VpsManager::provision()` on payment (node by location + capacity); the root password
  is never stored (client gets `VpsReady` mail, resets it in the panel). Shared `components/vps/panel` used by client and the new admin
  service screen `admin.services.show` (+ `admin.services.vps.*`). A failed hosting/VPS create goes back to `pending` with the error. Migration `000003`.
- **Currency INR / USD / EUR:** first visit India → INR, elsewhere → USD (EUR only by choice). Billing: India always INR + GST; abroad USD,
  or EUR if the client chose EUR (0% export, Stripe). EUR rate 0.0102 (owner to confirm). Migration `000004` adds EUR to seeded DBs.
- **AI Agent VPS** (`/agent-hosting`, group `agent`, 10 plans Maple ₹799 … Infinity ₹16,549, monthly; yearly = 12×). Treated as a VPS
  (`Service::SERVER_GROUPS`, `VPS_GROUPS`). Run `php artisan db:seed --class=PricingSeeder` on existing DBs.
- **Staff roles like WHMCS** (`config/permissions.php`, `StaffRole`, `Permissions`, `/admin/staff`, `/admin/staff/roles`; system roles
  Administrator, Billing, Support, Sales, Domain team, Managed team + custom roles). Migration `000005`.
- **Tests: 232 pass** (full suite, 2026-12-09) incl. new `JsonLdTest` (Blade `@context` directive bug fixed via `App\Support\JsonLd`).
- **SRS:** `notes/SRS.md` + `notes/SRS.pdf` (rebuild: `node notes/build-srs-pdf.mjs notes/SRS.md notes/SRS.pdf` with playwright-core + marked).

## 2026-12-09 (evening): owner's Master Blueprint (`notes/BLUEPRINT.md`, PDF `notes/AmbitionHost-Master-Blueprint.pdf`)
- **EPP 60-day lock:** client button disabled (and POST refused) for `registrars.epp_lock_days` (60) from `registered_at`; after that a
  click never shows a code: `EppRequests` records it, opens a high-priority ticket, bell + Telegram + domain-team mail (`DomainTeamAlerts`).
  Admin `/admin/domains?epp=1`: "Get EPP code from registrar" (shown once, never stored) + "Mark sent" (closes the ticket). Transfers + renewals stay.
- **TLD auto-purchase:** `domain_tlds.auto_purchase` switch in /admin/pricing; ON + API registrar → paid register/renew go through the API
  at once; failure falls back to the manual Mark active flow. Transfers always manual. Migration `000006`.
- **Fixed nameservers:** `clients_can_change_nameservers` (default off, /admin/dns/providers); clients use the zone editor; staff can set NS.
- **Billing 10/5/3:** `billing:generate-renewals` raises the proforma renewal invoice 10 days before (due = service due date, reminder 1),
  `billing:send-reminders` at 5 and 3 days, `billing:process-overdue` suspends on the due date + client mail + staff Telegram/mail/bell
  (`RenewalReminders`, `OverdueAlerts`, `InvoiceReminder` mail). Config `renewal_invoice_days`, `reminder_days`, `suspend_after_days = 0`.
  Daily crons now run 06:10–07:20 IST so the UTC app date equals the Indian date. Migration `000007` (+ unique wallet `topup_key`).
- **Renewals bill the service's own recurring amount** (WHMCS rule; imported / staff-edited prices kept); downgrade → catalogue price.
  Domains: `recurring_amount` is per year.
- **Sales report** `/admin/reports/sales` (+ CSV, dashboard card): plan / TLD-wise units and revenue for 7d / 30d / 1y per currency,
  status report (active, renewing in 10/30 days, suspended). `SalesReport`. Sales role: reports + wallet top-up; Domain team: + tickets.
- **WHM:** API token or root password auth, "Load packages" (`listpkgs`), plan → package select in /admin/pricing. Migration `000008`.
- **Orders module (WHMCS):** `/admin/orders` list / detail / accept / cancel / fraud / pending / delete, **Add new order** for a client
  (plans, domain register / transfer / renew, promo, staff price override audited, invoice / wallet / mark paid), order IP, staff-placed
  alerts. `OrderManager`, `BillingSummary` + `components/billing-summary` (first payment, recurring, cycle, dates) on admin + client. Migrations `000009`, `000010`.
- **Client # and support PIN:** `users.client_number` (WHMCS id kept on import, new = max+1), `users.support_pin` (unique 6 digits,
  client can regenerate), `User::search()` (name, email, company, GSTIN, phone, domain, client #, PIN), admin "Verify a caller by PIN". Migration `000011`.
- **WHMCS import completed:** first / recurring amounts, one-time / free cycles, credit → wallet, invoice numbers kept, per-row errors,
  `--products`, service passwords with `WHMCS_CC_ENCRYPTION_HASH` (`WhmcsCrypt`). Owner guide: **`notes/WHMCS-MIGRATION.md`**.
- Known gap: Proxmox VNC console needs a websocket proxy (power + password reset work; VNC works on Virtualizor / SolusVM).

### Client MCP for AI assistants + security pass (owner, 2026-12-18)
- `POST /mcp` (MCP Streamable HTTP, JSON replies; no new composer package because the server only runs `git pull`). 12 read-only tools
  (`ClientTools`): account, services, service, domains, domain (+ DNS records), invoices, invoice, orders, tickets, ticket, wallet,
  domain availability. Every query starts from the client's own relation; secrets never leave; ticket password lines masked.
- Auth: personal tokens (`/dashboard/ai-access`, sidebar "AI assistants", shown once, 30 / 90 / 365 days, max 10) or OAuth 2.1 sign-in
  (`/.well-known/oauth-protected-resource`, `/.well-known/oauth-authorization-server`, `/mcp/oauth/register|authorize|token`, consent page
  `mcp/authorize`). Tables `mcp_clients`, `mcp_tokens`, `mcp_auth_codes` (migration `2026_12_22_000001`, **run migrate on the server**).
- Admin: Settings > AI assistants (MCP): on/off switch (default **off**) + Disconnect all AI apps. Docs guide `ai-assistants`, linked in the footer (Company > AI assistants (MCP)).
- Security pass: login (throttle + per-account lockout + session regenerate), 6-digit codes (hashed, 5 tries), checkout (prices,
  currency and gateway never from the request), client IDOR scan (every model route calls `own()`), mass assignment (no role / wallet
  fillable, no `$request->all()`), redirects and raw Blade output reviewed: no issue found. Added baseline CSP
  (`base-uri 'self'; object-src 'none'; frame-ancestors 'self'`) in `SecurityHeaders` (+ `SecurityHeadersBaselineTest`).
- Tests: `tests/Feature/Mcp/McpTest.php` (switch, tokens, isolation, secrets, staff/expired/revoked, OAuth PKCE + rotation, admin).

### Cancel service, delete inactive services / domains, rename a domain, docs facts (owner, 2026-12-18)
- Admin service page: **Cancel service** (any pending / active / suspended; record only, reason in the audit) and **Delete** (only when not
  active / suspended). Admin domain page: **Delete** (only when not active) and a **Domain name** field in the edit form (WHMCS-style swap:
  unique, tld from the longest known extension, mapping cleared; invoice lines + same-order hosting follow the new name, amounts unchanged; "Change name" link on the admin order). Routes `admin.services.cancel`, `admin.services.destroy`, `admin.domains.destroy`
  (permissions via the `admin.services.*` / `admin.domains.*` wildcards). Test `tests/Feature/Admin/CancelDeleteRenameTest.php`.
- Docs (owner's facts): domain transfer 5 to 7 days; refunds = refund policy page; backups daily, latest 7 days kept; cancel = support ticket;
  DNS / nameserver changes within about 24 hours; email storage per plan (5 / 10 / 50 GB per mailbox, Workspace 30 GB).
- Fixed: the live `/dashboard/transfers` 500 (log: `getKey() on string`) = a client with active domains but no active service; `ServiceTransfers::transferable()` merged into an empty Eloquent collection. Now `toBase()`; `TransferPageDomainsOnlyTest`.
  Note: WordPress plan specs still say 14 / 30 restore points (owner says 7 days).

### Help docs for clients (owner, 2026-12-18)
- `/docs` (index: category tiles) + `/docs/{slug}` (sidebar, steps, notes, prev/next, "Still need help?"): 14 guides in `config/docs.php`
  (account, ordering, invoices + renewals, wallet, register / manage / transfer domain, EPP code, cPanel hosting, business email, VPS,
  security, account-to-account transfers, support). `DocsController`, views `docs/*`, footer Company > Help docs, `DocsTest`.
- Owner to confirm (not written as fact yet): domain registration / transfer timings, refunds beyond the policy page, backup retention,
  cancellation flow (today: billing ticket), VPS OS list, mailbox storage per plan, who adds MX records, migration steps.

### Client sidebar, homepage copy, transfer code mail failure (owner, 2026-12-18)
- Client sidebar: "Billing" and "My VPS". Homepage: 10,000+ websites (`ambition.trust`). Footer: servers in India, USA, Canada, Europe and Singapore.
- Homepage comparison cards: no strikethrough; the "Also:" line lists what we offer too (Apache, other locations, weekly backups, international cards).
- `/dashboard/transfers` 500: the 6-digit `transfer_in` code mail threw when SMTP failed. `TransferController::sendCode()` now catches + `report()`s it and shows a plain error (nothing saved); `TransferMailFailureTest`. SMTP must work (Admin > Settings > SMTP) for codes to go out.

### Domain mapping: API details of the chosen account + dismissible notifications (owner, 2026-12-16)
- `/{admin}/domains/mapping/{domain}`: choosing a registrar account in "Registrar account (API)" opens its API details right below
  (`[data-reg-panel]`, `initRegistrarPanels` in `ui-kit.js`): API user / username / IP filled in, keys blank (= keep, never echoed).
  **Test connection** checks the typed details without saving; **Save details** saves (encrypted) and tests. Route
  `admin.domains.mapping.account-update` (PUT, `registrars.manage`), `DomainMappingController::updateAccount()`, audited without secrets.
- Admin bell (`layouts/admin`, `[data-staff-alerts]`, `initStaffAlerts`): close (X) button, Dismiss per alert, Dismiss all, Show dismissed.
  Dismissed keys = hash of the alert text in localStorage `ah_dismissed_alerts`, so an alert comes back when its count changes; bell
  badge and the sidebar "N items need attention" line follow what is still showing.

### Servers list + one support email (owner, 2026-12-16)
- `/{admin}/servers`: active servers in the table, inactive ones (old WHMCS servers) folded under "Inactive servers (N)" with
  **Delete unused inactive servers** (`admin.servers.destroy-inactive`, owner 2026-12-16 later the same day: "inactive ko delete hi kar do"):
  deletes every inactive server with no active/suspended account and no product pinned to it (old services keep their record, server link
  cleared). `WhmcsImporter::servers()` now brings only WHMCS servers that hold an Active/Suspended account, so they do not come back.
  Row partial `admin/servers/partials/row`. Tests: `InactiveServersTest`.
  Each server shows its IP under the hostname (`Server::resolveIp()`: hostname if it is an IP, else DNS A record on the live refresh).
- Emails: only `support_email` (support@ambitionhost.com) and `sales_email` (sales@ambitionhost.com). `billing_email` and
  `abuse_email` are gone (config, Brand settings, .env.example); invoices, invoice PDF, checkout, client invoice, AUP and overdue
  alerts use the support address; contact page lists Sales + "Support, billing and abuse". Saved site_settings / .env values still
  win: set them at Admin > Settings > Brand.
- Tests: `tests/Feature/Admin/ServerListTest.php`.

### Service product details like WHMCS (owner, 2026-12-16)
- Service page (`/{admin}/services/{id}#details`, services.manage): **Product details** form = plan (any catalogue plan), server, account
  username, domain, dedicated IP, status, panel password (write-only, blank = keep). Save changes only the record (audited
  `service.details_updated`, no password in the log); ticks run module commands on the server: Change package (package typed or picked
  from the servers' loaded packages, kept in `provider_data.server_package`) and Change password. `Admin\ServiceDetailsController`,
  route `admin.services.details`. Test `tests/Feature/Admin/ServiceDetailsTest.php`. Full suite 421 passed.

### Staff security inside the admin + Add new client (owner, 2026-12-16)
- **Password & two-step in the admin:** `/{admin}/security` (`admin.security*`, every staff member, `config/permissions.php`) reuses
  `Client\SecurityController` (redirects follow the route prefix via `home()`), view `admin/security` = password card + shared
  `partials/security` (also used by `dashboard/security`). New `password()` action (10+ chars, audited `account.password_changed`).
  `EnsureStaff` now sends staff without 2FA to `admin.security` (and lets those routes through). Account menu + My profile link there.
  The client area is reached only via "Client area" / Login as client.
- **Add new client:** `GET /{admin}/clients/create` + `POST /{admin}/clients` (`admin.clients.create|store`, permission clients.edit or
  orders.manage), `Admin\StoreClientRequest` (BillingDetailsRequest + email, account type, optional password; blank = random, client
  uses Forgot password), optional welcome email, "Create and add an order" goes to `admin.orders.create?client=`. Buttons on Clients
  and on Add new order ("New client", and in the no-match line). Audit `client.created`.
- Admin dashboard greeting + date use IST (`now('Asia/Kolkata')`; the app clock stays UTC).
- Tests: `tests/Feature/Admin/AdminSecurityAndNewClientTest.php`. Full suite 420 passed.
- **Next step:** owner pulls on the server (`git pull && ea-php84 artisan optimize:clear`, no migration).

### SaluteHost reports for Administrators (owner, 2026-12-16)
- SaluteHost (`C:\laravel\jixpay-jixweb-final`, github pandeydeepak2000/jixtech, Laravel 11) runs on the same VPS in another cPanel
  account. `/{admin}/salutehost` (`Admin\SaluteHostController`, Administrators only: route map `staff.manage` + `isAdministrator()` check)
  reads its MySQL database through the `salutehost` connection: `App\Services\SaluteHost\SaluteHostSource` (login entered on the page,
  site_settings `salutehost_db_*`, password encrypted + write-only, every session `SET SESSION TRANSACTION READ ONLY`, applied only on
  that page) and `SaluteHostReport` (SELECT only; each section null = "Not available" if a table/column is missing).
- Shows: sales of paid orders for a period (this month, last month, week, 7/30 days, year, custom dates), what sold (domain
  register / renew / transfer, hosting new / renew, VPS (Hermes) new / renew, from `orders.items` JSON: domain, bundle, hermes,
  hosting_renewal, hermes_renewal), TLDs, payment methods, 12 months table, domains / hosting / VPS by status, expiring domains,
  WHM servers with active / suspended / pending accounts vs max, wallets, open tickets, latest 25 paid orders.
- Top bar: "AmbitionHost | SaluteHost" switch (Administrators only) + sidebar "SaluteHost reports". Test `SaluteHostReportTest`.
- Next step (owner): in the SaluteHost cPanel > MySQL Databases make a user with SELECT only on its database, enter it on the page.
### WHMCS unpaid invoice numbers, ticket order, Switch to other dashboards (owner, 2026-12-16)
- `Invoice::displayNumber()`: an unpaid invoice from WHMCS (no number yet) shows its WHMCS invoice id (e.g. `133990`), not
  "Proforma P-{our id}"; our own unpaid invoices stay "Proforma P-…". Admin invoice search also matches `legacy_whmcs_invoice_id`.
- Admin tickets: list sorted by last reply, **latest first** by default (`?sort=oldest` flips; "Order" filter + clickable
  "Last reply" header). Ticket page: conversation latest first with the reply box on top; "Show oldest first" flips it
  (`?order=`, remembered in the staff session, reply box then below). Partial `admin/tickets/partials/reply`.
- Settings > **Other dashboards** (`#other-dashboards`, `settings.brand`, route `admin.settings.other-dashboards`): name + admin
  address list (`App\Support\OtherDashboards`, site_settings `other_dashboards`, default SaluteHost `https://salutehost.com/admin`);
  each saved one has **Open** (new tab, staff sign in there themselves, no login stored), **Add dashboard** adds a row
  (ui-kit.js `data-add-row` / `data-remove-row`), Remove drops it. Not in the top bar (owner removed the Switch menu). Test `TicketOrderAndSwitchTest`.
- Next step: owner tests on the live server, then the switch-over checklist (WHMCS maintenance, last sync, "WHMCS is closed", WHMCS cron off).
### Win-back offers + fraud check on orders (owner, 2026-12-15)
- Migration `2026_12_21_000006`: `orders.risk_score`, `risk_reasons`, `ip_country`; `promo_codes.audience`.
- Fraud: `app/Services/Orders/FraudCheck.php`, `config/fraud.php` (points, thresholds 30 / 60, disposable domains + env `FRAUD_DISPOSABLE_DOMAINS`), checkout stores it through `placeOrder(options.risk)`; `components/risk-badge`, Orders Risk column + "Fraud check" filter + CSV columns, order page Fraud check card, Telegram / mail alert line.
- Win-back: `ClientController::winBack()` (route `admin.clients.win-back`, permission `coupons.manage`), card on the clients page when Using us = No active service (create offer, recent offers, Download list), CSV with Offer Code / Discount / Valid Till / Message, Telegram note to the team; `Promotions::evaluate()` audience check.
- Tests: `tests/Feature/Admin/WinBackAndFraudTest.php`.

### Live sync reads only changes (owner, 2026-12-15)
- Owner verify after the full import: clients -1 (no email), services -199 (unmapped), domains OK, refunded OK, invoices -19 / payments -3 / tickets -2 = made in WHMCS after the import (what live sync brings).
- `WhmcsSync::since()` = oldest of the latest completed run per step, minus 1 day; `WhmcsImporter::run(..., since:)` + `changed()` filters each step: new WHMCS ids, `updated_at` (when the table has it), `datepaid`, every unpaid invoice (there or here), payments by `date`, tickets by `date` / `lastreply`; services without `updated_at` are read whole (~10k). `whmcs:sync --full` reads everything. Run options keep `since`. Test `test_live_sync_reads_only_what_changed_since_the_last_full_pass`.
- **Owner next:** git pull + optimize:clear, then Live sync On, Every hour; Special Plan (63) + VPS mapping still open; then Razorpay keys.

### Invoices without SAC, readable WHMCS transactions, whmcs:verify (owner, 2026-12-15)
- SAC column removed from the invoice page, the PDF (`InvoicePdf`, description wider) and quote pages (owner: "SAC इनवॉइस में नहीं").
- `/admin/transactions`: imported payments show the WHMCS gateway (`TransactionController::whmcsGateway()`: Razorpay, Bank transfer, …), the real transaction id (payload `transaction_id`, else a `pay_…`/`txn_…` invoice line), By = "Paid in WHMCS"; searchable by that id. The WHMCS credit line is "Opening balance (WHMCS credit)", By "Carried over from WHMCS" (no internal WHMCS-CREDIT key), so it no longer looks like funds we added.
- `php artisan whmcs:verify` (read-only): WHMCS vs here for clients (+ merged), active services (+ unmapped), live domains, invoices by status + paid total, payments, tickets; `--client=email|id` compares one client.
- Clients list: Status filter (active / inactive / closed), also with Using us + Export. Client status is copied from WHMCS (WHMCS marks a client Inactive when nothing is active).

### Telegram: new WHMCS clients / orders / tickets, daily renewals summary; ticket search (owner, 2026-12-15)
- `App\Services\Notify\WhmcsSyncAlerts`: during live sync (`whmcs:sync`, never a manual import or dry run) every row that is new
  in WHMCS and dated in the last 2 days (client sign-up, order, ticket, client reply) is collected by `WhmcsImporter::fresh()` and
  sent to the team chat after the pass, one message per kind (max 25 listed, admin links). So alerts arrive at the sync interval.
- `billing:renewals-digest` (daily 09:30 IST, `App\Services\Notify\RenewalDigest`, monitored cron): today's unpaid invoices (number,
  client, email, amount, domains/services on it), domains expiring and services due today with no unpaid invoice, client count,
  next-7-days count; split into messages under 4096 chars. WHMCS rows included.
- `/admin/tickets` search box: ticket number (any age, `#` optional, WHMCS id too), client email / name, subject; a search looks in
  every status unless a view is picked. Tests: `WhmcsImportTest`, `RenewalDigestTest`, `AdminOpenTicketTest`.

### WHMCS orders, wallet credit explained, servers refresh on open (owner, 2026-12-15)
- **Orders:** new import step `orders` (after invoices) reads `tblorders` (every status: Pending → pending / paid by its invoice,
  Active, Fraud, Cancelled), number = WHMCS order number, date + IP kept, matched on `orders.legacy_whmcs_order_id` (migration
  `2026_12_21_000007`). Its invoice, services (`tblhosting.orderid`) and domains (`tbldomains.orderid`) get `order_id`; the services
  and domains steps also link later activations. Imported orders get `alerted_at` / `paid_alerted_at` (never announced), and while
  WHMCS is open they are left out of the sidebar pending count and the "not active yet" Telegram reminders; the order page says
  "Imported from WHMCS". Live sync reads new orders, orders since, and recent (90 days) orders still pending here.
  `whmcs:verify` has an Orders row. Owner runs once: `whmcs:import --only=orders`.
- **Wallet:** the ₹12,948.69 "held in wallets" is the WHMCS Credit Balance of 61 clients (tblclients.credit), not added here.
  `/admin/wallet` now splits it: "Carried over from WHMCS" vs "Added or used here". `whmcs:verify --credit` lists every WHMCS
  credit with the WHMCS credit log (tblcredit: overpayment, refund to credit, Add Funds, admin) so it can be checked client by client.
- **Servers:** opening `/admin/servers` refreshes every active server's account count and nameservers in the background
  (`admin.servers.live`, permission servers.view, one POST per row in parallel, `initServerLive` in `resources/js/ui.js`; fresh
  within 1 minute = no panel call; cache lock per server; failures shown on the row, not audited per visit). Cells are partials
  `admin/servers/partials/{host,accounts}`. Tests: `WhmcsImportTest` (2 new), `ServerAuthTest` (1 new).

### ▶ Resume here: WHMCS migration on the live server (paused 2026-12-14, owner: "कल करेंगे")
- Done on portal.ambitionhost.com (run #3, 0 errors): currencies, clients (22,130 + 16 merged same-email), wallet 61, servers 54, services 4,358 (199 skipped = unmapped), domains 10,312 (37,861 expired/cancelled left out). WHMCS DB entered in admin (Source database), product mapping saved with `--map`.
- Still unmapped (active services skipped): pid 63 Special Plan (185), 81 Titan Managed VPS (1), 87 Mega VPS (1), 91 Exa VPS (1), 123 Customized VPS (2), 122 Business Email (9, owner: no separate service, invoices keep the line). Ask the owner which plan for 63 and the VPS ones; then `whmcs:import --map=...` + `--only=services`.
- Next commands (one at a time, at night): `nohup nice /usr/local/bin/ea-php84 artisan whmcs:import --only=invoices,payments > ~/whmcs-2.log 2>&1 &`, then `--only=tickets > ~/whmcs-3.log`.
- Then: servers need API tokens at /admin/servers (54 imported inactive); Live sync stays OFF until it is made incremental (today it re-reads all 127k invoices); "WHMCS is closed" only on switch-over day.
- Owner must `git pull` + `optimize:clear` for the clients Status filter (pushed after run #3).

### Domains: renewal list by dates (owner, 2026-12-14)
- `/admin/domains` filters **Expires from / to** (date range, e.g. all of December) and Expiry window **Next 2 / 3 months**; Export CSV keeps them (`domain-renewals-FROM-to-TO.csv`) and now has a Client Phone column for the follow-up team. Test in `AdminDomainsTest`.

### Clients: "Using us" filter + follow-up export (owner, 2026-12-14)
- `/admin/clients` filters **Status** (any / active / inactive / closed) and **Using us**: `none` = active client accounts with no active service and no active domain ("dead" clients to follow up / send an offer), `using` = has one. Export CSV keeps the filter (file `clients-no-active-service-YYYY-MM-DD.csv`, opens in Excel, phone included, no secrets). `ClientController::USAGE`, test in `HighScaleAdminOpsTest`.

### WHMCS database + product mapping entered in the admin, not .env (owner, 2026-12-14)
- `app/Services/Whmcs/WhmcsSource.php`: host / port / database / read-only username + encrypted write-only password and
  `$cc_encryption_hash` in site_settings, applied to the `whmcs` connection at boot (`AppServiceProvider`, 5 s connect timeout);
  product mapping (`whmcs_product_map`, pid => plan slug) merged into `whmcs.products`. Nothing saved = `.env` as before.
- Routes `admin.migrate.source` (POST, Save and test), `admin.migrate.source.forget` (DELETE), `admin.migrate.products` (POST),
  covered by `admin.migrate*` (import.whmcs). Audited without secrets. View: Source database form + Remove dialog; mapping
  table has an Active / suspended count (what an import brings) and a plan select per product (label "Group: Name (slug)") + Save mapping; `whmcs:import --map="pid:slug,..."` saves many from the shell. CLI hints point to the admin. Docs: `notes/WHMCS-MIGRATION.md` steps 1-3.
- Tests: `WhmcsImportTest` (mapping in the admin brings in the unmapped product; source saved encrypted, never shown or audited).
- Fix after the owner's first dry run (22,148 clients): a WHMCS client with the same email as another (often only the letter case differs) is now **merged** into that account (table `whmcs_client_aliases`, migration `2026_12_21_000005`; `usersFor()` resolves it, so its services, domains, invoices and tickets come too), counted "Merged", instead of a duplicate-key error or a skip.
- **Next step (owner):** cPanel of WHMCS > MySQL Databases: new user, SELECT only on the WHMCS DB; enter it at
  `/admin/migrate-whmcs` > Source database > Save and test; map products; dry run; import at night; then Live sync.

### DNS manager: own VPS with root login + client lock on live nameservers (owner, 2026-12-14)
- New provider type `vps_bind` "Own VPS (root login)": `app/Services/Dns/{RemoteShell,SshShell,SshShellFactory}.php` +
  `Drivers/VpsBindDriver.php` (BIND over SSH: Set up server = install + authoritative-only config + port 53; zone file per domain
  in `/var/lib/bind/ambition` or `/var/named/ambition`, list in `ambition-zones.conf`, checked by `named-checkzone`, `rndc reload`).
  Composer: `phpseclib/phpseclib ^3`. Migration `2026_12_20_000001` (`dns_providers.host_key`). Route `admin.dns.providers.setup`.
- WHM / cPanel Zone-Only DNS (`whm_dns`, from 2026-12-10) stays: records go only to the WHM zone editor.
- Client domain page: nameservers panel always shown; zone editor only when the live NS match, else "Please wait: we are confirming
  your DNS"; store/update/delete refused until then; the first change creates the zone at the default provider.
- Tests: `DnsManagerTest` (VPS driver with a fake shell, client lock), `TestCase::nameserversAreOurs()`. 352 passing.
- Server update: `git pull`, `composer install --no-dev -o`, `artisan migrate --force`, `optimize:clear`.

### Security pass: SQL injection + login hardening (owner, 2026-12-14)
- Raw SQL review: every `*Raw()` / `DB::raw` is a constant or uses bound `?` values; no request value reaches a column name or
  `orderBy`. Live probe on the dev server (44 injection requests on login, admin login, forgot password, domain check): 0 server
  errors, 0 SQL error text, 0 logins, CSRF-less post = 419, throttle = 429.
- Login: per-email lock after 5 wrong passwords from any IP for 15 min (`LoginController::MAX_FAILURES`, RateLimiter key
  `login-email:sha1(email)`, same message for unknown emails, cleared on success and on password reset); dummy hash check when the
  email has no account (no timing probe); two-step code: 5 wrong codes end the sign-in.
- `App\Http\Middleware\SecurityHeaders` (web group): X-Frame-Options SAMEORIGIN, nosniff, Referrer-Policy, Permissions-Policy,
  HSTS on HTTPS in production. `session.secure` defaults to true when APP_URL is https.
- Test `Security/LoginAttackTest` (6). 370 passing.
- Production `.env` must have `APP_ENV=production`, `APP_DEBUG=false`, https `APP_URL`.
- Next step (owner): WHMCS import on the server per `notes/WHMCS-MIGRATION.md` (read-only DB user, product map, dry run, run).

### SSH control panel for handed-over VPS + dedicated node size (owner, 2026-12-14)
- No dedicated server yet, so a VPS handed over with its root login gets its own panel at `/dashboard/servers/{service}`
  (`Client\ServerController`, `App\Services\Servers\ServerTools`, `SshServerShell` via `ServerShellFactory`, faked in tests):
  live usage over SSH (CPU, RAM, disk, I/O, traffic since boot, uptime, OS; cached 20 s, polled by `initVpsStatus`), **Reboot**
  (detached `systemctl reboot`, sudo when not root), **Force restart** = urgent `support` ticket "Force restart request: {IP}"
  (one per day), **Reset password** (`chpasswd`, new password stored encrypted, shown in the POST response), "Changed it with passwd?"
  form (checked by logging in, then saved), **Web console** (`initServerTerminal` in ui.js: one command per request, 45 s `timeout`,
  no stdin, ANSI stripped, 64 KB cap, `cd` tracked; audit `server.terminal` with the exit code only, never the command).
  Host key remembered in `provider_data.vps.host_key` (admin re-saving the login resets it). No start / power off / VNC: there is
  no hypervisor; the page says so. The production host must allow outgoing SSH (port 22 or the VPS port) for this to work.
  VPS list button "Manage server" and service page "Control panel" link to it; sidebar keeps VPS active.
- Dedicated server later: `vps_nodes.max_cores / max_ram_gb / max_disk_gb` (migration `2026_12_21_000001`), `VpsNode::allocated()`
  sums plan sizes (`VpsManager::planSize()`), `hasCapacity($need)` + `pickNode()` skip a node without room. Node form "Size of this
  server"; nodes list "Given out" column + 4-step guide (install `scripts/kvm-agent`, add node, Pricing Provisioning = VPS node,
  orders build themselves).
- Test `Vps/SshServerPanelTest` (4). 364 passing. Server update: `git pull`, `artisan migrate --force`, `optimize:clear`.
- Next step: when the dedicated server is ready, install the KVM agent, add the node with its size, test one VPS end to end.

### VPS handed over by hand: pending after payment, root login + ticket (owner, 2026-12-14)
- A paid VPS / server plan without automation now stays **pending** (BillingService `new_service`), so the order waits for staff.
- Admin service page card **VPS login details** (`PUT admin.services.login-details`, `Admin\ServiceController::loginDetails`): IP,
  SSH port, username (root), root password (encrypted on `services.password`, write-only), OS, hostname; "Activate" sets active +
  next due from today; "Open a ticket" creates a `support` ticket in the client's name "VPS login details: {IP}" with the login and
  PuTTY / `ssh` instructions (owner asked for the password in the ticket) and sends `VpsLoginReady` mail (ticket number only, never
  the password; `TicketReplied` is not sent). Audit `service.vps_login_saved` without the password.
- Client: `Service::hasServerLogin()`; service page card "Server login (SSH)" (IP, port, username, Show password via POST
  `dashboard.services.server-password`, PuTTY + terminal command, link to the ticket); VPS list shows the IP + "Login details";
  pending text says the login arrives in a support ticket.
- Test `Vps/ManualVpsHandoverTest`. 360 passing. No migration.

### Domains: buying mode per extension, renewal checkout; hosting: server per plan, cPanel password (owner, 2026-12-14)
- **Buying per extension:** `/{admin}/registrars#buying` "How each extension is bought": Manual (default: paid order waits, staff
  Mark active / Mark renewed) or Automatic (paid register / renew go to the registrar API at once), plus the registrar per extension
  (`domain_tlds.registrar_id`, route `admin.registrars.buying`, audit `registrar.tld_buying`). The auto-purchase checkbox left
  `/{admin}/pricing` (pricing saves no longer touch it). `DomainOperations::registrarFor()` order: domain's registrar > extension's
  registrar > TLD list > default. Admin domain page: "Register / Renew now at {registrar}" (`action=api_purchase`,
  `DomainOperations::purchaseNow()`) for a paid order waiting for staff; renewal card shows the expiry before and after.
- **Renewal checkout:** `GET dashboard/domains/{domain}/renew` (`dashboard.domains.renew.form`, view `dashboard/domains/renew`):
  1 to 5 years (+10 when allowed), each with the new expiry date and price, then Continue to payment = the invoice page.
  `Domain::renewal()` closes it while a registration / transfer / paid renewal waits, after `registrars.renewal_grace_days` (30)
  past expiry, and caps the years at `registrars.max_years` (10, or the extension's `max_years`) from today.
  `Domain::expiryAfterRenewal()`. Choosing other years replaces a plain unpaid renewal invoice (`invoice.renewal_replaced`); the
  invoice line says the new expiry. Domain list: Renew button within 60 days of expiry.
- **Hosting:** `hosting_plans.server_id` (Pricing & TLDs > plan > Server, "Any server" = least full; a pinned server that is off or
  full is not swapped, the order waits with a clear provisioning error). `/{admin}/servers` shows the 3 steps (add WHM, load
  packages, assign to plans). Client service page: "Change cPanel password" (`dashboard.services.panel-password`, throttle 5/10 min,
  12+ chars mixed case + number, not the username; `ServerDriver::changePassword()`: WHM `passwd` sent as a POST form, DirectAdmin
  `CMD_API_USER_PASSWD`; stored encrypted, never logged). One-click cPanel / Webmail login was already there.
- Migration `2026_12_20_000002`. Tests: `Automation/DomainBuyingAndHostingTest` (7). 359 passing.
- Server update: `git pull`, `artisan migrate --force`, `optimize:clear`.
### ▶ Resume here (session paused 2026-12-12, owner: "बाकी कल करते हैं")
Done today (all on `main`, 350 tests green): AmbitionHost-to-AmbitionHost transfers with recipient code (49cfc4e), admin SMTP
(49cfc4e), offers follow the currency switcher (0ea5f22), branded no-link emails + welcome mail + password reset by code (86a51d3,
needs `artisan migrate --force` on the server for `welcome_sent_at`), wallet add funds + `/admin/transactions` + one-use transaction
IDs + new logo (edd107b), logo line over the A removed (290826e).
Open with the owner before building anything new:
- Owner to fill Settings → Outgoing email (SMTP) and send a test; then switch on the sign-up email code and `ADMIN_REQUIRE_2FA`.
- Owner to verify ResellerClub email with a test order; optionally send the original logo file for an exact match.
- The WHMCS-style pricing UI proposal is still unanswered: do not build it without the owner's yes.
- Then continue with the list below.

### ▶ Exact next step to execute (owner, 2026-12-10)
1. **Next Module — Payment Gateways Admin UI (`/admin/gateways`) & Scalable Tables Rollout:**
   - Admin Payment Gateways settings UI to configure/enable/disable **Razorpay**, **Stripe**, **Dodo Payments**, and Offline UPI/Bank (encrypted keys, test mode toggle, webhook URLs).
   - Continue high-density WHMCS table + CSV/Excel export + bulk actions rollout to Services, Clients, Invoices, Orders, and Wallet.
2. **Milestone 3 — WHMCS Admin & Client Parity:**
   - Client Activity Log & Email Log tabs on `/admin/clients/{user}`, Admin Email Template Editor & Mass Mail, Downloadable PDF GST Invoices + Credit Notes / Refunds / Quotes.
3. **Milestone 4 — Product Add-ons & Domain/Support Extras:** Configurable Options (extra RAM/IPs/backups), Per-TLD Registrar selection, WHOIS/ID Protection/Child NS, Knowledgebase & Announcements.
4. **Milestone 5 — Resale & Headless Packaging:** Headless REST API + PHP SDK, Web Install Wizard, License Key & Update Channel.

### Earlier next step (2026-12-06): WHMCS-style admin, part 2
1. **Orders module** (`/admin/orders`, staff:billing): list with status filter (pending / active / fraud / cancelled), search, order
   detail (items, invoices, payments, client, IP, promo), actions Accept (run provisioning + domain registration via the InvoicePaid
   listener path), Cancel, Mark fraud, Delete (audited); **Add new order** for a client (plan or domain, cycle, promo, payment method,
   invoice generated by BillingService, optional email). Store the order IP at checkout. Sidebar item + pending badge + bell alert.
2. **Client activity log**: tab on `/admin/clients/{user}` listing AuditLog rows for that client (as subject or actor): logins, orders,
   payments, wallet, DNS, staff changes; filters + pagination.
3. **Registrars & TLDs in one place**: per-TLD registrar choice on `/admin/pricing` (domain_tlds.registrar), more registrar drivers if
   asked (ResellerClub / Dynadot), multiple registrars active at once.
4. Then the live deployment checklist below.

### Live deployment checklist
1. **Owner checks** `/admin/pricing` after `php artisan db:seed --class=PricingSeeder` (DB edits win over the seed). All INR
   prices now come from the live site. Still to confirm: USD prices (converted with `currencies.exchange_rate`), the
   "Mumbai, India" badge for hosting plans (`AMBITION_SERVER_LOCATION`; VPS plans show their own location), the managed
   Standard yearly price (live: ₹25,188, more than 12 x ₹2,000), and the 30-day refund scope in `legal/refund`.
   Live VPS orders go through sales on WhatsApp; here they go through the cart, so set `server_module` per plan or
   provision them by hand from `/admin/services`.
2. **Server:** PHP 8.2+ with `intl`, `pdo_mysql`, `sodium`; MySQL/MariaDB; `composer install --no-dev -o`, `npm ci && npm run build`,
   `php artisan migrate --force`, `php artisan db:seed --class=PricingSeeder --force` (first deploy only), `php artisan
   config:cache route:cache view:cache`. Point the web root at `public/`. **nginx/Apache must send `*.php` requests to Laravel**
   (not to PHP-FPM as files) or the live-URL 301s (`/domains.php`, `/user/cart.php`, …) never run.
3. **.env:** `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://ambitionhost.in`, `PAYMENTS_TEST_MODE=false`, Razorpay +
   Stripe keys and webhook secrets, `AMBITION_GSTIN` / `_LEGAL_NAME` / `_ADDRESS`, `MAIL_*`, `ADMIN_REQUIRE_2FA=true`.
4. **Cron + worker:** `* * * * * php artisan schedule:run` (renewals, overdue, domain sync, queue).
5. **Admin:** `php artisan admin:user you@example.com --role=admin`, turn on 2FA, brand at `/admin/settings`, servers,
   registrars and VPS nodes (start in sandbox), `server_module` / `server_package` per plan, first coupons at `/admin/coupons`.
6. **Import WHMCS** (rehearse with `--dry-run` on a copy, then for real), then switch DNS and register the gateway webhooks.

Earlier next steps, kept for reference:
1. ~~**Match the live catalogue**~~ (done in Phase 7) (owner's rule: same pages, same prices as https://www.ambitionhost.in/).** The live site was
   read on 2026-12-06 (see "Live site catalogue" below). **Done:** all 37 live TLD prices (INR register/renew/transfer) are
   the seed now; USD converts from the exchange rate (an existing DB keeps its old USD TLD rows after
   `php artisan db:seed --class=PricingSeeder`: clear or edit them in `/admin/pricing`). **To do, needs the owner:** the
   hosting groups differ from the live site (Unlimited Seed/Grow/Connect/Apex, Premium Starter/Basic/Plus/Pro, Cloud
   Power/Advanced/Ultra, 39 VPS plans, managed VPS, email Starter/Professional/Enterprise); get the yearly/3-year prices and
   the VPS spec list, decide whether WordPress/reseller/SSL/AI pages stay, then rebuild the plan groups and their pages.
**Go-live hardening with real credentials (needs the owner):**
2. **Verify drivers against sandboxes** and fix endpoint names where they differ: ConnectReseller (`ConnectResellerDriver`
   endpoint names), Cosmotown (`CosmotownDriver::ENDPOINTS` + base URL), DirectAdmin login-as SSO URL. Namecheap gives no EPP code
   over the API (it emails the owner); the client page already says so.
3. **Rehearse the import** on a copy of the WHMCS DB: set `WHMCS_DB_*` and `WHMCS_PRODUCT_MAP` (or `hosting_plans.legacy_whmcs_pid`),
   `php artisan whmcs:import --dry-run`, read the log, fix mappings, then import. Re-enter server API tokens at `/admin/servers`
   (WHMCS encrypts them with its own key). Set `hosting_plans.server_module/server_package` per plan to automate provisioning.
4. **Production cron + worker:** `* * * * * php artisan schedule:run` (runs the billing crons and `queue:work --stop-when-empty`).
5. Next features: live `/status` from the WHM servers; PDF invoice file (the print view already prints to A4); refunds via gateways.

---

## Roadmap

### Phase 1: Foundation: pricing DB, PricingService, currency switcher ✅
- [x] `CLAUDE.md` rules, `PROGRESS.md` tracker
- [x] Laravel 13 (now 11, see Overhaul) + Tailwind 4 + Vite; self-hosted fonts (Fontsource)
- [x] Migrations/models: `currencies`, `hosting_plans`, `hosting_plan_prices`, `domain_tlds`, `domain_tld_prices` (auto cache-flush)
- [x] `config/ambition_pricing.php` seed + fallback (INR/USD, 8 groups, 25 plans, 23 TLDs) + idempotent `PricingSeeder`
- [x] `PricingService` + `CatalogCompiler` (DB → config fallback, currency auto-conversion, cached)
- [x] `ResolveCurrency` middleware, `ah_currency` cookie, `/currency/{code}` no-JS fallback, `resources/js/currency.js`
- [x] Blade components: price, tld-price, currency-switcher, cycle-toggle, add-to-cart, tax-note, pricing-boot
- [x] Native session cart (`/cart`, `POST /cart/add`, `DELETE /cart/{id}`) + RDAP `GET /domains/check`
- [x] AI Hosting page `/ai-hosting`

### Phase 2: Palette, mega-menu, footer, homepage ✅
- [x] Palette switched to "Midnight & Cobalt" (midnight/navy darks, white/ice lights, cobalt CTA, emerald savings/status), documented in `CLAUDE.md` §6 with AA contrast notes
- [x] `layouts/app.blade.php`: sticky glass header, mega-menu (Hosting, Cloud & VPS, Email & Security, AI Hosting, Domains) with live "from" prices, icons, Esc/click/hover/keyboard support (`resources/js/menu.js`), mobile drawer, currency switcher, Client login CTA, cart count
- [x] Enterprise footer: full sitemap (Hosting, Domains & Security, Company, Legal), payment badges (UPI, RuPay, Visa, Mastercard, NetBanking), status indicator → `/status`, tax note
- [x] Homepage `resources/views/home.blade.php`: hero + live domain search (.in/.com/.co.in chips with live TLD prices, add-to-cart from results), example-site performance panel (one motion moment), trust bar, featured shared plans with cycle toggle + "Need something else?" grid, infrastructure comparison table, testimonials (sample-tagged), FAQ, CTA band
- [x] New components: `plan-card`, `domain-search` (+ `resources/js/domain-search.js`), `faq`, `page-hero`, `payment-badges`, `status-indicator`, `logo`, `icon/check`, `icon/chevron`
- [x] AI Hosting page restyled to the new palette and refactored onto `x-plan-card` / `x-faq`
- [x] Domain availability now concurrent (`Http::pool`), caches only definite answers
- [x] Tests: 17 passing; `RouteAuditTest` now fails if any public page is not linked from the site

### Phase 3: Product pages, domain transfer, contact, SEO ✅
- [x] Generic `products/show` template + `ProductController` replaced by dedicated pages, each with plans (cycle toggle),
      technical comparison table, architecture stack (Indian DC, LiteSpeed, NVMe, Imunify360), FAQ (+ FAQPage JSON-LD), Product JSON-LD:
  - `/hosting/shared` (request-journey hero, "when to move beyond shared", free migration steps)
  - `/hosting/wordpress` (WP Toolkit dashboard hero, LSCache / staging / auto-updates / security pillars, staging steps)
  - `/hosting/vps` (interactive OS + plan picker with terminal, KVM spec sheet, VPS compare, managed cloud plans at `#cloud`, VPS vs managed cloud table)
  - `/hosting/reseller` (live white-label profit calculator, INR/USD aware; agency features)
  - `/email` (mailbox cost calculator, deliverability + SPF/DKIM/DMARC/MX records), `/ssl` (padlock hero, DV/Wildcard/OV/EV validation table)
- [x] Old URLs (`/shared-hosting`, `/cloud-hosting`, `/business-email`, …) 301 to the new pages (`legacy.*` routes, from `legacy_path` in pricing config)
- [x] `/domains/transfer`: domain + EPP form → `POST /cart/add` (`action=transfer`, EPP required, **encrypted in session**), live transfer price per TLD in INR/USD, 5-step zero-downtime guide, full transfer price table, FAQ
- [x] `/contact`: validated form (department, name, email, phone, company, GSTIN format, subject, message), honeypot, `throttle:5,1`,
      stored in `inquiries` table, emailed to `AMBITION_INQUIRY_EMAIL` (Reply-To = customer; failure logged, never loses the inquiry),
      confirmation alert with reference number; 24/7 ticket, status, client area, WhatsApp + phone quick links (shown when env set); company & GST card
- [x] SEO: dynamic `/sitemap.xml` (derived from the route table), dynamic `/robots.txt` (blocks everything outside production),
      canonical, Open Graph + Twitter `summary_large_image` (`public/images/og-default.png` 1200×630), Organization JSON-LD on every page,
      Product/AggregateOffer + FAQPage JSON-LD on product pages (prices from `PricingService`), `noindex` on cart/login/dashboard, `favicon.svg`
- [x] Tests: 25 passing (new `PhaseThreeTest`; `RouteAuditTest` now checks the sitemap's page list is all linked)
- [x] Earlier in Phase 2/3: AI Hosting, `/domains`, About, Status, legal pages (**legal pages are drafts: need legal review**)

### Overhaul: PHP 8.2 compatibility + flagship UI ✅
- [x] **Compatibility:** `composer.json` → `php ^8.2`, `laravel/framework ^11.0`, `phpunit ^11.0`, `laravel/pao` removed, platform pinned
      to PHP 8.2.0, fresh `composer.lock` (Laravel 11.57). `config/database.php` uses `PDO::MYSQL_ATTR_SSL_CA` (no `Pdo\Mysql`).
      CI matrix PHP 8.2/8.3/8.4; `TestCase` uses `withoutVite()` so CI needs no build. Sitemap's `<?xml` moved out of Blade
      (it crashed under `short_open_tag` on 8.2).
- [x] **Plan data:** `hosting_plans.resources` (JSON) + `free_domain` (migration `2026_12_08_000000`), seeded from
      `config/ambition_pricing.php` for every shared/WordPress/reseller/cloud/VPS/AI plan (CPU, DDR5 RAM, NVMe Gen4, I/O, IOPS,
      entry processes, nproc, PHP workers, inodes, PHP versions, JetBackup, Imunify360, …). `PricingService::cycleSavings()` and
      `cheapestPlanWithFreeDomain()`.
- [x] **Plan cards:** 1 / 12 / 36-month toggle with live "−N%" badges (derived from prices), strikethrough list price,
      renewal disclosure, "See full server specs" drawer (drawers in a row open together).
- [x] **Comparison matrix:** sticky header under the site header on desktop, grouped Plan basics / Server resources / Features,
      Most popular badge, live prices, Add to cart row; specs never shown twice.
- [x] **Icons:** Lucide, vendored (`npm run icons` → `resources/icons/lucide.php`, ISC licence alongside), `<x-lucide>`.
- [x] **Illustrations (`components/art/*`):** glowing server rack, Indian DC network topology, NVMe vs SATA vs HDD IOPS chart,
      server stack & speed visualizer (toggle layers), tabbed control-panel showcase (WordPress / cPanel / migration / support),
      LiteSpeed Cache panel (toggles + purge), WHM reseller panel, business inbox with SPF/DKIM/DMARC, data-center facts.
- [x] **Home:** offer pill ("Starting at ₹69/mo + free .in domain on Business", all derived), domain search, live TLD price ticker
      (click fills the search), speed visualizer, trust bar, plans, showcase, data center, IOPS chart, matrix, FAQ, CTA.
- [x] **Pages enriched:** shared, WordPress, VPS (+cloud), reseller, AI hosting, domains, domain transfer, email, SSL, contact.
- [x] **Honesty:** placeholder testimonials deleted; reviews section and rating badge render only from real data
      (`ambition.reviews.items`, `AMBITION_RATING_*`). Illustrative figures are labelled on each card.
- [x] Tests: 31 passing (new `OverhaulTest`).

### Bright "Daylight & Cobalt" theme ✅
- [x] **Tokens (`resources/css/app.css`):** removed `midnight`, `navy`, `line-dark`, `mute`, `cobalt-bright`; added `cloud`
      (#F4F7FE), `cloud-deep` (#EEF4FF), `line-sky` (#DBEAFE), `line-strong`, `ink-strong`, `indigo` (#4F46E5), `violet`,
      `amber*`, `danger-tint`; `ink-soft` is now #475569. Card shadow `0 20px 40px -15px rgb(37 99 235 / .12)`.
- [x] **Utilities:** `.hero-light` + `.hero-grid` (white → ice-blue radial light with `#E2E8F0` grid), `.mock` / `.mock-bar` /
      `.mock-tile`, `.pill-good|warn|info|bad|muted` + `.pill-dot`, `btn-primary` cobalt→indigo gradient, `btn-soft`;
      segmented toggle, switches and active tabs use the cobalt/indigo accent. `.on-dark`, `.segmented-on-dark`, `btn-ghost-light` deleted.
- [x] **Converted:** home hero + ticker, `x-page-hero` (every inner page), mega-menu aside, cart button, footer (`bg-ice`,
      `ink-strong` links), architecture band, data-center band, VPS KVM band and terminal, email inbox band, reseller
      calculator, AI hero + terminal, contact help panel, status colours; `onDark` props removed from logo, payment badges,
      domain search, cycle toggle, currency switcher, rating badge, IOPS chart.
- [x] **Illustrations:** speed visualizer, network topology, server rack, IOPS chart, WHM panel, data center, LSCache panel,
      panel showcase, inbox: white/sky glass with cobalt, indigo, violet and emerald accents.
- [x] **Fixes found while verifying:** email inbox grid overflowed at 360 px; WHM table clipped at 1024 px.
- [x] **Guard:** `tests/Feature/LightThemeTest.php` fails on any retired dark token in views/JS, any dark token in the
      theme, or any SVG/hex colour darker than cobalt in a view (proved by planting a violation).

### Phase 4: Native client billing, checkout and dashboard ✅
- [x] **Auth:** `/register` (billing address, Indian GST state, optional GSTIN with checksum + state check), `/login`,
      `/forgot-password` + `/reset-password/{token}` (Laravel password broker), `/dashboard/account` (details + password)
- [x] **GST engine** (`TaxCalculator`): place of supply = billing address; same state as our GSTIN → CGST 9% + SGST 9%;
      other Indian state → IGST 18%; outside India → export, 0%, billed in USD
- [x] **Checkout** `/checkout`: billing address step → review with GST breakdown → order + proforma invoice → gateway;
      re-checks registrations via RDAP and refuses domains already live with us; optional domain per hosting plan
- [x] **Payments:** `RazorpayGateway` (orders API + Checkout.js + HMAC signature), `StripeGateway` (Checkout Session,
      session re-read on return), `/webhooks/razorpay` + `/webhooks/stripe` (signature-verified, CSRF-exempt, idempotent),
      `TestGateway` simulator (never in production)
- [x] **Invoices:** proforma until paid; then sequential FY tax invoice number `AH/2026-27/00001`, GST print view with
      SAC, place of supply, CGST/SGST/IGST lines, amount in words, LUT note on exports; Print / save as PDF
- [x] **Dashboard:** overview, services (specs from the catalogue, renewal date, one-click renew, prorated upgrade),
      domains (nameservers, EPP code shown once on request or ticketed, auto-renew switch, renew 1–5 years),
      invoices, support tickets (open, thread, reply, close/reopen, emails the desk)
- [x] Provisioning (cPanel/WHM, DirectAdmin, registrar APIs) on the `InvoicePaid` event: done in Phase 5

### Phase 5: White-label, automation, admin control center, WHMCS importer ✅
- [x] **Navbar:** one line (`whitespace-nowrap`), order Domains · Hosting · Cloud & VPS · AI Hosting · Email & Security, utility
      cluster currency switcher → Cart (badge) → Client login
- [x] **White-label:** `site_settings` + `BrandService` (company name, tagline, logo URL, support email, WhatsApp, phone, GSTIN,
      legal name, address, theme) edited at `/admin/settings`; renaming updates pages, emails and GST invoices immediately.
      `ThemeManager`: `resources/themes/{name}/views` overrides views without touching backend services
- [x] **Geo-IP currency:** `CountryResolver` (CF-IPCountry, CloudFront, App Engine, Fastly, X-Country-Code, optional lookup URL)
      → INR for India, USD elsewhere on a first visit; the switcher still wins
- [x] **Pricing:** realistic group names (Shared Linux Hosting, KVM Cloud VPS, WHM Reseller Hosting, …) and TLDs
      `.in .co.in .com .net .org .io .xyz .online .shop .ai` (+ more); `/admin/pricing` one screen: plan prices per cycle and
      currency, specs, server module/package, TLD register/renew/transfer, exchange rates
- [x] **Auth:** legacy WHMCS passwords (bcrypt, `md5:salt`, md5) accepted once then rehashed; TOTP 2FA with recovery codes and
      replay protection at `/dashboard/security` + `/login/two-factor`; closed accounts refused; throttled with per-route keys
- [x] **Client area:** cPanel/DirectAdmin one-click SSO, downgrade at renewal, registrar lock, EPP via registrar, DNS records,
      ticket attachments (private disk, 5 × 5 MB, type-checked)
- [x] **Automation:** `Provisioner` + `CpanelDriver` / `DirectAdminDriver` (create, suspend, unsuspend, terminate, change package,
      SSO); `DomainOperations` + Namecheap / ConnectReseller / Cosmotown drivers (register, renew, transfer, nameservers, lock,
      EPP, DNS); `ProvisionPaidInvoice` on `InvoicePaid`; crons `billing:generate-renewals`, `billing:process-overdue`
      (suspend after 3 days, terminate after 30, cancel unpaid new orders after 14), `domains:sync`, heartbeats in `cron_runs`
- [x] **Admin `/admin`:** dashboard (INR + USD revenue, active services, open tickets, overdue, cron health), pricing, brand
      settings, servers, registrars (credentials encrypted, write-only), clients (role/status), services (provision/suspend/
      unsuspend/terminate), domains (sync/register/transfer), invoices (mark paid offline, cancel), tickets (staff replies email
      the client), audit log. Roles support / billing / admin; staff need 2FA (`ADMIN_REQUIRE_2FA`)
- [x] **WHMCS importer:** `php artisan whmcs:import [--chunk=500] [--dry-run] [--only=clients,services]` and `/admin/migrate-whmcs`
      (connection check, row counts, queued dry run / import, run history with counts and log). Imports currencies, `tblclients`
      (+ WHMCS 8 `tblusers` owner passwords, GSTIN checked, state name → GST code), `tblservers`, `tblhosting`, `tbldomains`,
      `tblinvoices` + `tblinvoiceitems` (WHMCS tax 1+2 → CGST+SGST, tax 1 → IGST), `tblaccounts` payments, `tbltickets` +
      `tblticketreplies`. Idempotent on `legacy_whmcs_*` ids; each chunk is a transaction; a dry run rolls everything back
- [ ] Live `/status` fed from the WHM servers

### Phase 6: Laravel 12, client portal, VPS control, theme manager ✅
- [x] **Laravel 12** (`laravel/framework ^12.0`, PHP 8.2+ platform pin kept); `composer audit` reports no advisories
- [x] **Client portal** (`layouts/client`): fixed sidebar (Overview, Services, Domains, VPS & Cloud, Billing & GST invoices,
      Tickets, Security & 2FA, Account), top bar with global search (`/dashboard/search`), currency pill, cart badge,
      notifications bell, "Order new service" (`/dashboard/order`). Dashboard: KPI cards (active services, domains with
      expiring-soon warning, unpaid invoices with 1-click **Pay all** = one combined payment, originals keep their GST
      numbers, open tickets), SSO quick actions (cPanel, Webmail, Manage VPS), domain quick renew, recent invoices + tickets
- [x] **VPS control** (`/dashboard/vps/{service}`): status pill, IPv4/IPv6 click-to-copy, hostname, OS, location; start, stop,
      graceful reboot, force off (confirm modals); OS reinstall (Ubuntu 24.04, Debian 12, AlmaLinux 9, Rocky 9, Windows
      Server 2022, mapped per node); root password reset; SSH key manager; CPU/RAM/disk I/O/bandwidth telemetry (polled);
      noVNC console launcher. `VpsDriverInterface` + Virtualizor, Proxmox VE, SolusVM (+ simulator for demos);
      `/admin/vps-nodes` with encrypted write-only credentials, connection test, service → VM linking
- [x] **Themes** (`/admin/themes`): `theme.json` manifests, gallery with screenshots, staff-only `?preview_theme=slug` (follows
      the admin across pages, "Previewing" bar with Activate / Exit, noindex), 1-click activation (audited), ZIP upload
      installed inactive after validation (see CLAUDE.md §4b), upgrade with "Replace", delete for uploaded themes;
      `/admin` always uses the default theme; `php artisan theme:use [slug]` lists or switches themes from the shell.
      Bundled `default` (old setting value `daylight` still works) and `cloud-pro` (centred search-console hero with
      product tiles, framed page hero, spec-first plan cards). Homepage hero moved into `components/home/hero` so themes can
      replace it alone. Brand settings page no longer picks the theme (links to the gallery)
- [x] Fixes found on the way: `npm run icons` broke on Windows (`C:\C:\` path), now uses `fileURLToPath` and scans
      `resources/themes`; `phpunit.xml` listed a missing `tests/Unit` suite (PHPUnit 11 refused to start on a fresh clone)

### DNS manager (2026-12-06) ✅
- Providers: Cloudflare (API token + account ID; Cloudflare assigns NS per zone, proxy toggle) and PowerDNS on our VPS (API URL + key,
  cluster nameservers). Admin: `/admin/dns/providers` (add/edit/test/remove, default provider, **default nameservers**).
- Zones: `/admin/dns` list (search, hosted / not hosted / errors, KPIs) and `/admin/dns/zones/{domain}`: nameserver panel with live
  lookup + copy + "Point nameservers here", create / delete zone, publish all, import from provider, reset to defaults (A @, A mail,
  MX, SPF, www CNAME on the client's hosting server IP or `DNS_DEFAULT_IP`), export BIND zone file.
- Zone editor (admin + client): type chips + search, add/edit in modal dialogs with type-aware hints, MX/SRV priority, CAA, NS
  delegation, TTL incl. Auto, Cloudflare proxy; validation (CNAME clashes, SRV names, CAA syntax, apex NS refused). Every change audited.
- Client domain page: "Use our DNS hosting" (creates the zone at the default provider and sets NS), zone editor, NS status.
- Next: run `php artisan migrate`; add a provider at /admin/dns/providers and set the default nameservers.

### SaaS admin shell (2026-12-06) ✅
- `layouts/admin` is standalone (no marketing header): grouped role-filtered sidebar (drawer below lg, Esc/overlay close), top bar with breadcrumb, client search (`/` shortcut), bell (`App\Services\Admin\StaffNotifications`: tickets, overdue, provisioning/domain errors, stale crons, by role) and account menu (2FA state, profile, client area, sign out); session messages as toasts (auto-dismiss with timer bar).
- Dashboard: greeting + quick actions, revenue per currency with change vs last month and a 6-month bar chart (hover tooltips, sr-only table), KPI tiles, automation health (`#automation`), oldest tickets, recent activity.
- CSS: smoother `btn` (transition, press scale, disabled), animated popovers (`@starting-style`), `.menu-item`, `.adm-*`, `.toast`, `.kpi`, `.rev-bar`; table row hover.

### Richer product pages (2026-12-06) ✅
- New components `product/why-us`, `product/use-cases`, `product/cross-sell`; copy in `config/ambition.php` (`why_us`, `migration`,
  `domain_guide`, `domain_faq`, `products.*.use_cases`), taken from the live site's "Why choose / Need even more reasons" blocks (no invented stats).
- Added 2 to 4 sections to: domains (why us, extension guide with live prices, hosting cross-sell, FAQ + FAQPage schema), domain transfer,
  premium / unlimited / WordPress / cloud hosting (why us + trust chips, use cases, free migration where missing, cross-sell), self-managed and
  managed VPS, AI hosting, business email and Business Gmail.

### Separate staff login + changeable admin URL (2026-12-06) ✅
- `config/admin.php` `path` (env `ADMIN_PATH`, default `admin`); `BrandService::FIELDS['admin_path']` overlays it at boot (before routes load).
- Routes: `admin.login` / `admin.login.store` (`/{path}/login`, throttle 8/min) outside the auth group; admin group prefix = `config('admin.path')`;
  `admin.settings.admin-path` (PUT, staff:admin): regex `a-z0-9` + single dashes, 3-40 chars, refuses first segments of other routes; audit
  `settings.admin_path_changed`; re-runs `route:cache` when routes are cached; redirects to the new `/{path}/settings`.
- `LoginController::adminShow/adminStore` share `attempt()` with the client login (2FA challenge carries an `admin` flag); non-staff get the
  generic error + `admin.login.failed` audit; success audits `admin.login`. `bootstrap/app.php` `redirectGuestsTo` sends admin-area guests to the staff login.
- View `admin/login.blade.php`: standalone split page (no site header/footer; brand panel with the panel modules, form card with icons and show-password, links to client login and website), noindex, `SeoController::PRIVATE`. Local `.env` has `ADMIN_REQUIRE_2FA=false` until staff set up 2FA (production default stays on).
- settings page has an "Admin URL" card. `ApplyTheme` + robots use the config path.
- Tests: `tests/Feature/Admin/AdminLoginTest.php`. Local admin account created for the owner (password given in chat, not stored anywhere).

### Live catalogue sync (2026-12-06) ✅
- [x] Read every live page (home, Premium, Unlimited, Cloud, Self-managed / Fully managed / Optimised VPS, Agency, Business
      Email, Business Gmail, Offers, Sales). Plan data, names and monthly / yearly prices copied into
      `config/ambition_pricing.php` (`$live()` helper, `$vpsSeries` = the 39 live VPS plans); 20% / 35% term pricing removed
      on the owner's instruction (live yearly = 12 x monthly; no 3-year term)
- [x] New groups and pages: `vps-managed` (/hosting/managed-vps, add-ons from `ambition_pricing.managed_addons`),
      `vps-optimised` (/hosting/optimised-vps), `agency` (/hosting/agency), `workspace` (/email/google-workspace),
      `/offers` (domain deals from `ambition_pricing.domain_offers`, claimed on WhatsApp `AMBITION_SALES_WHATSAPP`),
      `/sales`. Live `.php` URLs 301 to each. Menus and footer list them
- [x] `/hosting/vps`: Self-managed tab filters the 39 plans by location, vCPU, memory and storage (1 TB parsed);
      Fully managed tab shows the 3 management plans. Cart location badge follows the plan's location
- [x] Old placeholder slugs (`vps-1`…`vps-11`, `managed-2`…`managed-32`) are deactivated by the seeder

### Larger type + coloured footer (2026-12-06) ✅
- [x] Root font size 17px (`html { font-size: 106.25% }`): every rem size scales ~6%; hard-coded `text-[Npx]` converted to rem;
      header nav 15px → 17px; 11px badges → 12.75px. Header fits at 1280 / 1366 / 1920 (nav on one line), no overflow at 360 / 768
- [x] Footer on the new `sky` token (#DBEAFE) with a cobalt→indigo→violet hairline, a help strip (sales / 24/7 support / email
      cards), icon-chip column headings; AA contrast passes at 360 and 1280

### SSL removed + management only with a VPS (2026-12-06) ✅
- [x] SSL certificates removed (group, plans `ssl-*` retired, page, menu, footer); `/ssl` and `/ssl-certificates` 301 to home.
      Menu panel renamed "Email" (Business Email, Business Gmail)
- [x] `Cart::needsServer()`: a `vps-managed` line needs a `vps` line in the cart or an existing VPS service. Adding management
      alone redirects to the VPS plans with a banner; the cart shows "Choose the VPS for your management plan" and
      "Add a VPS to continue" instead of checkout; checkout refuses server-side. A VPS without management gets a
      "Want cPanel & WHM on your VPS?" card with the 3 management plans

### Wallet + Personal / Business sign-up (2026-12-06) ✅
- [x] `wallet_transactions` ledger + `users.wallet_balance` / `wallet_currency`; `WalletService` (row lock, ledger, audit)
- [x] Admin: Wallet card on `/admin/clients/{user}` (billing staff): Add funds (payment received: method + **required, unique
      transaction ID**), Credit adjustment / Deduct (reason required). `/admin/wallet` ledger with search + totals held
- [x] Client: `/dashboard/wallet` (balance, ledger, how to add funds, WhatsApp button with the account prefilled, "no GST on
      top-ups"); "Wallet" option next to Razorpay at checkout and on unpaid invoices (full payment; GST stays on the invoice)
- [x] Sign-up: Personal / Business (company + GSTIN or VAT / tax ID), phone with country code, 8+ char password; address
      moved to checkout; 6-digit email code (`/verify-email`) required before checkout; existing accounts marked verified
- [x] Playwright 360 / 1280: register (both types), wallet, admin client + wallet, checkout: no overflow, no AA failures

### Catalogue trim + live-style VPS page (2026-12-06) ✅
- [x] `/hosting/vps` rebuilt like https://www.ambitionhost.in/vps-hosting: quick links, then Developer (USA / India),
      Canada, Europe (Standard / Pro) and Business NVMe (USA / India) sections, each a toggle + arrow-driven card carousel
      (`components/product/vps-card`, 39 cards), monthly / yearly toggle. Management is shown as an add-on (`#panel`, `#managed`):
      "Want cPanel & WHM on your VPS?" with the 3 management plans. `server-list` and the vCPU/RAM filter were removed
- [x] Removed on the owner's instruction: Agency Hosting, WHM Reseller Hosting, Optimised VPS (groups, plans, pages,
      `whm-panel` art). Their slugs are in `PricingSeeder::RETIRED_PLANS`; `/hosting/agency`, `/hosting/reseller`,
      `/reseller-hosting`, `/agency.php` 301 to Cloud Hosting, `/hosting/optimised-vps` + `/optimised-vps.php` to `/hosting/vps#plans`
- [x] Hosting menu: Premium, Unlimited, WordPress, Cloud. VPS menu: Self-Managed VPS, Fully Managed VPS

### Phase 7: Live catalogue, VPS finder, two-column cart with coupons ✅
- [x] **Catalogue = live site**: groups `unlimited` (Seed 29 / Grow 44 / Connect 75 / Apex 175), `shared` renamed **Premium**
      (Starter 59 / Basic 149 / Plus 199 / Pro 269), `cloud` (Power 249 / Advanced 299 / Ultra 375), `email` (Starter 99 /
      Professional 199 / Enterprise 299), `vps` (11 KVM tiers from ₹428), `vps-managed` (6 tiers). One `$terms()` helper in
      `config/ambition_pricing.php` derives 1-year (−20%) and 3-year (−35%) rates; `term_discounts` documents them. Retired
      slugs are deactivated by `PricingSeeder` (old price rows removed). `savings_percent` uses an epsilon so 20% never shows as 19%
- [x] Pages: `/hosting/unlimited`, `/hosting/cloud` (new), Premium wording on `/hosting/shared`; `/hosting/vps` rebuilt with
      category tabs (`#plans` unmanaged / `#managed` deep link), vCPU / memory / NVMe minimum filters and a cycle toggle per tab
      (`components/product/server-list`); menus, footer and the home "Need something else?" list updated. WordPress, Reseller,
      SSL and AI stay in the nav and footer
- [x] **Live URLs** (`ambition.live_redirects`): `/domains.php`, `/pricings.php`, `/vps-hosting.php`, `/user/cart.php`, … 301
- [x] **Cart** (`cart/index`): 65/35 grid; item cards with group icon, location badge, first four specs, in-place billing
      period buttons with savings (`POST /cart/{id}/cycle`), renewal note, remove; domain pairing bar (live search) when a
      plan has no domain; illustrated empty state (`components/art/empty-cart`) with popular plans + domain search; sticky
      summary with line items, subtotal, promo, estimated GST (18% INR / 0% export USD), total, "You save" pill, trust list
- [x] **Coupons**: `promo_codes` table + `PromoCode` model; `App\Services\Cart\Promotions::evaluate()` (active, dates,
      max uses, once per client, currency, minimum spend, product groups incl. `domains`; percent or capped fixed amount);
      `POST/DELETE /cart/promo` (throttled); checkout drops a code that stopped applying; `BillingService::placeOrder()`
      re-checks it under a row lock, adds a negative `discount` invoice item (GST on the discounted amount, first invoice
      only), stores `orders.promo_code_id` and counts the use. `/admin/coupons` (billing role) CRUD with audit; used codes
      are switched off instead of deleted
- [x] Tests: `CartCouponTest` (9), `CatalogueTest` (4); old slugs in tests moved to the new catalogue

---

## Products & pricing like WHMCS + AI Hosting retired (2026-12-14)

- `/{admin}/pricing` = product list per group (plan, price, "Set-up after payment": Automatic with panel/server/package or
  Manual, status, Edit). `/{admin}/pricing/products/{plan}` (`admin.pricing.plan`, view = pricing.view; `admin.pricing.plan.update`
  PUT = pricing.manage) = one plan with tabs Details / Pricing / Set-up / Specs and a sticky Save. Set-up: Manual or Automatic;
  Automatic = Panel, 1. Server (or any with space), 2. Package (list follows the server: `initPlanSetup` in ui.js, packages from
  Servers > Load packages; "Reload packages from X" buttons). Automatic without a package is refused; Manual clears module/server/package.
  VPS groups = VPS node + panel plan id, email groups = Titan / Google Workspace + ResellerClub plan id, vps-managed = always manual.
  `/{admin}/pricing/domains` = TLD prices, add extension, exchange rates. Old bulk POST `admin.pricing.plans` still works.
  Views: `admin/pricing/{index,edit,domains,nav}`. Sidebar label "Products & pricing".
- AI Hosting (group `ai`) removed from `config/ambition_pricing.php`; seeder retires `ai-*`; migration `2026_12_21_000004`
  takes them off sale (rows kept for renewals). Agent VPS cross-sell no longer lists it.
- Tests: `tests/Feature/Admin/ProductPricingTest.php` + updated Admin/Agent/Domain/Server tests.
- **Next step:** on the server `migrate --force`; then per hosting plan: Edit > Set-up > Automatic > server > package > Save.

## Servers: nameservers from WHM (2026-12-14)

- `ServerDriver::nameservers()`: cPanel `get_nameserver_config`, DirectAdmin `CMD_API_ADMIN_SETTINGS` ns1/ns2 (cleaned by
  `CpanelDriver::cleanNameservers()`). Saved to `servers.nameservers` + `nameservers_checked_at` (migration `2026_12_21_000003`) by Test
  connection or the menu item "Check nameservers" (`admin.servers.nameservers`); shown under the host on /{admin}/servers. Test in `ServerAuthTest`.

## Servers: account count from WHM + one-click WHM login (2026-12-14)

- Migration `2026_12_21_000002`: `servers.account_stats` (JSON total/active/suspended) + `accounts_checked_at`.
  `ServerDriver::accountStats()`: cPanel = WHM `listaccts want=user,suspended`; DirectAdmin = `CMD_API_SHOW_USERS` (total only).
  Read by Test connection (on success) and the menu item "Refresh account count" (`admin.servers.accounts`).
  The Servers list shows total (with max accounts bar), active / suspended badges, "N linked to clients here" and when checked.
- "Log in to WHM" (`admin.servers.login`, cPanel only, servers.manage): `CpanelDriver::whmLoginUrl()` = `create_user_session
  service=whostmgrd` for the server user, opens in a new tab, audited `server.login`. No password typed or shown.
- Tests: `ServerAuthTest` (account count, WHM login).
- **Next step:** on the server run `migrate --force`, press Refresh account count / Log in to WHM on each server.

## Admin "My profile": staff change their own login email (2026-12-14)

- `/{admin}/profile` (`Admin\ProfileController`, routes `admin.profile*`, permission entry `[]` = every staff member): name, and the
  login email. New email = current password + a 6-digit `OneTimeCode` (purpose `email_change`, sent to the NEW address via
  `$context['to']`), then confirm; audited `staff.email_change_requested` / `staff.email_changed` (old/new). A mail failure shows
  "outgoing email is not working". Admin user menu "My profile" now opens it (was the client account page, where email is locked).
- Test: `tests/Feature/Admin/AdminProfileTest.php`.
- **Next step:** owner sets SMTP, changes the admin email at My profile, then switches on two-step at Password & two-factor.

## WHMCS import: servers added by hand + VPS IPs (2026-12-14)

- `WhmcsImporter::servers()`: a WHMCS server whose hostname or IP matches a server staff already added at `/admin/servers`
  (same module, not yet linked) is linked (`legacy_whmcs_server_id` set, token/packages kept, count `linked`) instead of a second,
  inactive copy. A server already linked is never overwritten by a re-run (count `kept`).
- `services()`: `tblhosting.dedicatedip` → `services.ip_address`, so an imported VPS gets its SSH details + control panel.
- Test: `WhmcsImportTest::test_a_server_added_by_hand_is_linked_and_a_vps_keeps_its_ip`.
- **Next step:** owner adds the WHM servers (same hostname as in WHMCS) with API tokens, sets Provisioning (module + package)
  on each plan, then runs `whmcs:import --products` and sends the list for `WHMCS_PRODUCT_MAP`, then `--dry-run`.

## Architecture notes (current)

- **No WHMCS at runtime.** Pricing, cart, domain checks and login are native.
- **Pricing flow:** `config/ambition_pricing.php` → `PricingSeeder` → DB → `CatalogCompiler` → cached catalogue → `PricingService` → components → `data-amounts` JSON → `currency.js`. `PricingService::cheapestPlan($group)` powers every "from ₹X" label.
- **Copy flow:** product headlines/intros/included/FAQ, home FAQ, reviews, status, contact, spec + resource labels, home speed model,
  showcase and data-center facts → `config/ambition.php`.
- **Plan resources:** `hosting_plans.resources` / `free_domain` → `CatalogCompiler` → `plan-card` drawer + `product/compare` "Server resources".
- **Progressive enhancement (`resources/js/ui.js`):** `[data-specs-sync]`, `[data-tabs]` (ARIA tabs + arrow keys), `[data-speed-model]`,
  `[data-ticker]`, `[data-purge]`, `[data-play]`. Every widget renders a correct static state without JS.
- **Icons:** `scripts/build-icons.mjs` scans quoted lowercase names in `resources/views` + `config`; unknown icon throws outside production.
- **Theme:** light only. Section rhythm alternates `bg-paper` / `bg-cloud`; product plans default to `surface="bg-cloud"`.
  Mock-ups use `.mock`; status uses `.pill-*`. See CLAUDE.md §6 for the token table and contrast rules.
- **Visual QA scripts (cloud session scratchpad, not committed):** Playwright contrast scan (text colour vs effective
  background incl. gradients, AA thresholds) and per-element overflow scan at 7 widths. Re-create if needed before big UI changes.
- **Mobile layout traps (fixed, keep in mind):** grid children need `min-w-0` / `grid-cols-1`; `fieldset` min-width is reset in
  `app.css`; wrap `sr-only` tables in a `div.sr-only` (tables ignore overflow).
- **Product URLs:** each pricing group in `config/ambition_pricing.php` has `route` (+ optional `anchor`, e.g. cloud → `hosting.vps#cloud`) and `legacy_path`.
  Always link with `PricingService::groupUrl($group)`; menu, footer and homepage do. A new group needs a route + view in `routes/web.php`.
- **Product page building blocks** (`resources/views/components/product/*`): `hero-cta`, `plans`, `compare` (specs from PricingService + config feature rows;
  a feature row repeating a spec label is skipped), `architecture`, `steps`, `faq-section` (+FAQPage JSON-LD), `schema` (Product JSON-LD). Page copy: `config('ambition.products.{group}')`.
- **SEO:** `SeoController::publicRoutes()` = named, parameterless GET routes minus `legacy.*`, auth/guest and `PRIVATE`. It feeds the sitemap *and* `RouteAuditTest`,
  so a new public page appears in the sitemap and must be linked. Per-page meta: pass `title`, `description`, `image`, `noindex` to `@extends('layouts.app', [...])`.
  JSON-LD uses `{!! json_encode(..., JSON_HEX_TAG …) !!}`, not `@json()` (the directive breaks on multi-line arrays).
- **Contact:** `ContactController` → `Inquiry` model → `InquiryReceived` mail. `.env.example` lists every `AMBITION_*` setting.
- **Mega-menu panels** are absolutely positioned against the header container; JS adds `.is-open`. Without JS the panels stay closed and the footer sitemap/mobile links remain usable.
- **Domain search:** form GETs `/domains?domain=…` without JS; with JS it fetches `/domains/check` and adds to cart via `fetch` (CSRF from `<meta name="csrf-token">`).
- **Network note (cloud sessions):** `fonts.bunny.net` and `rdap.org` are blocked inside the Claude cloud container, so live search shows "Couldn't check" there. Tests fake RDAP; on a real server lookups work.
- **Status page** is config-driven (`ambition.status`), not live monitoring yet.
- **Billing flow (Phase 4):** `Cart::lines($currency)` → `CheckoutController` → `BillingService::placeOrder()` (order + pending
  services/domains + unpaid invoice, tax from `TaxCalculator`) → `GatewayManager::find()->begin()` → callback/webhook →
  `BillingService::markPaid()` (row-locked, idempotent by `payments.gateway_payment_id`, checks amount + currency, numbers the
  tax invoice, applies each item: activate / renew / upgrade) → `InvoicePaid` event (provisioning hook).
- **Currency at checkout** comes from the billing country (`billing.currency_by_country`), not the header switcher; the review
  page says so when they differ. Invoice amounts always print with 2 decimals (`<x-money>` / `PricingService::format(…, decimals: 2)`).
- **Invoice data is a snapshot:** `invoices.billing` stores the customer's name/GSTIN/address at issue time; later address edits
  only affect new invoices. Unpaid invoices have no number ("Proforma P-000042"); numbers are never skipped.
- **Renewals and upgrades:** `renewService()` / `renewDomain()` reuse an open invoice; `upgradeOptions()` lists bigger plans
  in the same group with charge = (new renewal − current renewal) × share of the term left.
- **Client-area records** are private: `Client\Concerns::own()` answers 404 for another account's id. Pages use
  `layouts/dashboard.blade.php` (side nav, `x-flash`); forms use `x-form.field` + `x-form.billing-fields` and the `.field*` classes.
- **Gateways config:** `config/services.php` (`razorpay.*`, `stripe.*`) and `config/billing.php` (`preferred`, `test_mode`,
  seller state, SAC, LUT ARN, invoice prefix, due/notice days, default nameservers, GST state codes). `config/countries.php` lists countries.

- **Brand (Phase 5):** `site_settings` → `BrandService::apply()` at boot → `config('ambition.*')`, `mail.from.name`,
  `billing.seller_state` (from the GSTIN unless `AMBITION_GST_STATE`). A renamed company also replaces the default name inside
  the config copy, so product copy follows. Cached; saving settings flushes it.
- **Roles and 2FA:** `users.role`; `EnsureStaff` (`staff`, `staff:billing`, `staff:admin`). Staff log in to `/admin`; clients
  get 404 there. Without 2FA, staff are sent to `/dashboard/security` (unless `ADMIN_REQUIRE_2FA=false`).
- **Provisioning:** a plan is automated when `hosting_plans.server_module` + `server_package` are set; new accounts go to the
  least-full active server of that module. Failures are stored in `services.provisioning_error`, audited, and retried from
  `/admin/services`. Only an "Overdue invoice" suspension is lifted by paying.
- **Registrars:** the domain's registrar if active, else an active registrar listing the TLD, else the default; none → the
  action stays manual (staff complete it in `/admin/domains`). Errors go to `domains.sync_error`.
- **Importer:** reads only. Unpaid WHMCS invoices get no number (they are numbered when paid here); paid ones keep their
  WHMCS number (prefixed `WHMCS-` on a clash), so a WHMCS sequence in the `AH/2026-27/…` format continues. WHMCS server
  passwords and service passwords cannot be decrypted, so imported servers start inactive until a token is entered.

## Routes (all GET pages must be reachable from `/`; enforced by `RouteAuditTest`)

| Method | URI | Name |
|---|---|---|
| GET | `/` | `home` |
| GET | `/hosting/shared`, `/hosting/wordpress`, `/hosting/vps` (cloud at `#cloud`), `/hosting/reseller` | `hosting.shared`, `hosting.wordpress`, `hosting.vps`, `hosting.reseller` |
| GET | `/ai-hosting`, `/email`, `/ssl` | `hosting.ai`, `email`, `ssl` |
| GET | `/shared-hosting`, `/wordpress-hosting`, `/cloud-hosting`, `/vps-hosting`, `/reseller-hosting`, `/business-email`, `/ssl-certificates` | `legacy.{group}` (301) |
| GET | `/domains`, `/domains/transfer` | `domains.index`, `domains.transfer` |
| GET | `/domains/check` | `domains.check` (JSON, throttled) |
| GET | `/about`, `/contact`, `/status` | `about`, `contact`, `status` |
| POST | `/contact` | `contact.store` (throttle 5/min) |
| GET | `/sitemap.xml`, `/robots.txt` | `sitemap`, `robots` |
| GET | `/terms`, `/privacy`, `/refund-policy`, `/acceptable-use` | `legal.terms`, `legal.privacy`, `legal.refund`, `legal.aup` |
| GET | `/currency/{code}` | `currency.switch` |
| GET/POST/DELETE | `/cart`, `/cart/add`, `/cart/{id}` | `cart.index`, `cart.add`, `cart.remove` |
| GET/POST | `/login`, `/register` | `login`, `login.store`, `register`, `register.store` (guest) |
| GET/POST | `/forgot-password`, `/reset-password/{token}`, POST `/reset-password` | `password.request`, `password.email`, `password.reset`, `password.update` (guest) |
| POST | `/logout` | `logout` (auth) |
| GET/POST | `/checkout`, POST `/checkout/address` | `checkout`, `checkout.store`, `checkout.address` (auth) |
| GET | `/dashboard` | `dashboard` (auth) |
| GET/POST | `/dashboard/services`, `/dashboard/services/{service}`, POST `…/renew`, `…/upgrade` | `dashboard.services`, `dashboard.services.show`, `.renew`, `.upgrade` |
| GET/PUT/POST | `/dashboard/domains`, `/dashboard/domains/{domain}`, PUT `…/nameservers`, `…/auto-renew`, POST `…/epp`, `…/renew` | `dashboard.domains*` |
| GET | `/dashboard/invoices`, `/dashboard/invoices/{invoice}` | `dashboard.invoices`, `dashboard.invoices.show` |
| GET | `/dashboard/wallet` | `dashboard.wallet` |
| GET/POST | `/verify-email`, `/verify-email/resend` | `verify-email`, `verify-email.check`, `verify-email.resend` (auth) |
| GET / POST | `/admin/wallet`, `/admin/clients/{user}/wallet` | `admin.wallet`, `admin.clients.wallet` (staff:billing) |
| POST/GET | `/dashboard/invoices/{invoice}/pay`, `/razorpay`, `/stripe` (return), `/test-payment` | `invoices.pay`, `invoices.razorpay.callback`, `invoices.stripe.return`, `invoices.test.complete` |
| GET/POST | `/dashboard/tickets`, `/dashboard/tickets/new`, `/dashboard/tickets/{ticket}`, POST `…/reply`, `…/close` | `dashboard.tickets*` |
| GET/PUT | `/dashboard/account`, PUT `/dashboard/account/password` | `dashboard.account`, `.update`, `.password` |
| POST | `/webhooks/razorpay`, `/webhooks/stripe` | `webhooks.razorpay`, `webhooks.stripe` (CSRF-exempt, signed) |
| GET/POST | `/login/two-factor` | `two-factor.challenge`, `two-factor.verify` |
| GET/POST/DELETE | `/dashboard/security`, `…/two-factor`, `…/two-factor/confirm`, `…/two-factor/recovery-codes` | `dashboard.security*` |
| POST | `/dashboard/services/{service}/sso`, `…/downgrade` | `dashboard.services.sso`, `.downgrade` |
| PUT/POST/DELETE | `/dashboard/domains/{domain}/lock`, `…/dns`, `…/dns/{record}` | `dashboard.domains.lock`, `.dns.store`, `.dns.destroy` |
| GET | `/dashboard/tickets/{ticket}/attachments/{attachment}` | `dashboard.tickets.attachment` |
| GET | `/admin` | `admin.dashboard` (staff) |
| GET/PUT | `/admin/clients`, `/admin/clients/{user}` | `admin.clients*` (update: admin) |
| GET/POST/PUT | `/admin/tickets`, `/admin/tickets/{ticket}`, `…/reply`, `…/attachments/{attachment}` | `admin.tickets*` (staff) |
| GET/POST | `/admin/invoices`, `/admin/invoices/{invoice}`, `…/paid`, `…/cancel` | `admin.invoices*` (billing) |
| GET/POST | `/admin/services`, `…/{service}/action`, `/admin/domains`, `…/{domain}/action` | `admin.services*`, `admin.domains*` (billing) |
| GET/POST | `/admin/pricing`, `…/plans/{group}`, `…/tlds`, `…/tlds/add`, `…/currencies` | `admin.pricing*` (admin) |
| GET/PUT | `/admin/settings` | `admin.settings`, `.update` (admin) |
| GET/POST/PUT/DELETE | `/admin/servers`, `/admin/servers/new`, `…/{server}/edit`, `…/{server}/test` | `admin.servers*` (admin) |
| GET/PUT/POST | `/admin/registrars`, `…/{module}`, `…/{module}/test` | `admin.registrars*` (admin) |
| GET | `/admin/audit` | `admin.audit` (admin) |
| GET/POST | `/admin/migrate-whmcs`, `/admin/migrate-whmcs/runs/{run}` | `admin.migrate`, `.store`, `.show` (admin) |
| GET | `/dashboard/search`, `/dashboard/order` | `dashboard.search` (throttled), `dashboard.order` |
| POST | `/dashboard/invoices/pay-all` | `dashboard.invoices.pay-all` |
| GET/POST | `/dashboard/vps`, `/dashboard/vps/{service}`, `…/status`, POST `…/power`, `…/reinstall`, `…/password`, `…/console` | `dashboard.vps*` (throttled per action) |
| GET/POST/PUT/DELETE | `/admin/vps-nodes`, `…/new`, `…/{node}/edit`, `…/{node}/test`, PUT `…/services/{service}` | `admin.vps-nodes*` (admin) |
| GET/POST/DELETE | `/admin/themes`, `…/{slug}/screenshot`, POST `…/{slug}/activate`, DELETE `…/{slug}` | `admin.themes*` (admin; upload throttled 10/min) |
| GET | any public page `?preview_theme={slug}` / `?preview_theme=off` | staff-only theme preview (`ApplyTheme`) |

- **Themes (Phase 6):** `ThemeManager` (singleton) registers the active theme at boot; `ApplyTheme` (web middleware) resets it
  per request, forces the default theme on `/admin`, and applies a staff preview from the session. Uploaded themes live in
  `config('admin.themes_path')` (keep it on persistent storage); their `assets/*` are copied to `public/themes/{slug}`
  (gitignored) and linked after the core CSS. Bundled themes may add Vite entries (`theme.json` `assets`); `app.css` has
  `@source '../themes'` so Tailwind sees their classes. The installer is defence in depth, not a sandbox: Blade is PHP.

## Live site catalogue (read from https://www.ambitionhost.in/ on 2026-12-06; now fully in config/ambition_pricing.php)
- **Unlimited hosting** (`/unlimited-shared-hosting.php`): Seed ₹29 (1 domain, 1 GB SSD), Grow ₹44 (1 domain, unlimited SSD,
  5 subdomains), Connect ₹75 (most popular, 5 domains), Apex ₹175 (unlimited domains, free .COM on yearly).
- **Premium hosting** (`/shared-hosting.php`): Starter ₹59 (1 site, 10 GB NVMe, 1 GB RAM, 1 email), Basic ₹149 (3 sites, 25 GB,
  2 GB RAM), Plus ₹199 (most popular, 10 sites, 35 GB, 2 GB RAM, free .IN), Pro ₹269 (25 sites, 50 GB, 2 GB RAM, free .COM).
  Free domain only on selected yearly plans.
- **Cloud hosting** (`/cloud-hosting.php`): Power ₹249 (1 site, 30 GB NVMe, 4 GB RAM, free .IN), Advanced ₹299 (most popular,
  2 sites, 40 GB, free .COM), Ultra ₹375 (50 sites, 50 GB, free .COM); each renews at the same price.
- **Self-managed VPS** (`/vps-hosting.php`): 39 plans in 4 locations, from ₹428 (Developer, USA/India), ₹599 (Canada),
  ₹841 (Europe), ₹1,249 (Business NVMe); per-plan specs did not extract and need the owner's list.
- **Fully-managed VPS** (`/fully-managed-vps.php`): Basic ₹1,500, Standard ₹2,000 (most popular), Advanced ₹3,000;
  add-ons from ₹499 / ₹299 / ₹349.
- **Business email** (`/business-email.php`): Starter ₹99, Professional ₹199, Enterprise ₹299 (40% off first year, yearly).
- **Domains** (`/pricings.php`, register / renew / transfer ₹): .com 749/1199/1099, .in 675/699/679, .co.in 599/649/649,
  .net 825/1199/1299, .org 799/1349/1199, .us 499/899/749, .co 399/3299/3299, .xyz 299/1399/1399, .online 299/2399/2399,
  .shop 149/3999/3999, .store 299/3999/3999, .site 199/2499/2499, .io 3299/4199/4199, .ai 7999/7999/7999, .me 699/1699/1699,
  .info 399/1699/1399, .biz 599/1099/1099, .co.uk 629/1799/1799, .top 299/551/551, .tech 399/4999/4999, and more.
- Pages on the live site with no equivalent here yet: Unlimited hosting, Fully-managed VPS, Agency hosting, Optimised VPS,
  Business Gmail, offers, sales. (WordPress, reseller, SSL and AI pages exist here but not in the live menu.)

## Content to verify before launch
- USD prices, `AMBITION_SERVER_LOCATION` ("Mumbai, India"),
  the cart trust copy in `ambition.cart_trust` (30-day money-back scope must match `legal/refund`).
- Business claims in copy: "30-day money-back", "free migration", "99.99% uptime" (`AMBITION_UPTIME_30D`), "engineer replies within one working day", support hours.
- Legal drafts in `resources/views/legal/*`; GSTIN / legal name / address via `.env` (`AMBITION_GSTIN`, `AMBITION_LEGAL_NAME`, `AMBITION_ADDRESS`).
- Add real, permissioned reviews to `ambition.reviews.items` and set `AMBITION_RATING_SCORE` / `_COUNT` / `_SOURCE` / `_URL` from your
  real Google or Trustpilot profile; until then both stay hidden (by design: no invented ratings).
- **Claims added in the overhaul (confirm or edit in `config/ambition_pricing.php` `resources` and `config/ambition.php`):** DDR5 ECC RAM,
  NVMe Gen4, per-plan LVE limits (I/O, IOPS, entry processes, nproc, PHP workers, inodes), JetBackup restore points, Imunify360 on every plan,
  AMD EPYC, free domain per plan (`free_domain`), "around 10x the random-read IOPS of SATA", 24/7 support in Hindi and English,
  Tier III data center facts, the speed-model numbers (`ambition.home.speed`, labelled illustrative) and IOPS chart figures.
- **Technical claims written in Phase 3 copy (confirm or edit in `config/ambition.php`):** AMD EPYC vCPUs, NVMe Gen4 in RAID-10,
  Tier III Indian data center, CloudLinux isolation, PHP 7.4–8.3, Redis on Business/Pro, 1 Gbps ports, DDoS mitigation, VPS OS list
  (Ubuntu/Debian/AlmaLinux/Rocky), provisioning "about 5 minutes", transfer "5 to 7 days", email DNS records (`mx1.ambitionhost.in` etc.),
  SSL warranty amounts, reseller calculator default charge (₹299 / $5 per client).
- Set `AMBITION_WHATSAPP`, `AMBITION_PHONE`, `AMBITION_GSTIN`, `AMBITION_LEGAL_NAME`, `AMBITION_ADDRESS`, `AMBITION_INQUIRY_EMAIL` in production `.env`
  (empty values hide the WhatsApp/phone links and GSTIN), and a real `MAIL_MAILER` (default `log`) so inquiries are emailed.
- **Billing go-live (Phase 4):** set `AMBITION_GSTIN` (without it invoices say "Invoice", not "Tax invoice", and Indian
  sales default to IGST), `AMBITION_GST_STATE` if it differs from the GSTIN prefix, `AMBITION_SAC` (998315 assumed: confirm with
  your CA), `AMBITION_LUT_ARN` for zero-rated exports, `RAZORPAY_KEY_ID/SECRET/WEBHOOK_SECRET`, `STRIPE_SECRET/WEBHOOK_SECRET`,
  `PAYMENTS_TEST_MODE=false`. Register webhook URLs `https://ambitionhost.in/webhooks/razorpay` (events `payment.captured`,
  `order.paid`) and `/webhooks/stripe` (`checkout.session.completed`, `checkout.session.async_payment_succeeded`).
  Have your CA confirm the invoice layout and the CGST/SGST vs IGST rule for your registration.
- **Phase 5 go-live:** create the first admin (`php artisan admin:user you@example.com --role=admin`), turn on 2FA, enter the
  brand at `/admin/settings`, server API tokens at `/admin/servers`, registrar keys at `/admin/registrars` (start in sandbox),
  set `server_module`/`server_package` per plan in `/admin/pricing`, and run `schedule:run` every minute from cron.
  **Seed prices are placeholders**: ambitionhost.in could not be reached from the build container, so confirm every price in `/admin/pricing`.
- `APP_ENV=production` is what opens `robots.txt` to crawlers; set `APP_URL` to `https://ambitionhost.in` so canonical/sitemap URLs are right.

## Changelog
- **Type + footer:** 17px root type scale, larger header nav; sky-blue footer with help strip and icon headings.
- **SSL removed; management only with a VPS** (cart notice, checkout block, VPS upsell in the cart); 137 tests.
- **Wallet + sign-up:** client wallet (staff top-up with transaction ID, no GST; pay checkout / invoices), `/admin/wallet`;
  Personal / Business sign-up with phone country code and a 6-digit email code before checkout; 135 tests.
- **Catalogue trim:** live-style `/hosting/vps` (4 series, toggles, card carousels, cPanel & WHM add-on); Agency, WHM
  Reseller and Optimised VPS removed (301s); Hosting menu = Premium, Unlimited, WordPress, Cloud; 130 tests.
- **Live catalogue sync:** every live plan name and price (39 VPS, managed, optimised, agency, email, Gmail);
  live monthly + yearly prices only; new pages managed VPS, optimised VPS, agency, Business Gmail, offers, sales; 129 tests.
- **Phase 7:** live catalogue (Unlimited, Premium, Cloud, Email, KVM + managed VPS) with 20% / 35% term savings;
  VPS tabs + filter; live `.php` 301s; two-column cart with cycle switch, domain pairing, coupons (`/admin/coupons`), GST
  estimate; discount invoice line; 128 tests.
- **Phase 6:** Laravel 12 (audit clean); sidebar client portal with KPIs, Pay all, search, notifications, SSO quick actions;
  VPS control panel (power, reinstall, root password, SSH keys, telemetry, noVNC) over Virtualizor / Proxmox / SolusVM drivers;
  `/admin/vps-nodes`; `/admin/themes` gallery, staff preview, activation, validated ZIP installer, `theme:use`; bundled
  `default` + `cloud-pro` themes; 115 tests.
- **Phase 5:** one-line navbar; white-label brand + theme engine; geo-IP currency; legacy WHMCS passwords + TOTP 2FA;
  cPanel/DirectAdmin provisioning, SSO; Namecheap/ConnectReseller/Cosmotown registrars, DNS, lock, EPP; downgrades; ticket
  attachments; renewal/overdue/domain-sync crons; `/admin` control center with roles and audit log; WHMCS importer (CLI + admin);
  92 tests on PHP 8.2 + 8.3.
- **Phase 4:** native billing: register/reset/account; GST engine (CGST+SGST / IGST / export); checkout; Razorpay + Stripe +
  test simulator with verified, idempotent webhooks; FY-numbered GST tax invoices with print/PDF; dashboard for services
  (renew, prorated upgrade), domains (NS, EPP, auto-renew, renew), invoices and tickets; 62 tests on PHP 8.2 + 8.3.
- **Light theme:** dark palette retired for the bright "Daylight & Cobalt" theme across every page, illustration and the footer;
  `LightThemeTest` guard; AA contrast and overflow verified; 35 tests on PHP 8.2 + 8.3.
- **Overhaul:** Laravel 11 / PHP 8.2+; plan resources + free domain in the DB; spec drawers, savings badges, sticky matrix; Lucide icons;
  SVG/interactive art on every product page; new home hero with TLD ticker and speed visualizer; real-only reviews/rating; 31 tests on PHP 8.2 + 8.3.
- **Phase 3:** dedicated Shared/WordPress/VPS+Cloud/Reseller/Email/SSL pages with comparison tables, architecture specs, calculators and FAQs; 301s from old URLs; `/domains/transfer` with encrypted EPP; working `/contact` with DB storage + mail; sitemap, robots, OG/Twitter, Organization/Product/FAQPage JSON-LD; 25 tests passing.
- **Phase 2:** new enterprise palette; glass mega-menu header; enterprise footer with status + payment badges; homepage; data-driven product pages; domains page; company/status/legal pages; client login + dashboard shell; concurrent RDAP; 17 tests passing.
- **Phase 1:** Laravel 13 scaffold; WHMCS retired for native architecture; pricing DB + `PricingService`; currency switcher; native cart + RDAP check; AI Hosting page.
