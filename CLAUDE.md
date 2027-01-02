# AmbitionHost.in — Permanent Project Rules

> Read this file, `notes/BLUEPRINT.md` (owner's master blueprint, Hindi; PDF `notes/AmbitionHost-Master-Blueprint.pdf`),
> `notes/SRS.md` (requirements + status + open questions) and `PROGRESS.md` before doing anything. They are the memory of this
> project across sessions and Claude accounts. Git history is the source of truth.

## 1. What we are building

A **100% self-hosted, standalone Laravel application** for AmbitionHost.in (Indian web hosting company):
public marketing site + native cart/checkout + client dashboard + admin billing portal.

**Owner's standing goal:** the live site https://www.ambitionhost.in/ (today on WHMCS) keeps every page and **the same
prices**; only the design changes. The backend is our own, at WHMCS level, and must plug into any template/frontend for
any hosting or domain company (themes are swappable, brand is data, backend never depends on a theme).

**WHMCS is being retired.** There are NO WHMCS redirects, NO WHMCS API calls and NO WHMCS PIDs at runtime.
Existing WHMCS data (clients, services, domains, invoices, tickets, products) will be migrated into this
app's database by `php artisan whmcs:import` (Phase 5). The only WHMCS reference allowed in the schema is a
nullable `legacy_whmcs_*` column used by that importer.

## 2. Stack

- Laravel 12 on **PHP 8.2+** (composer `config.platform.php` is pinned to 8.2.0 so the lock installs on 8.2; CI runs 8.2, 8.3, 8.4).
  Blade templates + anonymous Blade components. Never put `<?xml` in a Blade file (breaks with `short_open_tag`): print it from PHP.
- Tailwind CSS v4 via Vite (`@theme` tokens in `resources/css/app.css`), vanilla JS modules (Alpine.js allowed if needed).
- Fonts self-hosted via `@fontsource/*` npm packages. No third-party font CDN.
- DB: SQLite locally (`database/database.sqlite`), MySQL/MariaDB in production. Migrations must stay portable.
  A plain `->timestamp('x')` is changed by MariaDB at every save: always add `->useCurrent()` or `->nullable()`, or use `dateTime()` (`SavedDatesTest`). Before a release run the suite once on MariaDB too.
- Payments (Phase 4): Razorpay (UPI / RuPay / cards / net banking) first, Stripe ready for USD.

## 3. Centralised pricing & currency rule (NON-NEGOTIABLE)

- **Never hardcode a price, renewal rate, TLD price or currency symbol in Blade, JS or a controller.**
- Live data lives in the DB tables: `currencies`, `hosting_plans`, `hosting_plan_prices`, `domain_tlds`, `domain_tld_prices`.
  The Admin Pricing Manager edits these (inputs per month, stored as cycle totals), laid out like WHMCS (owner 2026-12-14): `/admin/pricing`
  = product list, `/admin/pricing/products/{plan}` = one plan (Details / Pricing / Set-up: Manual or Automatic > server > package / Specs),
  `/admin/pricing/domains` = TLD prices + exchange rates. AI Hosting (group `ai`) is retired. Model saves flush the pricing cache automatically.
- `config/ambition_pricing.php` is the **seed + fallback** catalogue only (`php artisan db:seed --class=PricingSeeder`).
  If the DB is empty or unreachable, `PricingService` falls back to it, so the site always renders prices.
- **One read path:** `App\Services\Pricing\PricingService` (singleton). In Blade use the components:
  - `<x-price plan="shared-business" />` per-month (or per-year for SSL) price in the active currency
  - `<x-price plan="..." cycle="annually" field="renewal_per_unit" />` (fields: `per_unit`, `price`, `renewal`, `renewal_per_unit`, `list_per_unit`, `list`)
  - `<x-price plan="..." all-cycles />` inside `[data-cycle-scope]` to follow a `<x-cycle-toggle>`
  - `<x-tld-price tld="co.in" action="register|renew|transfer" />`
  - `<x-currency-switcher />`, `<x-cycle-toggle>`, `<x-tax-note />` (prints nothing: **GST is mentioned only at sign-up and on the billing address / checkout**, owner 2026-12-12; never on public pages or the cart, `CurrencyAndCartTest` guards it)
  - `<x-add-to-cart plan="..." cycle="..." />` posts to the internal cart.
- DB stores **cycle totals** (e.g. triennial ₹69/mo is stored as `price = 2484.00`); `PricingService::quote()` derives per-month figures.
  A currency with no explicit price row is auto-converted from the default currency with `currencies.exchange_rate`.
- Plan technical data also lives on `hosting_plans`: `resources` (JSON: cpu, ram, storage, io, iops, ep, nproc, php_workers,
  inodes, backups, security, …; labels/icons in `ambition.resource_labels`) and `free_domain` (e.g. `.in`). Offers are
  derived, never typed: `cheapestPlan()`, `cheapestPlanWithFreeDomain()`.
- Currency switcher: INR ₹ (default) / USD $ / EUR €. First visit (owner 2026-12-30, common rule for all our websites): India → INR, the 27 EU countries → EUR, every other country → USD (= USDT, 1:1); a logged-in client's billing country beats the visitor country, the client's own choice beats both;
  billing: India INR by default, or USD / EUR when the client chooses it at checkout (GST always stays, owner 2026-12-25), EU EUR and other countries USD by default, or the other of the two when chosen (0% export). Choice persists in `localStorage` + the unencrypted `ah_currency`
  cookie, which `ResolveCurrency` middleware reads (cookie > session > default) and mirrors into the session.
  JS (`resources/js/currency.js`) re-renders every `[data-amounts]` element instantly with no reload.
- Prices displayed with `.price` (tabular numerals). The cart always recalculates from `PricingService`; never trust a posted amount.
- Admin price boxes: staff type the default currency only; other-currency boxes show the converted figure (`data-auto-from`) and stay empty = auto. A multi-year domain costs the first-year price x years.
- **Billing periods (owner 2026-12-25):** every hosting and VPS plan is sold for 1, 3, 6 and 12 months and nothing longer, WordPress too (`CatalogCompiler::STANDARD_CYCLES`), except Windows RDP and Residential VPS: monthly only (owner 2027-01-01); **no plan has a discount (owner 2026-12-26):** every term = monthly price x months (`CatalogCompiler::fixedTerms()`), staff type only the monthly price, older term rows and list prices are ignored, no crossed-out price or "Save %" on plans (coupons stay); Business Email 1 and 12 months, Google Workspace yearly only. Domains: years, as ticked per extension.
- Promo codes are evaluated only by `Promotions::evaluate()` on priced lines (cart, checkout, and again under a lock in
  `BillingService::placeOrder()`); the discount is a negative `discount` invoice item, so GST is charged on the discounted amount.

## 4. Internal routes only

- All "Buy now" / "Order" buttons → `POST /cart/add` (`route('cart.add')`). Domain search → `GET /domains/check` (JSON, RDAP-based, concurrent).
- Client login → `route('login')` (native Laravel auth); logged-in users → `route('dashboard')`.
- No link may point to WHMCS (`my.ambitionhost.in`, `cart.php`, `clientarea.php`, …).
- **Addresses follow the page name and have no `#` (owner 2026-12-26):** `/hosting/premium`, `/business-email`, `/business-gmail`, `/domains/pricing`; an address that changes gets a 301 in `ambition.live_redirects`. In-page jumps may use `href="#id"`; `body[data-clean-url]` + `initAnchorSettle()` take the # out of the address bar after the jump.
- Link to a product group with `app(PricingService::class)->groupUrl('vps')` (the group's `route`
  in `config/ambition_pricing.php`), never a literal path. Old URLs live in `legacy_path` and 301 to the new page.
- Sensitive cart data (EPP/auth codes) is stored encrypted (`Crypt`) and never echoed back to the page.
  `domains.epp_code` uses the `encrypted` cast, is `$hidden`, and is shown only in the response to an explicit POST.

## 4a. Billing rules (Phase 4)

- Every invoice amount comes from `PricingService` via `BillingService`; never from the request. Tax only from `TaxCalculator`.
- Billing currency: `TaxCalculator::currencyFor()`. Tax follows the billing address, never the currency. India: the currency the client chose (default INR); abroad: USD or EUR, never INR. Checkout bills the currency the page showed (`billed_in`); renewals stay in the currency of the purchase.
- An invoice is paid only through `BillingService::markPaid()` (idempotent, checks amount + currency, assigns the FY number).
  Gateways verify signatures; webhooks live under `/webhooks/*` (CSRF-exempt). `TestGateway` must never work in production.
- Client-area controllers call `$this->own($record)` before touching a record (another account's id → 404).
- **Wallet** (WHMCS credit balance): only `WalletService` changes `users.wallet_balance` (row lock + `wallet_transactions` ledger line
  with `balance_after` + `Audit::log`). Funds come in as USDT (below) or through billing staff at `/admin/clients/{user}#wallet` after the sales team
  takes payment (WhatsApp / UPI / bank); a top-up **requires a transaction ID, unique across top-ups**, and carries **no GST** (an advance,
  not a sale). Clients pay checkout or an unpaid invoice with `gateway=wallet` (full amount only); `payInvoice()` debits and calls
  `markPaid(..., 'wallet', 'WALLET-{line id}')` in one transaction, in one step with the wallet price below. One currency per wallet.
- **USDT (owner 2026-12-25): only for adding wallet funds (owner 2027-01-01)**, never a payment method at checkout or on an invoice (`GatewayManager` does not know it). Nothing is added to the website on our own: ask the owner first. `App\Services\Usdt\{UsdtPayments,UsdtChain,UsdtSettings,UsdtAddress}`, tables `usdt_payments` / `usdt_transfers`, settings at Payment gateways > USDT or `php artisan usdt:setup {addresses}` (the owner's addresses stay in the database, never in git: the repository is public; only receiving addresses, **never a private key**), staff page `/{admin}/wallet/usdt`, `usdt:check` every minute.
  Each open request has its own exact amount; only a confirmed transfer of the real USDT contract with exactly that amount is credited by itself (wallet; `markPaid('usdt')` only for invoice requests opened before 2027-01-01). A transaction ID alone never credits: hashes are public, so another amount waits for staff. 1 USDT = 1 USD, other currencies by `exchange_rate`, fixed at the request. Wallet page: INR = sales WhatsApp, USD / EUR = card through sales, USDT = QR. A currency without an online card gateway offers `SalesTeamGateway` at checkout: it opens WhatsApp with the cart in the message and **places no order** (sales place it).
- **Wallet top-up invoices (owner 2026-12-25):** every top-up gets a paid invoice `type = topup`, shown as `Wallet invoice W-000123` (`WalletService::invoiceTopUp()`): no GST, no FY number, no `payments` row (the wallet line `Invoice::topUp()` holds the transaction ID), never in `billable()`, reports or list totals, not refundable as a GST invoice. Invoice search (admin and client) also finds a transaction ID (`orPaidWith()`). Transaction IDs are always shown in full with a copy button.
- **No sideways scrolling (owner 2026-12-25):** every admin / client table is a `ui-table` (`x-ui.table`); `initTableFit()` in `ui-kit.js` makes it fit its card (snug > tight > rows of labelled fields). Give every column a head text (it becomes the label), never add another scroll box around a table.
- **Payment, then Accept, then Active (owner 2026-12-30, like WHMCS):** `App\Services\Orders\OrderGate`, checked by the `Service` and `Domain` models on every status change, so nothing can go around it. Unpaid: nothing becomes active, is built or bought. Paid + automatic plan (server module + package): built and the order accepts itself (`Order::settle()`), whatever the product. Manual plan, or any domain in the order: staff press Accept (`OrderManager::accept()`, refused while unpaid) before a service or domain can be Active; a domain with automatic buying is bought at Accept. Pages show "Please accept the order first" with a button to the order. `OrderGate::allow()` only for changes the system makes after a payment. `OrderGateTest`.
- **Management plans need a VPS:** `vps-managed` is an add-on (cPanel & WHM + server team), never a server. `Cart::needsServer()`
  blocks checkout until the cart has a `vps` plan or the client already owns a VPS service.
- **Paying from the wallet costs the price only, no 18% on top (owner 2026-12-25):** Razorpay and the other gateways charge price + GST; the wallet charges the pre-tax price
  (`WalletService::priceOf()`). An invoice paid from the wallet shows that full price and **no GST at all** (`applyWalletPrice()`: `tax_type = none`, taxes 0; `Invoice::withoutTax()` prints it as
  "Invoice" with Subtotal / Total / Paid from wallet); one paid through a gateway or bank keeps its GST lines. Applies to checkout, invoice page, Pay all, staff orders and MCP; never compare a wallet balance with `invoice.total`.
- **Hosting needs a primary domain, and is Active only with an account (owner 2026-12-25):** hosting plans (`Service::groupNeedsDomain()`) cannot be ordered without a domain (checkout and staff orders,
  no two plans on one domain). After payment they stay `pending` until `Provisioner` has created the control panel account (built = server_id AND username) or staff press Mark active;
  the term (`next_due_at`) starts then. The login card shows the nameservers of that server (`Service::panelNameservers()`).
- **Indian address (owner 2026-12-25):** State, then a city list of that state (or own text), then PIN; the PIN must belong to the state (`IndianAddress::pinError()`, data in `config/india.php`), phones via `PhoneNumber`.
- **Purchase mails (owner 2026-12-25):** `PaymentReceipt` on every paid invoice (`SendPaymentReceipt`, not for Pay all wrappers, zero totals or WHMCS-owned invoices), `DomainPurchased` when a domain becomes active,
  `HostingReady` when the account exists (never the password). `App\Mail\Concerns\HasTitle` sets the headline; in a mail text `Item | amount` lines become an items table.
- **Cancel order (owner 2026-12-25):** `OrderManager::cancel()` cancels the order **and its live services** (client sees Cancelled, no renewals); the dialog asks what happens on the server: suspend (default, files kept),
  delete (`services.manage`) or leave. Registered domains stay unless ticked; paid invoices stay paid; live items of an open WHMCS are cancelled in WHMCS. Set back to pending unsuspends them. The same for hosting, VPS, email and domains, both ways: cancelling the last live item cancels the order (`Order::closeIfDead()`).
- **Set-up right after payment (owner 2026-12-25):** `ProvisionRightAfterPayment` creates the cPanel / DirectAdmin account in the paying request, after the page is sent; the queued `ProvisionPaidInvoice` is the second try
  (`Provisioner::create()` holds a lock per service). The payment itself activates no service (`BillingService::apply()`).
- **Primary domain check (owner 2026-12-25):** only `App\Services\Domains\PrimaryDomain` (checkout + staff orders): no subdomain, IP, bare ending or our own domain, not in another client's account, and not on our hosting already (our records, then `ServerDriver::domainOwner()` on every active server, which also finds addon domains; a silent server never blocks): "already added in our hosting. Please contact our support team, or use a different main domain name." An unregistered name is allowed (owner: clients build first, buy later).
- **Mail greetings** are `Dear {name},` only, never the company name.
- **Free domain of a yearly plan (owner 2027-01-01):** only `App\Services\Cart\FreeDomains` makes a domain free (cart, checkout, staff orders). Web hosting with `hosting_plans.free_domain`, paid for 12 months in the same order: one new registration with exactly that ending, first year only; never a transfer, a renewal, another ending or a VPS, **never with a WordPress plan**, and not when a promo code makes the plan free. The cart and checkout ask the client to add it; skipping is allowed. Later through sales: staff order with price override 0, tied to the plan by `invoice_items.meta.free_service` (once per plan, admin service page > Free domain). Plan cards say it through `<x-product.free-domain>`, which follows the cycle toggle (12 months: free for the first year; other periods: only with the yearly plan): never write a free domain in a tagline or a feature line. `FreeDomainTest`.
- **A registered domain is never ordered again (owner 2026-12-31, "remember this perfectly"):** only `App\Services\Domains\DomainOrderRule` decides, asked by cart, checkout, staff orders and "set back to pending"; any new way to order a domain must ask it too. Held or on order with us (`Domain::held()`: any account, unpaid orders and the grace period included) = no registration and no transfer. Registered elsewhere = transfer only. No clear answer from the registry = a client cannot register it. The checkout never trusts a remembered "available" and also looks for live nameservers; `BillingService::placeOrder()` holds a lock per name.
  A 404 of rdap.org is not "free": extensions without an RDAP server (`ambition.domains.whois`: .io .me .co .us .it) are asked by WHOIS (port 43); a new extension with neither needs an entry there or a registrar API. `DomainOrderRuleTest`.
- **Extension not sold:** the domain search says to contact the sales team, with the Sales WhatsApp button. **Contact form** mails go to the support address only (owner 2026-12-31).
- **Refunds never reduce sales (owner 2026-12-31):** reports and dashboard show Total sales (`SalesReport::SOLD`: paid, partly and fully refunded invoices, in full) and Total refund (`SalesReport::refunds()`, by the day of the refund) side by side; never subtract one from the other.
- **TLD price list (owner 2026-12-31):** ambitionhost.in/pricings is the right one for register, renewal and transfer (40 extensions, all equal here); the WHMCS cart list is not.
- **Order numbers (owner 2026-12-25):** only `App\Support\OrderNumber::take()`: short and in sequence from Settings > Order number (`1001` or `AH-1001`); older orders keep theirs.
- **Copy buttons:** always `<x-copy :value>` (value + icon) or `<x-copy-button :value>`; `copyText()` in `ui.js` falls back when the browser has no clipboard API, and the icon turns into a tick.
- **Clock times** people read are shown in IST: `->timezone('Asia/Kolkata')->format('… H:i')` (the app clock and the database stay UTC).
- **Account passwords** everywhere: `App\Support\PasswordRules::account()` (owner 2026-12-25, confirmed for everywhere a password is created: Alphabet, Number, Special character, Minimum 12 characters), also for the hosting panel password, always with `<x-password-checklist for="field-id">` beside the box. `x-ui.input type="password"` adds the show / hide eye (`x-password-reveal`) by itself.
- **Sign-up** is short: account type (personal / business + company + GSTIN or VAT/tax ID), name, email, phone with country code
  (`config/dial_codes.php`), password (`PasswordRules`). The address is asked at checkout. A 6-digit email code
  (`EmailCode`: hashed, 15 min, 5 tries, resend once a minute) must be entered before checkout (`email.code` middleware).
  Staff never need it, and admins can switch it off at `/{admin}/settings#email-code` (`App\Support\EmailVerification`, keep off until SMTP works).
- **Emails have no links (owner, 2026-12-12):** never put a URL, `route()` or `url()` in a mail view or template; say where to go in
  words ("log in to your client area and open Invoices"). `FormatOutgoingEmail` (MessageSending) strips any web address and builds the
  branded HTML part from the text with `App\Support\MailHtml` (a line that is only a code = copy-friendly code box, `Label: value`
  lines = details table, `- ` lines = list, `--` / "Regards,\nBrand" = signature). So write mails as plain text in that shape.
  Password reset is a 6-digit code (`OneTimeCode` `password_reset`), not a link. `EmailFormatTest` guards this.
- **Welcome email:** `WelcomeEmail::send()` once per client (`users.welcome_sent_at`), after the sign-up email code (or at sign-up when
  the code is off), text from the admin template `welcome_client` (off there = not sent).
- **Outgoing email (SMTP, owner 2026-12-12):** set by an admin at `/{admin}/settings#smtp` (`MailSettings`, site_settings, password
  encrypted + write-only, applied at boot after the brand); it overrides the .env `MAIL_*` while switched on. Every mail (password reset,
  codes, invoices, tickets, alerts) uses it. "Send test email" shows the server's error with a plain hint (password masked).
- **Login email & two-step (owner, 2026-12-12):** clients never change their own login email (only staff, `admin.clients.email`, audited
  with old/new + reason). Clients' two-step = a 6-digit code emailed at every login (`OneTimeCode` purpose `login`, toggle at
  `/dashboard/security`, staff can switch it at `admin.clients.two-factor`); authenticator apps are for staff.
- **Transaction IDs:** every money movement is listed at `/{admin}/transactions` (payments + wallet). A UTR / reference is used once:
  check `TransactionIds::usedBy()` before recording any new manual payment or top-up.
- **Transfers (AmbitionHost to AmbitionHost only, never to another registrar):** a service/domain moves to another *registered* client
  account only via `ServiceTransfers`. The page checks the email live (`dashboard.transfers.lookup`: no account = refused), we email the
  **recipient** a 6-digit code (`OneTimeCode` purpose `transfer_in`), the owner enters it and `sendConfirmed()` moves it at once (owner,
  2026-12-12; older pending requests are still accepted/declined by the recipient). Unpaid invoice / open transfer blocks it; past invoices
  stay with the old owner. Another billing currency: the client sends it to staff (billing ticket), the recipient's code puts it in
  `awaiting_admin`, staff set currency + renewal price and
  complete it at `/admin/transfers/{id}` (`approve()` / `reject()`).
  Several at once (owner 2026-12-19): the page ticks `items[]` (Select all), one code to the recipient covers all of them, each still becomes its own `service_transfers` row; an item that cannot go is named and nothing is sent. `service_transfers` rows are a permanent log: never delete them. Staff view: `/admin/transfers` + the client page Transfers tab.
- An unpaid WHMCS invoice displays its WHMCS id (`displayNumber()`), ours "Proforma P-…". Other admin panels (SaluteHost…) = `App\Support\OtherDashboards`, only at Settings > Other dashboards (Open = new tab, no login stored; not in the top bar).
- **Log in as client (owner 2026-12-19, like WHMCS):** admin client page > "Log in as client" (`admin.clients.login-as`, permission `clients.login_as`, open `client` accounts only) signs staff in as the client (`App\Support\Impersonation`, staff id in the session, audited `client.login_as` / `client.login_as_ended`, every audit line meanwhile carries `by_staff`). An amber bar (`partials/impersonation-bar`) offers Back to admin (`impersonation.stop`; Logout does the same). The email-code gate is skipped; `BlockWhileImpersonating::LOCKED` refuses password, support PIN, two-step, AI access, transfers, EPP and service-password changes.
- **Service login details (owner 2026-12-19):** the client service page has "Show login details" (`dashboard.services.panel-login`, POST response only, audited, locked while impersonating): panel URL, username, password with Copy. No "Plan specs" card on a bought service.
- **Long lists are paged (owner 2026-12-21):** never `->get()` a client's services / domains / invoices / tickets for a page: paginate (25, `x-ui.pagination`) and add `x-ui.list-search` once a list can grow (admin client tabs use their own page names + `fragment(tab)`). Every list of the client area always has the search box (owner 2026-12-25), its query only through `App\Support\ClientSearch` (also the account search).
- **Domain years sold (owner 2026-12-21):** prices are per year; each extension sells only the terms ticked at Admin > Domain pricing (`domain_tlds.sale_years`). Pick a registration term only through `PricingService::tldTerm()` (cart, staff orders); transfers are always 1 year.
- **Login captcha (owner 2026-12-28):** Google reCAPTCHA v2 on the client and staff login, sign-up, forgot / reset password and contact form (every new public form gets it too), only through `App\Services\Security\Captcha` + `<x-captcha />` (owner's sample look, 2027-01-02: our face over Google's own 304 x 78 checkbox; never replace or fake the real one). Keys at `/{admin}/settings#captcha` (secret encrypted, write-only; permission `settings.admin_path`); it switches on only after it was solved once there; changed keys switch it off. Google unreachable = login goes on (lock, throttle and two-step still apply). Recovery: `php artisan captcha:off`. App two-step codes: 10 wrong per account = 15 minutes locked. `ForceHttps` sends http pages to https in production when `APP_URL` is https.
- **Speed (owner 2026-12-21):** `CompressResponse` gzips text responses; after a deploy run `php artisan optimize` (not only `optimize:clear`). Keep `php artisan route:cache` passing.
- **Staff invite (owner 2026-12-19):** staff added without a password get `StaffInviteMail` (no link): use "Forgot password?" on the staff login page. Never send Laravel's `ResetPassword` notification (it carries a link and "Laravel").
- **Staff security lives in the admin** (`/{admin}/security`, owner 2026-12-16): staff never get sent to the client area for password / two-step. **Add new client** = `admin.clients.create`.
- **Service product details** (WHMCS edit, `admin.services.details`): plan / server / username / domain / IP / status save the record only; Change package / Change password run on the server only when ticked.
- **Cancel, delete, rename (owner 2026-12-18):** clients cancel through a support ticket; staff press **Cancel service** (`admin.services.cancel`: status cancelled, no server call, audited with reason). Only records that are not live can be deleted (`Service::canBeDeleted()` = not active / suspended, `Domain::canBeDeleted()` = not active; `admin.services.destroy`, `admin.domains.destroy`, audited). Staff can rename a domain on its admin page or via "Change name" on the order (unique, tld re-derived, `mapped_at` cleared, `domain.renamed` audit); its invoice lines (paid or not) and the hosting of the same order follow the new name (`followRename()`), amounts never change.
  **Bulk on domains (owner 2026-12-18):** ticked domains on `/{admin}/domains` and on the order page (`admin.partials.domain-bulk-bar`, both post to `admin.domains.bulk`, `DomainController::BULK_ACTIONS`): Mark active (by hand, keeps its registrar, expiry = still-ahead date or today + paid years; skips active and waiting renewals), Cancel (status only, no registrar call, invoices unchanged, pending task cleared, `domain.cancelled`), Delete (only `canBeDeleted()`, `domain.deleted`), plus lock / unlock / sync / check NS. Skipped names are listed in the flash; the page asks before Mark active / Cancel / Delete.
- **Suspended means suspended on the server (owner 2026-12-30):** the WHMCS import brings only the status. `Provisioner::suspend()` / `unsuspend()` therefore ask the panel (`ServerDriver::suspensions()`) when the status here already says so. `/{admin}/servers/suspended` (`SuspensionController`, `services.manage`) compares one server with our records (opening it changes nothing). Services list: Suspend / Unsuspend for ticked rows or "Select all N found" (needs a search or filter); more than 3 run as `ChangeServiceState` jobs. `SuspensionCheckTest`.
- **Pay what is left (audit 2026-12-30):** gateways, USDT, wallet, Pay all and Mark paid charge `Invoice::balance()`, never `total` (a WHMCS invoice may be partly paid; it keeps its GST also when the rest comes from the wallet). Money for an invoice already paid or cancelled = payment `refund_due`: Telegram, bell, Transactions > To refund, invoice page with "Refund sent" (`admin.invoices.refund-done`). A 100% promo code marks the order paid at once; an order cancelled unpaid gives its code use back (`Order::booted()`). An expired domain stays its owner's until `registrars.renewal_grace_days` is over (`liveDomainExists()`).
- **Closing WHMCS (audit 2026-12-30):** steps in `notes/WHMCS-MIGRATION.md` 9. `WhmcsSync::close()` settles old rows (no overdue mail about old invoices, running Pending orders accepted). A WHMCS suspension for not paying becomes `Provisioner::OVERDUE_REASON` (`meansUnpaid()`), abuse stays. Open WHMCS "pay all" / "add funds" invoices are left out; a paid pay-all is `mass_pay` (no second sale). When imported rows must be read again raise `WhmcsImporter::VERSION`: the next sync reads all once. Old `/user/...` addresses: `ambition.old_client_pages`. `WhmcsClosingTest`.
- **Staff accounts and sessions (audit 2026-12-30):** who may change a staff account: only `App\Support\StaffAccess`. A new password or a closed account ends the other sessions at their next request (`Middleware\AuthenticateSession`); while impersonating, the staff member's own account is checked. Transaction IDs are compared without spaces, dashes and case (`TransactionIds::key()`).
- **Servers (owner 2026-12-16):** inactive servers with no live account / product are deleted from `/{admin}/servers` (`destroyInactive`); the WHMCS import brings only servers with Active/Suspended accounts.
- **Domain mapping:** the chosen registrar account's API details are edited + tested on the map page (`admin.domains.mapping.account-update`). Admin bell alerts can be dismissed (localStorage, back when the count changes).
- **Emails (owner 2026-12-16):** only `ambition.contact.support_email` (support@ambitionhost.com, also on invoices) and `sales_email` (sales@ambitionhost.com). No billing / abuse address, and never ambitionhost.in in page text (owner 2026-12-22, `ContactEmailsTest`).
- **Super Intelligence (owner 2026-12-31):** header item next to Email, coming soon page `/super-intelligence` (`resources/js/horizon.js` loads only there). Promise nothing about the product until the owner says what it is. The primary nav is inline from `xl`, on its own row from `md`.
- **Windows RDP and Residential VPS (owner 2027-01-01):** `/windows-rdp` (group `rdp`) and `/residential-vps` (group `residential`): three sizes each, the owner's prices and configuration, never changed without asking; storage, bandwidth and delivery time were not given, so no page states them. **Never sold in our cart (owner 2027-01-01):** `x-add-to-cart` prints "Order on WhatsApp" (plan + period in the message), the client pays there and sends the screenshot; `Cart::soldByTeam()` refuses them in the cart, no online upgrade, **no online renewal** (`Service::renewsThroughTeam()`: the client asks sales or support on WhatsApp or by ticket; staff record it at the service page, `admin.services.renew-paid`). Staff then add the client if needed, place the order with "Payment received" (transaction ID), and enter the login details (sales, support or managed team: `Service::loginMayBeSetBy()`). Always built by hand (`Service::HAND_BUILT_GROUPS`: no automatic set-up, no cPanel management plan, no "Instant setup" line). Staff hand over the login at the service page: SSH or Remote Desktop (`provider_data.vps.protocol`, an RDP plan is always Windows). A Remote Desktop server (`usesRemoteDesktop()`) shows computer address + how to connect and never the SSH control panel (`hasShellControl()`). Both pages keep the "What it does, and what it does not" lists (`x-product.fits`) and the no-abuse lines. The RDP page offers Linux on request: form `#linux` (`rdp.linux`, saved as an enquiry, mailed to the support address, captcha + honeypot). `WindowsRdpAndResidentialVpsTest`.
- **Sales and support staff place and accept orders (owner 2027-01-01):** permissions `orders.create` + `orders.accept` (Sales and Support roles): Add new order for any client and every product at catalogue prices, add new clients, and Accept with how it was paid (`Payment::RECEIVED_BY`, WhatsApp first), the transaction ID (used once) and what was received: price only (normal invoice without GST, like the wallet) or price + GST (`OrderManager::recordPayment()`). Not paid = the order stays pending. With GST, staff can type the client's GSTIN when the account has none (`OrderManager::addGstin()`, never replaces one): that payment gives a GST invoice, without a GSTIN a normal one. Sales and support also add money to a wallet (`wallet.topup`, transaction ID needed). Price override and cancel stay with `orders.manage`, the login details with `services.manage`, except Windows RDP / Residential VPS (above). Every new product must work in the staff order page.
- **AI Agent VPS (owner 2026-12-18):** page at `/ai-vps` (`hosting.agent`; live `/agent-hosting` 301s). Its "Get {plan}" buttons open the same plan size on DeveloperJet (`App\Support\SetupLinks`, `ambition.setup_links.agent.get_on_partner`), never our cart.
- **Help docs (owner 2026-12-18):** client guides at `/docs` + `/docs/{slug}` (`DocsController`), all copy in `config/docs.php` (categories + articles of h / p / ul / steps / note / warn blocks, `:brand` placeholder, `links` = route names). Keep every step true to the real buttons and rules; footer Company > Help docs. No links in emails still applies.
- **Client MCP for AI assistants (owner 2026-12-18):** `POST /mcp` (JSON-RPC, `routes/mcp.php` on the stateless api group, no package: `App\Services\Mcp\{McpServer,ClientTools}`). **One client only:** every tool queries the client's own relations (`$user->services()`...), never passwords / EPP / support PIN / tokens; password-like lines in tickets are masked. Tool levels: `read` always; `manage` (nameservers, DNS add / edit, renewal invoices, open / reply ticket, VPS start / stop / reboot) while the admin keeps **Allow actions** on (`Mcp::actionsEnabled()`, default on); `payments` (pay an invoice in full from the wallet, `confirm: true`) and `details` (billing details, never the email) only when the client ticked them on the OAuth consent screen or the personal-token form (`mcp_tokens.scopes`, `Mcp::SCOPES`). **Never (`Mcp::NEVER`): auth (EPP) codes, delete, cancel, passwords** (no such tool may ever exist; `McpActionsTest` checks tool names). Changes reuse the client-area rules, are audited `mcp.{tool}` with the app name, limited to 30 / hour per connection and 5 wallet payments / hour per client. Auth = Bearer token in the header only (`AuthenticateMcp`: SHA-256 hashed `mcp_tokens`, staff and closed accounts refused, foreign Origin 403). Personal tokens at `/dashboard/ai-access` (shown once in the POST response); OAuth 2.1 for Claude / ChatGPT (`McpOAuthController`: RFC 9728/8414 metadata, RFC 7591 registration of public clients, PKCE S256 only, consent kept in the session, 5-min one-use codes carrying the ticked scopes, 1 h access + rotating 30-day refresh). Emergency switch, Allow actions and Disconnect all at `/{admin}/settings#mcp` (`App\Support\Mcp`, default off). **Public pages:** `/mcp-server` (`mcp.page`) + one guide per AI app `/mcp-server/{slug}` (routes `mcp.guide.{slug}`, in the sitemap; copy in `config/mcp_guides.php`, `McpPageController`, FAQPage / HowTo JSON-LD, `keywords` meta); footer Company > AI assistants (MCP); a browser GET on `/mcp` redirects there. A new tool must stay scoped to the client, get a level, and a `McpTest` / `McpActionsTest` case.
- **Client log (owner 2026-12-28, like WHMCS):** `admin.clients.log` (button Log on the client page, `clients.view`) and `admin.activity` (`/{admin}/client-log`, all clients, `audit.view`), read by `App\Services\Audit\ActivityLog` from `email_logs`, ticket messages, invoices, wallet, orders and `audit_logs.client_id` (set by `Audit::log()` from the subject). `ClientChangeObserver` records old and new value of client details, services and domains (`ClientChangeObserver::$via = 'WHMCS'` during the import); a new field worth logging goes in its `FIELDS`, never a secret. Reminder mails = `ActivityLog::REMINDERS`.
- **GST computation for CA (owner 2027-01-02):** `/{admin}/reports/gst` (`invoices.manage`) and `php artisan gst:check {month}`, only through `App\Services\Reports\GstSheet`: sales invoices paid in the month with GST on them, also those entered without a transaction ID (the owner's own sheet has them; listed apart, a tick box leaves them out), refunded ones stay with a note. Bill value = subtotal + GST (never the total after WHMCS credit). Payment date: a WHMCS payment keeps the WHMCS date as stored, ours is read in IST. Local = our own state (CGST + SGST), else Central (IGST). The .xlsx copies the owner's sheet, nothing added. `GstSheetTest`.
- **SaluteHost reports** (`/{admin}/salutehost`, Administrators only): read-only `salutehost` connection (`SaluteHostSource`, login on the page, write-only password, sessions forced READ ONLY) + `SaluteHostReport` (SELECT only). Never write to SaluteHost from this app.
- Invoice lines are printed with `$invoice->billedItems()` + `$item->publicDescription()` (web addresses are staff-only: Payment proofs page); payments with `$payment->methodLabel()` / `reference()`.
- **Night audit rules (2026-12-31):** error text of a failed connection is saved only through `App\Support\ErrorText::of()` (registrars and panels take keys in the address). A VPS build the panel did not confirm is never started again by itself (`Provisioner::VPS_UNSURE`; staff look, then link or Retry). A paid plan change that no driver can do leaves a note and an alert (`PLAN_BY_HAND`), cleared by saving Product details. Upgrades and downgrades of a server stay in its location. Turning on DNS for a domain takes over the records of a zone that already exists, and WHM zones are changed record by record. A registrar that refuses only the nameservers after the purchase throws `NameserversNotSet`: the domain is bought, the rest is a manual task. A domain that changes account drops its open EPP and nameserver requests (model event). A mapped domain keeps its registrar account during the WHMCS sync. Questions still open for the owner: `notes/OPEN-QUESTIONS.md`. Tests: `tests/Feature/Audit`.
- Money in invoices/dashboard renders with `<x-money :amount :currency />` (2 decimals); status with `<x-status :status />`.

- **GST invoice or normal invoice (owner 2026-12-30, common rule for all our websites):** the billing address decides, only through `Invoice::isGst()` / `seller()` / `taxLines()`. GSTIN given = GST invoice from the registered company (name, address, GSTIN from Settings > Brand), no GSTIN = normal invoice in the brand's name with the second address. Both show **one line "18.00% GST", never CGST / SGST / IGST**, everywhere (`TaxCalculator::lines()`; the split is only stored and in the admin export). A GST invoice and its number exist only after a successful payment (before: proforma). A GSTIN added before the payment counts (`BillingService::refreshGstin()`). Paid from the wallet = normal invoice. The company details are **never in git and never on a public page** (`InvoiceKindTest`); set with `php artisan invoice:setup` or in Settings.
- **Invoice layout and number (owner 2026-12-30):** **strictly** like the owner's WHMCS sample, nothing added without asking (no "Tax invoice", Taxable value, Place of supply, Reverse charge, order or client number): site logo, PAID / UNPAID ribbon, seller right, grey number box (Invoice #, dates), Invoiced To, Sub Total / 18.00% GST / Credit / Total, Transactions, Balance, one page (`invoices/document` and `InvoicePdf`, keep both alike). Numbers only from `InvoiceNumber`: one plain series starting in the next free lakh above WHMCS (e.g. 200001), editable at Settings > Invoice number, one paid invoice at its admin page (`admin.invoices.number`, audited). WHMCS invoices keep their number, date and amounts.
- **Invoice lines (owner 2026-12-30):** worded and dated like WHMCS: `Domain Renewal - name.in - 1 Year/s (20/12/2026 - 19/12/2027)`, `Plan - domain (from - until)`; the period comes from `InvoiceItem::period()` through `publicDescription()` (never print `description` alone); lines typed by staff are printed as typed.
- **Edit invoice (owner 2026-12-30):** `InvoiceEditor` (`admin.invoices.update`): unpaid = descriptions, amounts (GST and total worked out again), due date; paid = descriptions only, never amounts; WHMCS, wallet and combined invoices not at all. `invoices.notes` prints on normal invoices, never on a GST invoice. A changed domain or plan on a service opens a popup that puts it on its invoices (`InvoiceEditor::offer()`, `admin.invoices.lines`).
- **Plan made Automatic later (owner 2026-12-30):** `App\Services\Provisioning\PaidSetups`: saving a plan as Automatic builds its waiting **paid** orders at once, `services:provision-paid` looks every minute (cPanel / DirectAdmin / VPS). Never unpaid, cancelled, WHMCS or hand-made ones; a failed one waits for Retry or the next save of the plan.
- **Folder names (2026-12-30):** no folder in the project root may have the name of a public page (`docs/` broke `/docs` on the server, where the document root is the project folder): project papers live in `notes/`. `.well-known/oauth-*` must reach the app (root `.htaccess`); check both files on a real Apache after a change.
- **Cookie bar (owner 2026-12-30, on all our websites):** `<x-cookie-bar />` in `layouts/app`: a small bar at the bottom edge with exactly two small buttons, Reject all cookies and Accept all cookies; never a big box or a third button. The choice is `ah_consent`; optional scripts may only run when `cookieConsent() === 'accept'` (`ui.js`).
- **Exchange rates** are typed as "1 USD in INR" at `/admin/pricing/domains#currencies` and stored inverted; they change only by hand.

## 4b. White-label, security and automation rules (Phase 5)

- **Brand is data.** Company name, tagline, logo, support email, WhatsApp, phone, GSTIN, legal name, address and the active
  theme live in `site_settings`, edited at `/admin/settings`. `BrandService::apply()` (boot) overlays them onto `config('ambition.*')`,
  the mail From name and `billing.seller_state`. Views, mails and invoices read `config('ambition.name')` etc.: never type the
  company name, email or GSTIN into a view.
- **Themes (like WHMCS `/templates`):** a theme is `{root}/{slug}/theme.json` (`slug`, `name`, `version`, `author`,
  `description`, `screenshot`, `layouts`) + `views/` holding only the views it changes; `ThemeManager` puts the active
  theme's `views/` in front of `resources/views`. Root: `resources/themes` only (bundled: `default` = the approved light UI in
  `resources/views`, `cloud-pro` starter). **No theme ZIP upload (owner 2026-12-22):** Blade is PHP, so an uploaded theme could run code; a new theme ships in git.
  A theme only overrides Blade views and reads the same data contracts (`PricingService`, `<x-price>`, `<x-add-to-cart>`,
  `config('ambition.*')`); it never touches controllers, billing or provisioning. Backend services never render views.
  Keep overridable seams small: page sections that themes may restyle become components (e.g. `components/home/hero`).
  `/admin/themes` (admin role): gallery, staff-only live preview `?preview_theme=slug` (`ApplyTheme` middleware, session,
  `?preview_theme=off`), 1-click activate. `/admin` always renders with
  the default theme; recovery from the shell: `php artisan theme:use default`. Every theme must keep the light theme rules
  (`LightThemeTest` scans `resources/themes` too) and render every public page (`ThemeTest`).
- **First-visit currency:** cookie > session > visitor country (`CountryResolver`: CF-IPCountry and other CDN headers, then
  the visitor IP via `GEOIP_LOOKUP_URL`, blank = free api.country.is, `off` disables; plain cPanel servers have no CDN header) mapped through `billing.currency_by_country` > default.
- **Admin URL + staff login:** the admin area lives under `config('admin.path')` (default `admin`, env `ADMIN_PATH`, changed by an
  admin at `/{path}/settings` > Admin URL, saved as `site_settings.admin_path`; reserved first segments of public routes are refused;
  cached routes are rebuilt). Staff sign in at `route('admin.login')` (`/{path}/login`, clients get the generic error); guests of the
  admin area are sent there (`redirectGuestsTo`). Never hardcode `/admin` or `is('admin/*')`: use the route names / `config('admin.path')`.
  A custom path is never listed in robots.txt. First admin: `php artisan admin:user`.
- **Roles (WHMCS Administrator Roles):** `users.role` = client | support | billing | admin | staff (custom role), plus
  `users.staff_role_id` → `staff_roles` (permissions JSON). 33 permissions in `config/permissions.php`; system roles Administrator,
  Billing, Support, Sales, Domain team, Managed services team; custom roles at `/admin/staff/roles`, staff at `/admin/staff`.
  `EnsureStaff` checks the route name against `permissions.routes` (wildcards; **every new admin route needs an entry**), else
  falls back to the old `staff:billing` / `staff:admin` strings. Check with `$user->hasPermission()` or `@can('domains.manage')`.
  Clients and disabled staff get 404, missing permission 403, admins pass all; the last Administrator cannot be removed. Only an Administrator gives / takes the Administrator role or changes an Administrator; nobody changes their own role (owner 2026-12-22).
  Staff need 2FA when `ADMIN_REQUIRE_2FA`. First admin: `php artisan admin:user`.
- **Passwords:** the `legacy-eloquent` provider accepts WHMCS hashes in `users.legacy_password` once, then rehashes to bcrypt.
  2FA is TOTP (`Totp`, `TwoFactor`) with hashed recovery codes.
- **Secrets:** server and registrar credentials are `encrypted` casts, write-only in forms (blank = keep), never echoed,
  and redacted by `Audit::log()`. Record every staff/security/provisioning action with `Audit::log($action, $subject, $meta)`.
- **Throttles carry a route prefix:** `throttle:N,M,route.name` (a plain `throttle:N,M` shares one counter per user across routes).
- **Automation:** provisioning goes through `Provisioner` (server drivers implement `ServerDriver`), registrar work through
  `DomainOperations` (drivers implement `RegistrarDriver`, DNS via `ManagesDns`). Both return a result and record the error on the
  record instead of throwing at the client. A plan is automated only when `server_module` + `server_package` are set.
  `server_module = vps` builds a VM through `VpsManager::provision()` (node by plan location + capacity). `hosting_plans.server_id` pins a
  plan to one WHM / DirectAdmin server (owner 2026-12-14). Clients change their panel password via `Provisioner::changePassword()`.
- **Domain policy (owner, 2026-12-09, 2026-12-14):** buying (register / transfer / renew) is **manual** by default: paid domains keep
  `pending_action` until staff press Mark active / Mark renewed (or "Register / Renew now at {registrar}", `purchaseNow()`) in the admin.
  Per extension an admin can switch buying to Automatic and pick its registrar at `/{admin}/registrars#buying` (`domain_tlds.auto_purchase`
  + `registrar_id`; bought when staff accept the order); transfers always stay manual. Client renewals go through `dashboard.domains.renew.form` and `Domain::renewal()`
  (grace `registrars.renewal_grace_days`, cap `registrars.max_years`).
  **Domain mapping** (owner 2026-12-15, `/{admin}/domains/mapping`): staff link a domain to its client + registrar API account (many accounts per registrar: `registrars.module` is not unique, `Registrar::accountLabel()`, `primaryFor()` = the one the Registrars page edits; accounts can be added on the map page, API tested first); mapped only after the registrar confirms it (`domains.mapped_at`); a mapped active domain takes NS changes from the client. No auto-renew toggle anywhere (renewal invoices still go out; staff renew by hand).
  Nameservers, DNS, lock, EPP and sync are **automatic** through the registrar API. Live NS of every domain: `domains:check-ns` (every 30 min) +
  `NameserverCheck` (ours / waiting / other / none, `domains.ns_status`), shown and filtered at `/{admin}/domains`. **BigRock** (`'manual' => true`) is the only
  registrar where NS/DNS are also done by hand (a `manual_task` is raised). Registrar modules are listed in `config/registrars.php`
  (`class`, `fields`, `docs`, `manual`, `experimental`); a new registrar = one driver class + one config entry + an `Http::fake` test.
- **EPP codes (blueprint):** never shown to a client from the API. Locked for `registrars.epp_lock_days` (60) after purchase; then a
  request = ticket + staff alerts (`EppRequests`); staff fetch the code once in admin. Per-TLD `auto_purchase` is the only automatic
  buying path. **Client nameservers (owner 2026-12-19):** the client domain page always offers Change nameservers (2 to 4) and Check live (`?check=1` runs `NameserverCheck`). A mapped domain (or any domain while `clients_can_change_nameservers` is on) changes at the registrar at once; otherwise, or when the registrar refuses, `DomainOperations::requestNameservers()` keeps it Pending (`domains.ns_requested` + a manual task) until staff apply it, press Task done, or the live check sees exactly those nameservers (`settleNameserverRequest()`). The client domain page has no Renewal card (billing summary + header Renew now) and no Registrar lock card; Get EPP code after the lock opens a ticket.
- **Renewals (WHMCS rule):** WHMCS renewal prices are without GST, 18% comes on top (owner 2026-12-31); bill `services.recurring_amount` / `domains.recurring_amount` (per year), catalogue price only as fallback
  or on downgrade; unpaid invoices are proformas. **Never an automatic renewal invoice, for anything (owner 2026-12-28):** only the client's Renew, or staff by hand (`/{admin}/invoices/create`, `BillingService::staffInvoice()`: renewals + free lines, "Email to client" = `InvoiceMail` with the PDF), raises one
  (`BillingService::renewService()` / `renewDomain()`). Instead `renewals:send-reminders` (10:00 IST, `ExpiryReminders`, log `expiry_reminders`, days in `billing.expiry_reminders`)
  emails clients: domains 15 / 7 / 1 day before, 1 day after (expired), 5 days after (deleted soon); other services 5 / 1 day before, 1 day after. Every such mail says: contact the
  support or sales team to renew. Texts = templates `domain_*` / `service_*`. Page `/{admin}/renewals`: lists, emails sent, on / off, and "also WHMCS clients" (off by default).
  Renew screens, renewal invoices and receipts show `<x-renewal-notice>`: after payment contact support, mandatory. Nothing is suspended or terminated by itself
  (`billing.automation.suspend_unpaid` off); staff do it.
- **Clients:** `client_number` ("Client #N", WHMCS id kept) and a unique 6-digit `support_pin` (hidden, redacted in Audit); search
  clients only through `User::search()`.
- **Fraud check (owner 2026-12-15):** every cart checkout runs `App\Services\Orders\FraudCheck::assess()` before `placeOrder()` (IP country vs
  billing country, temporary email, shared phone, shared IP in 30 days, earlier fraud, brand-new account; points in `config/fraud.php`)
  and stores `orders.risk_score` / `risk_reasons` / `ip_country`. It never blocks: staff see `<x-risk-badge>` in Orders (filter, export),
  a Fraud check card on the order and a line in the Telegram / mail alert. Staff-placed orders are not scored.
- **Win-back offers (owner 2026-12-15):** `/{admin}/clients?usage=none` > Win-back offer makes a `COMEBACK…` percent coupon with
  `promo_codes.audience = no_active_service` (`Promotions::evaluate()` lets only logged-in clients with nothing active use it, once each);
  Export CSV with `offer=` adds the code, validity and a ready message (no links). Needs `coupons.manage`.
- **Order alerts:** every order → Telegram (team chat) + mail to sales (+ domain team when it has a domain) via `OrderAlerts`;
  `orders:remind-pending` repeats on Telegram every N minutes (default 30) while a paid order is not active. Settings in `/admin/settings`.
- **Crons** (`routes/console.php`, record a heartbeat in `cron_runs`): `billing:generate-renewals`, `billing:process-overdue`,
  `domains:sync`, plus `queue:work --stop-when-empty` every minute. Production needs `* * * * * php artisan schedule:run`.
- **Pay all:** `BillingService::massPay()` raises an `invoices.type = mass_pay` invoice of `invoice_payment` items (no GST, never
  an FY number); paying it runs `markPaid` on each original. Revenue, overdue and invoice lists use `Invoice::billable()` (type `tax`).
- **DNS hosting:** only through `DnsManager` (`app/Services/Dns`). A zone lives at a `DnsProvider`: `whm_dns` (WHM / cPanel zone editor
  only: `adddns` / `addzonerecord`, never a cPanel account or addon domain), `vps_bind` (owner 2026-12-14: any small VPS with only its
  root login; SSH via phpseclib `SshShell`, host key remembered in `dns_providers.host_key`, "Set up server" installs BIND, one zone file
  per domain written from our records, `named-checkzone` before it goes live; remote commands are quoted with `SshShell::q()`, never
  `escapeshellarg`), `cloudflare` (API token + account ID) or `powerdns` (API URL + key); credentials are `encrypted`, write-only. Our
  `dns_records` table is the source of truth: every add/edit/delete is validated by `RecordRules` and published with `push()`.
  **Client zone editor opens only when the live nameservers (`NsLookup`) match the expected ones** (owner 2026-12-14); otherwise the page
  shows "Please wait: we are confirming your DNS" and record routes refuse. The first client change creates the zone at the default
  provider. Domains without a zone and with no provider still push to the registrar DNS. Default
  nameservers = `billing.nameservers`, edited at `/admin/dns/providers` (site_settings `nameservers`). Live NS checks go through
  `NsLookup` (faked in tests). Zone editor UI = `components/dns/zone-editor` (+ `record-form`, `nameservers`) for admin and client.
- **Email products (owner, 2026-12-12):** Titan Business Email / Google Workspace are bought from ResellerClub only through `EmailProvisioner` (plan Provisioning `titan` / `gworkspace`, package = ResellerClub plan ID; account at `/{admin}/settings#email-provider`, key encrypted + write-only). After payment it checks the ResellerClub balance, buys, activates and shows the login in the client dashboard; otherwise the service stays pending and the team gets Telegram + mail (`EmailOrderAlerts`). Never tell the client why an order waits (no "funds", no provider name). Mail bought earlier (WHMCS) is linked with "Find at ResellerClub" (`EmailProvisioner::findOrder()`, read-only, by domain); a live imported service is never bought or built again (`Provisioner::create()`). Passwords: encrypted in `services.password`, shown to the client only in the POST response. API paths live in `config/email_providers.php`.
- **VPS control:** only through `VpsManager` (audits every action, returns `[ok, client message]`, technical errors go to the
  audit log). New root/VNC passwords are shown only in the POST response: never stored, flashed or logged. Exception (owner 2026-12-14):
  a VPS built by hand gets its root login from staff at the admin service page (`loginDetails`): encrypted on `services.password`,
  put in a "VPS login details" ticket for the client, never in an email or the audit log; unautomated server plans stay pending
  after payment until then. The order page and the service page show what was ordered (CPU, RAM, storage, bandwidth, location, IP: `Service::serverConfig()`, owner 2026-12-30). Such a server gets an SSH control panel (`/dashboard/servers/{service}`, `ServerTools` over `ServerShellFactory`):
  usage, reboot, password reset, web console (commands never logged) and a force-restart ticket; no start / power off / VNC.
  Dedicated nodes carry a size (`max_cores` / `max_ram_gb` / `max_disk_gb`); `pickNode()` skips a node a plan does not fit. The `simulator` driver
  is refused in production. Features a panel lacks are hidden via `supports()`.
- **Cache arrays, not objects:** `cache.serializable_classes = false`, so an object read back from the cache is
  `__PHP_Incomplete_Class`. Tests serialize the array store too (`tests/TestCase.php`) so this fails in CI, not in production.
- **WHMCS import** is the only code that reads WHMCS: `WhmcsImporter` on the `whmcs` connection, matched on `legacy_whmcs_*`
  (idempotent), chunked, `--dry-run` rolls back. Never call it from the site at runtime. **Live sync** (owner 2026-12-14): `whmcs:sync`
  (scheduler, every minute) re-runs it when on at `/{admin}/migrate-whmcs` and due (`App\Support\WhmcsSync`, or "Sync now"),
  reading only rows changed since the last full pass of each step minus a day (`WhmcsSync::since()`, `WhmcsImporter::changed()`; `--full` reads all), plus domains / services live in WHMCS but missing here (`missingLive()`: WHMCS often changes a status without touching `updated_at`); until staff
  press "WHMCS is closed" there (`WhmcsSync::closed()`), billing crons and mass mail skip rows with a `legacy_whmcs_*` id via
  `WhmcsSync::onlyOurs()`: imported clients get **no email** from this app and WHMCS keeps billing them. Only Active/Suspended services,
  live domains and Paid/Unpaid/Refunded invoices are brought over (rest counted `left_out`); rows already here always follow WHMCS.
  WHMCS orders (every status) come too (`orders.legacy_whmcs_order_id`, linked to their invoice / services / domains, never alerted or
  reminded while WHMCS is open). The WHMCS credit balance is the wallet opening balance (`/admin/wallet` shows it apart, `whmcs:verify --credit`
  explains each from tblcredit). `/admin/servers` refreshes each active panel's counts + nameservers on open (`admin.servers.live`).
  Live sync posts what is new in WHMCS (clients, orders, tickets, client replies; last 2 days only) to the team Telegram (`WhmcsSyncAlerts`);
  `billing:renewals-digest` (09:30 IST) sends today's renewals (invoices, domains, services, client emails) to the team chat.
  A product with no matching plan can "Keep WHMCS name" (inactive `whmcs-*` plan, never sold; owner 2026-12-21); the saved mapping wins over `legacy_whmcs_pid`. The page caches what it reads from WHMCS for 10 minutes (`?fresh=1` re-reads). The source database (read-only MySQL user), the `$cc_encryption_hash` and the product mapping are entered at `/{admin}/migrate-whmcs`
  (`WhmcsSource`, site_settings, password + hash encrypted and write-only, applied at boot), not in `.env` (owner 2026-12-14).

## 5. Zero broken links rule

- Every link in the header mega-menu, footer sitemap and pages must use `route('name')` for a route that exists in
  `routes/web.php` and renders a styled Blade view. Never link to a page "that will exist later": add it to the menu
  in the same commit that creates the route.
- `tests/Feature/RouteAuditTest.php` crawls every internal link from `/`. It must pass before every commit (`php artisan test`).
  It also requires every page in `SeoController::publicRoutes()` (the sitemap list) to be linked somewhere.

## 5a. SEO rules

- Every public page passes `title` and `description` to `@extends('layouts.app', [...])`; private pages pass `'noindex' => true`
  and their route name goes in `SeoController::PRIVATE`. The layout renders canonical, Open Graph, Twitter and Organization JSON-LD.
- Product pages add `<x-product.schema group="..." />` (Product/AggregateOffer priced by `PricingService`) and `<x-product.faq-section>` (FAQPage).
- JSON-LD is printed with `{!! \App\Support\JsonLd::encode($data) !!}` (it adds `@context`), never multi-line `@json()`.
  Never type `'@context'` in a Blade file: Laravel 12.75+ compiles it as a directive even inside an echo (`JsonLdTest` guards this).
- The head partial adds " | Brand" to a title only when the result stays within 60 characters and the title does not already name the brand; keep meta descriptions at 70-160 characters (product pages may set `seo_description`). Help articles `/docs/{slug}` are added to the sitemap from `config('docs.articles')`.
- Page facts must agree everywhere (owner 2026-12-19): refunds (owner 2026-12-29, his text on the refund page word for word; yearly plans of Shared Premium / Unlimited + Cloud only, never monthly): new customers only, issue reported within 30 days of the first purchase, confirmed by us and not resolved within 72 hours; no case for existing customers; **no refund of the hosting once the free domain of the yearly plan is taken (owner 2027-01-01)**; never "30-day money-back guarantee" (`RefundPolicyTest`); VPS, Windows RDP, Residential VPS (owner 2027-01-01), Agency, domains non-refundable; migration is free; support tickets 24/7, Support WhatsApp 9:00 am to 11:59 pm IST, sales Monday to Saturday 9 am to 6 pm IST, reply within 30 minutes in business hours; two WhatsApp numbers only (support / sales, each with its own "Hello … Team," text).
- `/sitemap.xml` and `/robots.txt` are dynamic routes; there is no static `public/robots.txt`. Outside production robots disallows everything.

## 6. Design system: "Daylight & Cobalt" (bright, airy light UI)

Benchmark: Hostinger / Namecheap / SiteGround clarity, but crisper. **There are no dark surfaces anywhere**: no black or
navy full-width bands, no dark cards, no dark mock-ups or terminals. Tokens live in `resources/css/app.css` (`@theme`);
use the token utilities (`bg-cloud`, `text-ink-soft`, `border-line-sky`, …), never raw hex in Blade.
Exception: inside inline `<svg>` illustrations (`components/art/*`) palette hex values are allowed as SVG `fill`/`stroke`,
and none may be darker than cobalt (relative luminance < 0.08 fails `LightThemeTest`).

| Token | Hex | Use |
|---|---|---|
| `paper` | `#FFFFFF` | Page canvas, cards, mock-ups |
| `cloud` | `#F4F7FE` | Soft sky-tinted section (plans, infrastructure, FAQ) |
| `cloud-deep` | `#EEF4FF` | Hero gradient end, tinted panels |
| `sky` | `#DBEAFE` | Footer canvas only (white cards and badges sit on it) |
| `ice` | `#F8FAFC` | Neutral light slate: footer, table heads, hovers |
| `line` | `#E2E8F0` | Neutral hairlines, hero grid lines |
| `line-sky` | `#DBEAFE` | Card and mock-up borders |
| `line-strong` | `#CBD5E1` | Control outlines, idle switches, neutral bars |
| `ink` | `#0F172A` | Headings (17.9:1) |
| `ink-strong` | `#1E293B` | Footer links, emphasised body |
| `ink-soft` | `#475569` | Body text (7.6:1 on white, 6.9:1 on cloud-deep) |
| `cobalt` / `cobalt-hover` / `cobalt-tint` | `#2563EB` / `#1D4ED8` / `#EFF6FF` | Primary CTA, links, active toggles, focus ring; tint for icon chips |
| `indigo` / `indigo-hover` / `indigo-tint` | `#4F46E5` / `#4338CA` / `#EEF2FF` | Gradient partner on CTAs, active tabs, search-bar focus |
| `violet` / `violet-tint` | `#7C3AED` / `#F5F3FF` | Illustration accent only |
| `emerald` | `#059669` | Savings/trust icons and borders, "Most popular" card border |
| `emerald-strong` | `#047857` | Small emerald text, solid "Most popular"/offer badge with white text |
| `emerald-bright` / `emerald-tint` | `#10B981` / `#ECFDF5` | Status dots, chart fills / success pill background |
| `amber` / `amber-strong` / `amber-tint` | `#F59E0B` / `#B45309` / `#FFFBEB` | Warning dot / warning text / warning pill background |
| `danger` / `danger-tint` | `#B91C1C` / `#FEF2F2` | Errors, outage |

- **Hero:** `<section class="hero-light …">` + `<div class="hero-grid …">` (white → ice-blue radial light, faint `line` grid).
  Headings `ink`, body `ink-soft`. `x-page-hero` already does this.
- **Section rhythm:** alternate `bg-paper` and `bg-cloud` (with `border-line-sky` hairlines). The only saturated band is the
  final CTA (`bg-linear-to-r from-cobalt to-indigo`, white text). Footer is `bg-sky` (#DBEAFE, clear light blue) with a `line-sky` top border, a 4px cobalt→indigo→violet accent hairline (decoration, never behind text),
  a help strip of three white cards (sales / support / email, tinted icon chips), icon-chip column headings and `ink-strong` links.
- **Cards & mock-ups:** `.card` (white, `line-sky` border, `--shadow-card` = `0 20px 40px -15px rgb(37 99 235 / .12)`),
  `.mock` / `.mock-bar` / `.mock-tile` for dashboard previews (`--shadow-mock`). Glass bezel: `bg-paper/60 backdrop-blur border-line-sky`.
- **Status pills:** `.pill-good`, `.pill-warn`, `.pill-info`, `.pill-bad`, `.pill-muted` (+ `.pill-dot`). Tint background,
  `*-strong` text, bright dot. **Bright shades (`emerald-bright`, `amber`) are never used for text** (too light on white).
- **Contrast rule (WCAG AA):** body ≥ 4.5:1, large text ≥ 3:1, on the actual background. White text only on `cobalt`,
  `indigo`, `emerald-strong` or the CTA gradient. Checked by the Playwright contrast scan described in `PROGRESS.md`.
- **Emerald is reserved** for savings badges (`.badge-save`), status dots (`.status-dot`), "Most popular" and success states.
  Cobalt→indigo is the only CTA colour (`btn-primary` gradient; `btn-outline` and `btn-soft` for secondary actions).
- Surfaces: hairline sky borders + soft blue elevation (`.card`, `--shadow-card`, `--shadow-lift`, `--shadow-mock`). Header is `.glass` (white/80 + backdrop blur).
- Type: **Familjen Grotesk** (display, h1–h4) + **Hanken Grotesk** (body). Monospace only inside real terminal/code samples.
- Icons: **Lucide** only, via `<x-lucide name="server" class="size-5" />`. Icons are vendored into `resources/icons/lucide.php`
  by `npm run icons` (scans quoted names in views + config). Run it after using a new icon name; outside production an unknown
  name throws, so `php artisan test` (RouteAuditTest) catches a missing icon.
- Buttons: `btn-primary` (cobalt→indigo gradient, white text), `btn-outline` (white, `line-strong` border), `btn-soft` (cobalt tint).
- Avoid generic-AI tells: no all-caps eyebrow labels, no fake "01/02/03" numbering, no fade-up on every section.
- **Colour & motion (owner decision 2026-12-12):** the site must feel colourful and alive on a light base, for every page, the
  admin and the client area. Accent colours beyond cobalt: `rose` (#E11D48), `cyan` (#0E7490, `cyan-bright` for gradients/icons only),
  violet, emerald-strong, amber-strong. Building blocks in `app.css`: `.tile` + `style="--tile: var(--color-…)"` (coloured border,
  shadow, hover lift), `.tile-chip` (gradient icon chip, white icon), `.tile-wash` (soft tint), `.feature-tile` (colour cycles by
  list position), `.vps-tile`, `.aurora` (drifting colour glows in heroes: home + `x-page-hero`), `.text-shine` (animated gradient
  headline text), `.ring-spin` (rotating gradient ring: hero domain search, `glow` prop), `.float-y`, `.grad-move` (CTA band, admin
  topbar line), `.portal-glow` (admin/client canvas). Plan cards are `compact` by default with a coloured top strip.
  All motion is ambient and stops under `prefers-reduced-motion`. Text colours still pass AA (never `*-bright` or amber for text).
- Homepage hero is centred: the domain search sits in the middle (results open downward, nothing beside it moves). Copy is
  global, not India-only (clients abroad): servers in India, USA, Canada and Europe. The footer has no giant brand wordmark.
- Illustrative numbers (speed model, mock dashboards, example inboxes) are always labelled "Illustrative" / "Example" on the card.
- Copy: plain, sentence case, user-centred, active verbs ("Get Business", "Add to cart"). Indian context: GST, UPI, RuPay, ₹ first.
- **No phone numbers in page text (owner, 2026-12-12):** WhatsApp contacts are labelled links ("Sales WhatsApp", "Support WhatsApp") built with `App\Support\Phone::whatsapp()`; never print the digits.
- Page copy (product headlines, FAQs, testimonials, status, contact) lives in `config/ambition.php`, never inline.
- **Reviews and ratings must be real.** `ambition.reviews.items` holds only real, permissioned customer quotes (empty = section hidden).
  The rating badge renders only when `AMBITION_RATING_SCORE` + `AMBITION_RATING_URL` point at a real public profile. Never invent either.
- Every page: responsive to 360px, visible keyboard focus, semantic headings, `aria` where needed.

## 7. Code map

```
config/ambition.php               brand, trust signals, contact, domain-availability driver
config/ambition_pricing.php       pricing SEED + FALLBACK (currencies, groups, plans, TLDs)
app/Enums/BillingCycle.php        monthly…triennially, months(), label()
app/Models/{Currency,HostingPlan,HostingPlanPrice,DomainTld,DomainTldPrice}.php
app/Services/Pricing/PricingService.php   single read path (quote, amounts, tlds, format, clientConfig)
app/Services/Pricing/CatalogCompiler.php  DB → normalised catalogue, config fallback, currency auto-convert
app/Services/Domains/DomainAvailability.php  availability: source from DomainSearchSettings (Admin > Settings > Domain search: RDAP via IANA bootstrap, registrar ChecksAvailability, WhoisXML, custom JSON; RDAP fallback)
app/Services/Cart/Cart.php        session cart (stores choices, prices recalculated)
app/Http/Middleware/ResolveCurrency.php
resources/js/currency.js          currency + billing-cycle engine
app/Http/Controllers/ContactController.php  /contact form → Inquiry model (+ InquiryReceived mail, honeypot, throttle)
app/Http/Controllers/SeoController.php      sitemap.xml, robots.txt, publicRoutes() (also used by RouteAuditTest)
app/Http/Controllers/Auth/LoginController.php  client-area login/logout
resources/js/{currency,menu,domain-search}.js  currency+cycle engine, mega-menu/drawer, live RDAP search
resources/js/ui.js                progressive enhancement: specs drawers, tabs, speed model, TLD ticker, cache purge, play demos
resources/views/components/*      price, tld-price, currency-switcher, cycle-toggle, add-to-cart, tax-note, pricing-boot,
                                  plan-card (with "See full server specs" drawer from plan `resources`), domain-search, faq,
                                  page-hero (optional aside), payment-badges, status-indicator, logo, icon/*, lucide,
                                  tld-ticker, rating-badge, reviews
resources/views/components/art/*  light SVG/HTML illustrations: server-rack, network-topology, iops-chart, speed-visualizer,
                                  panel-showcase (tabs), lscache-panel, inbox, datacenter
tests/Feature/LightThemeTest.php  guards the light theme (no retired dark tokens, no near-black SVG colours)
app/Support/Icons.php + resources/icons/lucide.php   vendored Lucide icons (`npm run icons`, scripts/build-icons.mjs)
resources/views/layouts/app.blade.php       master layout: glass mega-menu header + enterprise footer
resources/views/layouts/document.blade.php  long-form text pages (legal, about)
resources/views/home.blade.php    homepage
resources/views/hosting/{shared,wordpress,vps}.blade.php   dedicated product pages
resources/views/products/{email,ssl}.blade.php  email + SSL product pages; AI Hosting page retired 2026-12-12 (/ai-hosting 301 → hosting.agent)
resources/views/components/product/*        hero-cta, plans, compare, architecture, steps, faq-section, schema, why-us (config ambition.why_us.{hosting,domains,vps,managed,email}),
                                  use-cases (ambition.products.{key}.use_cases), cross-sell (other groups / domains / transfer with live from-prices)
                                  (product page building blocks; free migration = steps with ambition.migration; domains page: ambition.domain_guide + domain_faq)
resources/views/pages/{domains,domain-transfer,contact,about,status}.blade.php

# Phase 4: client billing (no WHMCS)
config/billing.php                GST rate, seller state, SAC, LUT ARN, invoice prefix, gateways (preferred, test_mode), GST state codes
config/countries.php              ISO country list for billing addresses
app/Models/{Order,Service,Domain,Invoice,InvoiceItem,Payment,Ticket,TicketMessage}.php   (+ User billing fields, billingSnapshot())
app/Services/Billing/TaxCalculator.php    place of supply → intra (CGST+SGST) / inter (IGST) / export (0%, USD)
app/Services/Billing/BillingService.php   placeOrder, markPaid (idempotent, FY invoice numbers), renew, prorated upgrade
app/Services/Payments/{PaymentGateway,RazorpayGateway,StripeGateway,TestGateway,GatewayManager}.php
app/Services/Support/TicketService.php    open/reply tickets, emails the support desk (TicketUpdated)
app/Events/InvoicePaid.php        provisioning hook (fired once per paid invoice)
app/Http/Requests/{BillingDetails,Register,Account}Request.php + app/Rules/Gstin.php (checksum + state)
app/Http/Controllers/{CheckoutController,WebhookController}.php, Auth/{Register,PasswordReset}Controller.php
app/Http/Controllers/Client/*     Dashboard, Service, Domain, Invoice (pay + gateway returns), Ticket, Account; Concerns::own() → 404
app/Support/Status.php            status → [label, pill class]; use <x-status :status="..." />
resources/views/layouts/client.blade.php   client portal shell (fixed sidebar, top bar: search, currency, cart, bell, Order new service)
resources/views/{auth,checkout,billing,dashboard}/*   auth pages, checkout steps, gateway pages, client area (all noindex)
resources/views/components/{flash,status,money,checkout-steps}.blade.php, components/form/{field,billing-fields}.blade.php
tests/Feature/Billing/*           checkout + GST, gateways/webhooks, auth, client area (link crawl, ownership, renew/upgrade, domains, tickets)

# Phase 5: white-label, security, automation, admin, WHMCS import
app/Models/SiteSetting.php + app/Services/Brand/{BrandService,ThemeManager}.php   brand + theme engine (cached)
app/Services/Geo/CountryResolver.php      visitor country for the first-visit currency
app/Auth/LegacyAwareUserProvider.php + app/Support/WhmcsPassword.php   WHMCS password hashes (bcrypt, md5:salt, md5)
app/Services/Auth/{Totp,TwoFactor}.php    TOTP 2FA + recovery codes; Client\SecurityController, views auth/two-factor, dashboard/security
app/Http/Middleware/EnsureStaff.php       `staff[:role]` alias; config/admin.php (2FA required, cron staleness, monitored commands)
app/Support/Audit.php + app/Models/AuditLog.php   audit trail (secrets redacted)
app/Models/{Server,Registrar,DnsRecord,TicketAttachment,CronRun,ImportRun}.php
app/Services/Provisioning/{ServerDriver,Provisioner}.php + Drivers/{Cpanel,DirectAdmin}Driver.php
app/Services/Registrars/{RegistrarDriver,ManagesDns,DomainOperations,Contact}.php + Drivers/{Namecheap,ConnectReseller,Cosmotown}Driver.php
app/Listeners/ProvisionPaidInvoice.php    InvoicePaid → provision / register / transfer / unsuspend (queued, after commit)
app/Console/Commands/{GenerateRenewals,ProcessOverdue,SyncDomains,AdminUser,WhmcsImport}.php (+ Concerns/RecordsHeartbeat)
app/Http/Controllers/Admin/*              Dashboard, Pricing, Settings, Server, Registrar, Client, Service, Domain, Invoice, Ticket, Audit, Migrate
resources/views/layouts/admin.blade.php   admin shell (nav filtered by role); views in resources/views/admin/*
resources/views/invoices/document.blade.php   the GST invoice body (shared by client + admin invoice pages)
config/whmcs.php + database `whmcs` connection   importer settings (WHMCS_DB_*, WHMCS_PRODUCT_MAP, departments, registrar map)
app/Services/Whmcs/WhmcsImporter.php + app/Jobs/RunWhmcsImport.php   chunked, idempotent import (CLI + /admin/migrate-whmcs)
tests/Feature/{WhiteLabelTest,Security/*,Automation/*,Admin/*}.php

# Phase 6: client portal, VPS control panel, theme manager
app/Http/Controllers/Client/{Dashboard,Search,Vps,SshKey}Controller.php + app/Services/Client/Notifications.php   KPIs, Pay all, search, bell
app/Services/Email/{ResellerClubSettings,ResellerClubClient,EmailProvisioner}.php + config/email_providers.php + Admin\EmailProviderSettingsController   ResellerClub email (Titan / Google Workspace)
app/Services/Virtualization/{VpsDriverInterface,VpsManager,VpsStatus,VncConsole}.php + Drivers/{Virtualizor,Proxmox,SolusVm,Simulator}Driver.php
app/Models/{VpsNode,SshKey}.php + config/virtualization.php (OS list, status cache, poll interval)   /admin/vps-nodes (encrypted creds)
resources/views/dashboard/vps/{index,show}.blade.php   power, OS reinstall, root password, SSH keys, telemetry, noVNC console
app/Services/Brand/ThemeManager.php + app/Http/Middleware/ApplyTheme.php   themes
app/Http/Controllers/Admin/ThemeController.php + resources/views/admin/themes.blade.php   /admin/themes gallery, preview, activate, ZIP
app/Console/Commands/ThemeUse.php         php artisan theme:use [slug]
resources/themes/{default,cloud-pro}/     bundled themes (theme.json + screenshot.svg; cloud-pro/views overrides hero, page-hero, plan-card)
tests/Feature/{Vps/VpsControlTest,Admin/ThemeTest}.php

# Phase 7: live catalogue, VPS finder, cart + coupons
config/ambition_pricing.php `$live()`      live monthly + yearly prices (ambitionhost.in); `$vpsSeries` = the 53 live VPS plans (Business SSD added 2026-12-19);
                                  groups unlimited, shared (Premium), wordpress, cloud, vps, vps-managed, agent, agency, ai, email, workspace
                                  (reseller, optimised VPS, SSL are retired: seeder deactivates them, URLs 301 to cloud / vps;
                                  agency is sold again since 2026-12-10 at /hosting/agency, linked in the footer; primary nav like the live site:
                                  Domains, Hosting, VPS, AI VPS (hosting.agent), Email; offer utility bar = ambition.offer_bar);
                                  managed_addons + domain_offers (sold via sales, shown on pages)
config/ambition.php live_redirects         live-site *.php paths → route (+anchor), 301 (routes/web.php legacy.live.*)
config/ambition.php server_location, group_icons, cart_trust   cart badge, item icons, trust strip
resources/views/hosting/{unlimited,cloud,managed-vps}.blade.php, products/workspace, pages/{offers,sales}
resources/views/hosting/vps.blade.php (live layout: 4 series from ambition.products.vps.series, USA/India or Standard/Pro
                                  toggles, card carousels of components/product/vps-card; #panel = cPanel & WHM management add-on)
app/Models/PromoCode.php + app/Services/Cart/Promotions.php   coupon rules; Cart::summary() = lines, savings, discount, total
app/Http/Controllers/CartController.php    cart.cycle, cart.promo, cart.promo.remove; Admin\CouponController (/admin/coupons, staff:billing)
resources/views/cart/index.blade.php + components/art/empty-cart   two-column cart; discount = negative `discount` invoice item
tests/Feature/{Billing/CartCouponTest,CatalogueTest}.php

# Wallet + sign-up with email code
app/Models/WalletTransaction.php + app/Services/Billing/WalletService.php   topUp (transaction ID), adjust, payInvoice, canPay
app/Http/Controllers/Client/WalletController.php + dashboard/wallet   balance, ledger, "Add funds on WhatsApp" (AMBITION_SALES_WHATSAPP)
app/Http/Controllers/Admin/WalletController.php + admin/wallet/index   /admin/wallet ledger; POST admin.clients.wallet (staff:billing)
components/wallet-option.blade.php        "Wallet" payment radio on checkout and invoice pages (disabled + "Add funds" when short)
app/Http/Requests/RegisterRequest.php, Auth/EmailVerificationController, Services/Auth/EmailCode, Mail/EmailVerificationCode,
Middleware/EnsureEmailVerified (`email.code`), views auth/{register,verify-email}
tests/Feature/Billing/{WalletTest,AuthTest}.php

# DNS manager
app/Models/DnsProvider.php + migration 2026_12_14 (domains.dns_*, dns_records.proxied/remote_id), config/dns.php (default_ip, max_records)
app/Services/Dns/{DnsDriver,DnsManager,RecordRules,NsLookup,DnsException}.php + Drivers/{Cloudflare,PowerDns}Driver.php
app/Http/Controllers/Admin/{Dns,DnsProvider}Controller.php   /admin/dns (zones, staff:support,billing), /admin/dns/providers (staff:admin)
Client\DomainController storeDns/updateDns/destroyDns/exportDns/enableDns; views admin/dns/*, components/dns/*
tests/Feature/Dns/DnsManagerTest.php
```

## 8. Workflow & handoff rule

- **One branch only: `main`** (owner, 2026-12-12). Commit and push straight to `main`; never create `claude/*` or feature branches; commit with clear messages; run `php artisan test` and `npm run build` before committing. **`public/build` is committed** (owner, 2026-12-12: the cPanel server has no Node), so commit the fresh build with every CSS/JS change.
- Setup from a fresh clone: `composer install && npm install && cp .env.example .env && php artisan key:generate && touch database/database.sqlite && php artisan migrate --seed && npm run build`.
- **After EVERY completed task or prompt, update `notes/FEATURES.md` (the owner's feature list; rebuild its PDF with `notes/build-srs-pdf.mjs`), `notes/HANDOFF.md` and `PROGRESS.md`** with: (a) completed files & routes,
  (b) current architecture notes, (c) the exact next step to execute. Then commit.
