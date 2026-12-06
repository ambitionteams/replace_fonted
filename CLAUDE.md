# AmbitionHost.in — Permanent Project Rules

> Read this file and `PROGRESS.md` before doing anything. They are the memory of this
> project across sessions and Claude accounts. Git history is the source of truth.

## 1. What we are building

A **100% self-hosted, standalone Laravel application** for AmbitionHost.in (Indian web hosting company):
public marketing site + native cart/checkout + client dashboard + admin billing portal.

**WHMCS is being retired.** There are NO WHMCS redirects, NO WHMCS API calls and NO WHMCS PIDs at runtime.
Existing WHMCS data (clients, services, domains, invoices, tickets, products) will be migrated into this
app's database by `php artisan whmcs:import` (Phase 5). The only WHMCS reference allowed in the schema is a
nullable `legacy_whmcs_*` column used by that importer.

## 2. Stack

- Laravel 13 (PHP 8.3), Blade templates + anonymous Blade components.
- Tailwind CSS v4 via Vite (`@theme` tokens in `resources/css/app.css`), vanilla JS modules (Alpine.js allowed if needed).
- Fonts self-hosted via `@fontsource/*` npm packages. No third-party font CDN.
- DB: SQLite locally (`database/database.sqlite`), MySQL/MariaDB in production. Migrations must stay portable.
- Payments (Phase 4): Razorpay (UPI / RuPay / cards / net banking) first, Stripe ready for USD.

## 3. Centralised pricing & currency rule (NON-NEGOTIABLE)

- **Never hardcode a price, renewal rate, TLD price or currency symbol in Blade, JS or a controller.**
- Live data lives in the DB tables: `currencies`, `hosting_plans`, `hosting_plan_prices`, `domain_tlds`, `domain_tld_prices`.
  The Admin Pricing Manager (`/admin/pricing`, Phase 5) edits these. Model saves flush the pricing cache automatically.
- `config/ambition_pricing.php` is the **seed + fallback** catalogue only (`php artisan db:seed --class=PricingSeeder`).
  If the DB is empty or unreachable, `PricingService` falls back to it, so the site always renders prices.
- **One read path:** `App\Services\Pricing\PricingService` (singleton). In Blade use the components:
  - `<x-price plan="shared-business" />` per-month (or per-year for SSL) price in the active currency
  - `<x-price plan="..." cycle="annually" field="renewal_per_unit" />` (fields: `per_unit`, `price`, `renewal`, `renewal_per_unit`, `list_per_unit`, `list`)
  - `<x-price plan="..." all-cycles />` inside `[data-cycle-scope]` to follow a `<x-cycle-toggle>`
  - `<x-tld-price tld="co.in" action="register|renew|transfer" />`
  - `<x-currency-switcher />`, `<x-cycle-toggle>`, `<x-tax-note />` (e.g. "+18% GST" only while INR is active)
  - `<x-add-to-cart plan="..." cycle="..." />` posts to the internal cart.
- DB stores **cycle totals** (e.g. triennial ₹69/mo is stored as `price = 2484.00`); `PricingService::quote()` derives per-month figures.
  A currency with no explicit price row is auto-converted from the default currency with `currencies.exchange_rate`.
- Currency switcher: INR ₹ (default) / USD $. Choice persists in `localStorage` + the unencrypted `ah_currency`
  cookie, which `ResolveCurrency` middleware reads (cookie > session > default) and mirrors into the session.
  JS (`resources/js/currency.js`) re-renders every `[data-amounts]` element instantly with no reload.
- Prices displayed with `.price` (tabular numerals). The cart always recalculates from `PricingService`; never trust a posted amount.

## 4. Internal routes only

- All "Buy now" / "Order" buttons → `POST /cart/add` (`route('cart.add')`). Domain search → `GET /domains/check` (JSON, RDAP-based).
- No link may point to WHMCS (`my.ambitionhost.in`, `cart.php`, `clientarea.php`, …).

## 5. Zero broken links rule

- Every link in the header mega-menu, footer sitemap and pages must use `route('name')` for a route that exists in
  `routes/web.php` and renders a styled Blade view. Never link to a page "that will exist later": add it to the menu
  in the same commit that creates the route.
- `tests/Feature/RouteAuditTest.php` crawls every internal link from `/`. It must pass before every commit (`php artisan test`).

## 6. Design system: "Peacock & Marigold"

Benchmark: beat Hostinger, Cloudways and Namecheap on clarity and trust, without looking like any of them
(not purple, not orange, not generic SaaS blue).

| Token | Hex | Use |
|---|---|---|
| `ink` | `#0F1E2E` | Body text on light surfaces |
| `ink-soft` | `#3D4C5C` | Secondary text (≥ 8:1 on white) |
| `paper` | `#FFFFFF` | Page background; text on dark bands |
| `mist` | `#EEF4F3` | Quiet section surface |
| `line` | `#CBD8D6` | Borders, dividers |
| `peacock` | `#0A6464` | Primary buttons, links |
| `peacock-deep` | `#073F40` | Dark bands (hero, footer, trust strip) |
| `marigold` | `#F4B31B` | Offer highlights, "Most popular", focus ring. Ink text on it; never used as a text colour |

- **Contrast rule (zero dark-on-dark):** text on `peacock`/`peacock-deep` is always `paper` (white, opacity ≥ 0.7);
  text on `paper`/`mist`/`marigold` is always `ink`/`ink-soft`. Check every new section against this.
- Type: **Familjen Grotesk** (display, h1–h4, 500–700) + **Hanken Grotesk** (body, 400–700). Monospace only inside real terminal/code samples.
- Buttons: `btn-primary`, `btn-offer` (marigold, one per view), `btn-outline`, `btn-ghost-light` (on dark).
- Avoid the generic-AI tells: no all-caps eyebrow labels, no fake "01/02/03" numbering on non-sequences, no
  fade-up on every section, no gradient washes. One orchestrated motion moment per page at most; respect `prefers-reduced-motion`.
- Copy: plain, sentence case, user-centred, active verbs ("Get AI Builder", not "Submit"). Indian context: GST, UPI, RuPay, ₹ first.
- Trust signals come from `config/ambition.php` (`5,000+ clients`, Indian Data Center, LiteSpeed + NVMe, Imunify360, UPI/RuPay).
- Every page: responsive to 360px, visible keyboard focus, semantic headings, `alt`/`aria` where needed.

## 7. Code map

```
config/ambition.php               brand, trust signals, contact, domain-availability driver
config/ambition_pricing.php       pricing SEED + FALLBACK (currencies, groups, plans, TLDs)
app/Enums/BillingCycle.php        monthly…triennially, months(), label()
app/Models/{Currency,HostingPlan,HostingPlanPrice,DomainTld,DomainTldPrice}.php
app/Services/Pricing/PricingService.php   single read path (quote, amounts, tlds, format, clientConfig)
app/Services/Pricing/CatalogCompiler.php  DB → normalised catalogue, config fallback, currency auto-convert
app/Services/Domains/DomainAvailability.php  RDAP availability (registrar driver can replace lookup())
app/Services/Cart/Cart.php        session cart (stores choices, prices recalculated)
app/Http/Middleware/ResolveCurrency.php
resources/js/currency.js          currency + billing-cycle engine
resources/views/components/*      price, tld-price, currency-switcher, cycle-toggle, add-to-cart, tax-note, pricing-boot
resources/views/layouts/app.blade.php     master layout
```

## 8. Workflow & handoff rule

- Work on the assigned `claude/*` branch; commit with clear messages; run `php artisan test` and `npm run build` before committing.
- Setup from a fresh clone: `composer install && npm install && cp .env.example .env && php artisan key:generate && touch database/database.sqlite && php artisan migrate --seed && npm run build`.
- **After EVERY completed task or prompt, update `PROGRESS.md`** with: (a) completed files & routes,
  (b) current architecture notes, (c) the exact next step to execute. Then commit.
