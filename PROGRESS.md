# AmbitionHost.in — Live Progress Tracker

> Updated at the end of every task (see `CLAUDE.md` › Handoff rule). Newest status first.

## Current status

**Phase 4: native client billing and checkout: complete.** WHMCS is no longer needed for anything a client does:
register, log in, reset a password, check out with GST, pay (Razorpay INR / Stripe USD / local test simulator), get a
sequential GST tax invoice, and manage services, domains, invoices and support tickets in `/dashboard`.
62 tests pass on **PHP 8.2 (Docker `php:8.2-cli`) and PHP 8.3** (27 new billing tests), `LightThemeTest` stays green.
Playwright: AA contrast passes and there is no horizontal overflow at 360 / 1280 px on all 18 new pages; the whole
cart → checkout → test payment → tax invoice flow was clicked through in Chromium; the invoice prints cleanly to A4/PDF.

Earlier: bright "Daylight & Cobalt" theme approved by the owner (2026-12-06), keep it; visual overhaul + PHP 8.2 support.

✅ **Pushed to GitHub:** branch `claude/confident-goodall-a38udz` on `ambitionteams/replace_fonted` (Phases 1–4).

### ▶ Exact next step to execute
**Start Phase 5: Admin Pricing Manager + WHMCS importer.** In this order:
1. **Admin auth:** `users.is_admin` (or a separate `admins` guard) + `admin` middleware; `/admin` routes are `noindex`,
   in `SeoController::PRIVATE` and never linked from public pages. Seed the first admin with `php artisan ambition:make-admin`.
2. **`/admin/pricing`:** one table per group editing `hosting_plan_prices` (price / renewal / list / setup per cycle and
   currency), `domain_tld_prices` (register / renew / transfer) and `currencies.exchange_rate`. Saves go through the models
   (they flush the pricing cache). Show the derived per-month figure next to each cycle total.
3. **Admin billing views:** clients, invoices (mark paid offline / bank transfer via `BillingService::markPaid($invoice, 'bank', …)`),
   refunds list (`payments.status = refund_due`), tickets with **staff replies** (`ticket_messages.is_staff = true`, status `answered`, email the client).
4. **`php artisan whmcs:import`** (read a WHMCS DB connection `whmcs` from `.env`): `tblclients` → users (+ "set your password"
   email via `Password::sendResetLink`), `tblhosting` → services, `tbldomains` → domains, `tblinvoices`/`tblinvoiceitems` → invoices,
   `tbltickets`/`tblticketreplies` → tickets. Map WHMCS pid → plan slug in a config map. Fill the `legacy_whmcs_*` columns,
   upsert by them (idempotent), `--dry-run` prints counts. Imported invoices keep their old numbers and `tax_type = 'none'` unless taxed.
5. **Scheduler:** daily `billing:renewals` raising renewal invoices `billing.renewal_notice_days` before `next_due_at` / `expires_at`
   (auto-renew domains only), overdue → `suspended` after a grace period; mail the client.
6. Tests for each step; keep `RouteAuditTest`, `LightThemeTest` and the billing suite green.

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
- [ ] Provisioning (cPanel/WHM, VPS, registrar API) on the `InvoicePaid` event: services and registrations are marked
      active on payment, but nothing creates the account on a server yet (later phase)

### Phase 5: Admin pricing & product manager + WHMCS importer ⏳
- [ ] `/admin/pricing` single table for plan/renewal/list/TLD prices and INR/USD exchange rates
- [ ] Admin product manager; live `/status` fed from monitoring / WHM servers
- [ ] `php artisan whmcs:import` (`tblclients`, `tblhosting`, `tbldomains`, `tblinvoices`, `tbltickets`, `tblproducts` → `legacy_whmcs_pid`), dry-run + idempotent

---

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
| POST/GET | `/dashboard/invoices/{invoice}/pay`, `/razorpay`, `/stripe` (return), `/test-payment` | `invoices.pay`, `invoices.razorpay.callback`, `invoices.stripe.return`, `invoices.test.complete` |
| GET/POST | `/dashboard/tickets`, `/dashboard/tickets/new`, `/dashboard/tickets/{ticket}`, POST `…/reply`, `…/close` | `dashboard.tickets*` |
| GET/PUT | `/dashboard/account`, PUT `/dashboard/account/password` | `dashboard.account`, `.update`, `.password` |
| POST | `/webhooks/razorpay`, `/webhooks/stripe` | `webhooks.razorpay`, `webhooks.stripe` (CSRF-exempt, signed) |

## Content to verify before launch
- All prices/specs in `config/ambition_pricing.php` (placeholders).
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
- `APP_ENV=production` is what opens `robots.txt` to crawlers; set `APP_URL` to `https://ambitionhost.in` so canonical/sitemap URLs are right.

## Changelog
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
