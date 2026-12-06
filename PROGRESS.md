# AmbitionHost.in — Live Progress Tracker

> Updated at the end of every task (see `CLAUDE.md` › Handoff rule). Newest status first.

## Current status

**Phase 1: complete.** The AI Hosting page (`/ai-hosting`), requested alongside Phase 1, is live as well.
**Next phase: Phase 2.**

### ▶ Exact next step to execute
Start **Phase 2**: rebuild `resources/views/layouts/app.blade.php` with the glassmorphism mega-menu header
(Hosting, Domains, Email & SSL, Company) and the full enterprise footer sitemap, then replace
`resources/views/pages/home.blade.php` with the high-converting homepage (hero with domain search
using `GET /domains/check`, plan teasers using `<x-price>`, trust strip, testimonials, FAQ).
**Zero broken links:** the mega-menu may only link to routes that exist. Add Phase 3 routes
(`/shared-hosting`, `/wordpress-hosting`, …) in the same commit that adds their menu entries, or
build those pages first.

---

## Roadmap

### Phase 1: Foundation: pricing DB, PricingService, currency switcher ✅
- [x] `CLAUDE.md` permanent rules (native Laravel, WHMCS retired, pricing rule, zero broken links, design system, handoff)
- [x] `PROGRESS.md` tracker
- [x] Laravel 13 skeleton + Tailwind 4 + Vite; self-hosted fonts (Fontsource)
- [x] Migrations: `currencies`, `hosting_plans`, `hosting_plan_prices`, `domain_tlds`, `domain_tld_prices`
- [x] Models with auto cache-flush on save: `Currency`, `HostingPlan`, `HostingPlanPrice`, `DomainTld`, `DomainTldPrice`
- [x] `config/ambition_pricing.php` seed + fallback: INR/USD, 8 product groups, 25 plans (incl. AI Hosting), 23 TLDs
- [x] `PricingSeeder` (idempotent) + `DatabaseSeeder`
- [x] `PricingService` + `CatalogCompiler` (DB → config fallback, auto currency conversion, cached)
- [x] `ResolveCurrency` middleware + `ah_currency` cookie + `/currency/{code}` no-JS fallback
- [x] Currency switcher JS (`resources/js/currency.js`): instant re-render, localStorage + cookie, keyboard support, billing-cycle toggle engine
- [x] Blade components: `x-price`, `x-tld-price`, `x-currency-switcher`, `x-cycle-toggle`, `x-add-to-cart`, `x-tax-note`, `x-pricing-boot`
- [x] Native domain availability `GET /domains/check` (RDAP; pluggable registrar driver)
- [x] Native session cart: `GET /cart`, `POST /cart/add` (plan or domain), `DELETE /cart/{id}`
- [x] Foundation master layout (trust strip, compact header, footer) + placeholder home
- [x] **AI Hosting page** `/ai-hosting`: hero with streaming model demo, preinstalled stack, 3 plans with currency + cycle toggle, model-size guide, India data residency, GPU quote CTA, FAQ
- [x] Tests: `PricingServiceTest`, `CurrencyAndCartTest`, `RouteAuditTest` (13 tests passing)

### Phase 2: Master layout, mega-menu, footer, homepage ⏳
- [ ] `layouts/app.blade.php`: glassmorphism mega-menu header (desktop + accessible mobile drawer), cart count, currency switcher, Client login (links to `/login` once Phase 4 exists)
- [ ] Full enterprise footer sitemap (every link → real route)
- [ ] Homepage `/`: hero + domain search, product grid with live prices, why AmbitionHost (LiteSpeed NVMe, Imunify360, Indian DC), trust signals (5,000+ clients, UPI/RuPay), testimonials, FAQ, CTA
- [ ] Reusable partials: `x-plan-card`, `x-domain-search`, `x-trust-strip`, `x-faq`

### Phase 3: Public product, domain, company & legal pages ⏳
- [ ] Shared Hosting `/shared-hosting`
- [ ] WordPress Hosting `/wordpress-hosting`
- [ ] Cloud Hosting `/cloud-hosting`
- [ ] VPS Hosting `/vps-hosting`
- [x] AI Hosting `/ai-hosting` (done early, in Phase 1)
- [ ] Reseller Hosting `/reseller-hosting`
- [ ] Domains `/domains` with search + searchable/filterable TLD table (`x-tld-price`)
- [ ] Domain transfer `/domains/transfer`
- [ ] Business Email `/business-email`
- [ ] SSL Certificates `/ssl-certificates`
- [ ] About `/about`, Contact `/contact` (form + mail), Terms `/terms`, Privacy `/privacy`, Refund `/refund-policy`, AUP `/acceptable-use`
- [ ] Final route audit: extend `RouteAuditTest` coverage, sitemap.xml, SEO meta + Open Graph

### Phase 4: Native cart, checkout, client dashboard ⏳
- [ ] Auth (register / login / password reset / email verification); client profile with GSTIN + billing address
- [ ] `/cart` full UI (change cycle, domain add-ons, promo codes) and `/checkout`
- [ ] Orders, invoices (GST-compliant, INR + USD), payments: Razorpay (UPI / RuPay / cards / net banking), Stripe readiness
- [ ] Re-verify domain availability at checkout before charging
- [ ] `/dashboard`: My Services, Domains, Invoices, Support Tickets
- [ ] Provisioning hooks (cPanel/WHM, registrar API) as queued jobs

### Phase 5: Admin pricing & product manager + WHMCS importer ⏳
- [ ] `/admin/pricing`: one table to edit plan prices, renewals, list prices, TLD prices and INR/USD exchange rates (admin-only)
- [ ] Admin product manager (plans, specs, features, featured, active)
- [ ] `php artisan whmcs:import` from WHMCS MySQL: `tblclients`, `tblhosting`, `tbldomains`, `tblinvoices` (+ items), `tbltickets` (+ replies), `tblproducts` → `hosting_plans.legacy_whmcs_pid`
- [ ] Dry-run mode, idempotent re-runs, import report

---

## Architecture notes (current)

- **No WHMCS at runtime.** Pricing, cart and domain checks are native. `hosting_plans.legacy_whmcs_pid` exists only for the Phase 5 importer.
- **Pricing data flow:** `config/ambition_pricing.php` → `PricingSeeder` → DB tables → `CatalogCompiler` → cached catalogue (`ambition.pricing.catalog`, 1h, flushed on any pricing model save) → `PricingService` → Blade components → `data-amounts` JSON → `currency.js`.
- **Config rate format:** `rates[cycle][CUR] = [intro, renewal]` per month (per year for `ssl`). The seeder stores cycle totals.
- **Currency resolution:** `?currency=` → `ah_currency` cookie → session → default (`currencies.is_default`). Cookie excluded from encryption in `bootstrap/app.php`.
- **Cart** stores only choices in the session; amounts always come from `PricingService` in the current currency. The cart page reloads on currency switch (`data-reload-on-currency`).
- **Domain availability:** RDAP via `https://rdap.org/domain/{domain}` (404 = available), cached 10 min, throttled 30/min. Replace `DomainAvailability::lookup()` with a registrar API for premium-name pricing.
- **Network note (cloud sessions):** `fonts.bunny.net` is blocked, which is why fonts come from `@fontsource/*`.

## Routes (all must stay green in `RouteAuditTest`)

| Method | URI | Name | Status |
|---|---|---|---|
| GET | `/` | `home` | placeholder (Phase 2) |
| GET | `/ai-hosting` | `hosting.ai` | ✅ final |
| GET | `/currency/{code}` | `currency.switch` | ✅ |
| GET | `/domains/check` | `domains.check` | ✅ JSON |
| GET | `/cart` | `cart.index` | ✅ basic (Phase 4 full) |
| POST | `/cart/add` | `cart.add` | ✅ |
| DELETE | `/cart/{id}` | `cart.remove` | ✅ |

## Changelog
- **Phase 1:** Laravel 13 scaffold; WHMCS retired in favour of a native architecture; pricing DB + seeders + `PricingService`; currency switcher; native cart + RDAP domain check; AI Hosting page; 13 tests passing.
