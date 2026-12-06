# AmbitionHost.in — Live Progress Tracker

> Updated at the end of every task (see `CLAUDE.md` › Handoff rule). Newest status first.

## Current status

**Phase 3: complete.** Dedicated product pages, domain transfer, a working contact form and technical SEO are live.
25 tests pass, including the zero-broken-links crawl.

✅ **Pushed to GitHub:** branch `claude/confident-goodall-a38udz` on `ambitionteams/replace_fonted` (Phases 1–3).

### ▶ Exact next step to execute
**Start Phase 4: native checkout and client dashboard.** In this order:
1. **Orders schema:** migrations + models for `orders`, `order_items` (plan/domain, cycle, currency, unit price snapshot,
   encrypted EPP for transfers), `invoices`, `invoice_items`, `payments`. Every amount comes from `PricingService` at checkout time.
2. **Registration + password reset** (`/register`, `/forgot-password`) on the existing `users` table; add `phone`, `company`,
   `gstin`, `country`, `state` (GST place of supply) to users. Link the new pages from the login page and the header.
3. **`/checkout`:** requires login (or inline registration); re-checks domain availability via `DomainAvailability`;
   GST: 18% on INR (CGST+SGST for intra-state, IGST otherwise, from `state`), no GST on USD; shows GSTIN on invoice.
4. **Razorpay** (UPI / RuPay / cards / net banking): server-side order create, Checkout.js, signature verification,
   `/webhooks/razorpay` (CSRF-exempt, idempotent). Keys in `.env` (`RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`).
   A `PaymentGateway` interface so Stripe (USD) drops in later.
5. **`/dashboard`:** My services, Domains, Invoices (GST PDF download), Support tickets (native `tickets` table;
   reuse the `/contact` department list). Replace the empty-state cards.
6. Tests for each step; keep `RouteAuditTest` green (new public pages must be linked in the same commit).

---
---

## Roadmap

### Phase 1: Foundation: pricing DB, PricingService, currency switcher ✅
- [x] `CLAUDE.md` rules, `PROGRESS.md` tracker
- [x] Laravel 13 + Tailwind 4 + Vite; self-hosted fonts (Fontsource)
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

### Phase 4: Native cart, checkout, client dashboard ⏳
- [x] Client login (`/login`, `POST /login`, `POST /logout`) + guarded `/dashboard` shell
- [ ] Registration + password reset (migrated WHMCS clients will need a "set your password" email)
- [ ] `/cart` full UI and `/checkout`; orders, GST invoices (INR + USD); Razorpay (UPI / RuPay / cards / net banking), Stripe readiness
- [ ] Re-verify domain availability at checkout
- [ ] `/dashboard`: My Services, Domains, Invoices, Support Tickets (currently empty-state cards)
- [ ] Provisioning hooks (cPanel/WHM, registrar API) as queued jobs

### Phase 5: Admin pricing & product manager + WHMCS importer ⏳
- [ ] `/admin/pricing` single table for plan/renewal/list/TLD prices and INR/USD exchange rates
- [ ] Admin product manager; live `/status` fed from monitoring / WHM servers
- [ ] `php artisan whmcs:import` (`tblclients`, `tblhosting`, `tbldomains`, `tblinvoices`, `tbltickets`, `tblproducts` → `legacy_whmcs_pid`), dry-run + idempotent

---

## Architecture notes (current)

- **No WHMCS at runtime.** Pricing, cart, domain checks and login are native.
- **Pricing flow:** `config/ambition_pricing.php` → `PricingSeeder` → DB → `CatalogCompiler` → cached catalogue → `PricingService` → components → `data-amounts` JSON → `currency.js`. `PricingService::cheapestPlan($group)` powers every "from ₹X" label.
- **Copy flow:** product headlines/intros/included/FAQ, home FAQ, testimonials, status, contact, spec labels → `config/ambition.php`.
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
| GET/POST | `/login` | `login`, `login.store` (guest) |
| GET | `/dashboard`, POST `/logout` | `dashboard`, `logout` (auth) |

## Content to verify before launch
- All prices/specs in `config/ambition_pricing.php` (placeholders).
- Business claims in copy: "30-day money-back", "free migration", "99.99% uptime" (`AMBITION_UPTIME_30D`), "engineer replies within one working day", support hours.
- Legal drafts in `resources/views/legal/*`; GSTIN / legal name / address via `.env` (`AMBITION_GSTIN`, `AMBITION_LEGAL_NAME`, `AMBITION_ADDRESS`).
- Replace sample testimonials with real, permissioned reviews.
- **Technical claims written in Phase 3 copy (confirm or edit in `config/ambition.php`):** AMD EPYC vCPUs, NVMe in RAID-10, "up to 6x faster than SATA SSD",
  Tier III Indian data center, CloudLinux isolation, PHP 8.1–8.3, Redis on Business/Pro, 1 Gbps ports, DDoS mitigation, VPS OS list
  (Ubuntu/Debian/AlmaLinux/Rocky), provisioning "about 5 minutes", transfer "5 to 7 days", email DNS records (`mx1.ambitionhost.in` etc.),
  SSL warranty amounts, reseller calculator default charge (₹299 / $5 per client).
- Set `AMBITION_WHATSAPP`, `AMBITION_PHONE`, `AMBITION_GSTIN`, `AMBITION_LEGAL_NAME`, `AMBITION_ADDRESS`, `AMBITION_INQUIRY_EMAIL` in production `.env`
  (empty values hide the WhatsApp/phone links and GSTIN), and a real `MAIL_MAILER` (default `log`) so inquiries are emailed.
- `APP_ENV=production` is what opens `robots.txt` to crawlers; set `APP_URL` to `https://ambitionhost.in` so canonical/sitemap URLs are right.

## Changelog
- **Phase 3:** dedicated Shared/WordPress/VPS+Cloud/Reseller/Email/SSL pages with comparison tables, architecture specs, calculators and FAQs; 301s from old URLs; `/domains/transfer` with encrypted EPP; working `/contact` with DB storage + mail; sitemap, robots, OG/Twitter, Organization/Product/FAQPage JSON-LD; 25 tests passing.
- **Phase 2:** new enterprise palette; glass mega-menu header; enterprise footer with status + payment badges; homepage; data-driven product pages; domains page; company/status/legal pages; client login + dashboard shell; concurrent RDAP; 17 tests passing.
- **Phase 1:** Laravel 13 scaffold; WHMCS retired for native architecture; pricing DB + `PricingService`; currency switcher; native cart + RDAP check; AI Hosting page.
