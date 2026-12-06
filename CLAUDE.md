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

- Laravel 11 on **PHP 8.2+** (composer `config.platform.php` is pinned to 8.2.0 so the lock installs on 8.2; CI runs 8.2, 8.3, 8.4).
  Blade templates + anonymous Blade components. Never put `<?xml` in a Blade file (breaks with `short_open_tag`): print it from PHP.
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
- Plan technical data also lives on `hosting_plans`: `resources` (JSON: cpu, ram, storage, io, iops, ep, nproc, php_workers,
  inodes, backups, security, …; labels/icons in `ambition.resource_labels`) and `free_domain` (e.g. `.in`). Offers and
  discount badges are derived, never typed: `PricingService::cycleSavings($group)`, `cheapestPlan()`, `cheapestPlanWithFreeDomain()`.
- Currency switcher: INR ₹ (default) / USD $. Choice persists in `localStorage` + the unencrypted `ah_currency`
  cookie, which `ResolveCurrency` middleware reads (cookie > session > default) and mirrors into the session.
  JS (`resources/js/currency.js`) re-renders every `[data-amounts]` element instantly with no reload.
- Prices displayed with `.price` (tabular numerals). The cart always recalculates from `PricingService`; never trust a posted amount.

## 4. Internal routes only

- All "Buy now" / "Order" buttons → `POST /cart/add` (`route('cart.add')`). Domain search → `GET /domains/check` (JSON, RDAP-based, concurrent).
- Client login → `route('login')` (native Laravel auth); logged-in users → `route('dashboard')`.
- No link may point to WHMCS (`my.ambitionhost.in`, `cart.php`, `clientarea.php`, …).
- Link to a product group with `app(PricingService::class)->groupUrl('vps')` (route + anchor from the group's `route`/`anchor`
  in `config/ambition_pricing.php`), never a literal path. Old URLs live in `legacy_path` and 301 to the new page.
- Sensitive cart data (EPP/auth codes) is stored encrypted (`Crypt`) and never echoed back to the page.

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
- JSON-LD is printed with `{!! json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}`, never multi-line `@json()`.
- `/sitemap.xml` and `/robots.txt` are dynamic routes; there is no static `public/robots.txt`. Outside production robots disallows everything.

## 6. Design system: "Midnight & Cobalt" (enterprise cloud palette)

Benchmark: beat Hostinger, Cloudways and Namecheap on clarity and trust. Tokens live in `resources/css/app.css` (`@theme`);
use the token utilities (`bg-midnight`, `text-ink-soft`, `bg-cobalt`, …), never raw hex in Blade.
Exception: inside inline `<svg>` illustrations (`components/art/*`) palette hex values are allowed as SVG `fill`/`stroke`.

| Token | Hex | Use |
|---|---|---|
| `midnight` | `#090D16` | Hero, infrastructure and footer bands |
| `navy` | `#0F172A` | Raised surfaces on dark (cards, table heads, menu aside) |
| `line-dark` | `#1E293B` | Hairline borders on dark |
| `mute` | `#94A3B8` | Body text on dark (7.6:1 on midnight) |
| `paper` | `#FFFFFF` | Light background; headings on dark |
| `ice` | `#F8FAFC` | Alternate light section (pricing, FAQ) |
| `line` | `#E2E8F0` | Hairline borders on light |
| `ink` | `#0F172A` | Headings on light |
| `ink-soft` | `#334155` | Body text on light (10.4:1) |
| `cobalt` / `cobalt-hover` | `#2563EB` / `#1D4ED8` | Primary buttons, links, active toggles, focus ring |
| `cobalt-bright` | `#60A5FA` | Links/accents on dark only |
| `emerald` | `#059669` | Savings/trust icons and borders, "Most popular" card border |
| `emerald-strong` | `#047857` | Small emerald text on light, solid "Most popular" badge with white text (5.5:1) |
| `emerald-bright` | `#10B981` | Live/uptime status dots, emerald text on dark |

- **Contrast rule (WCAG AA, zero dark-on-dark):** wrap every dark band in `.on-dark` (sets h1–h4 to `paper`, body to `mute`,
  focus ring to `cobalt-bright`). On light surfaces headings are `ink`, body `ink-soft`.
  `#059669` is only 3.8:1 with white, so **small emerald text uses `emerald-strong`**; `emerald` is for icons, borders and large text.
- **Emerald is reserved** for savings badges (`.badge-save`), status dots (`.status-dot`), "Most popular" and success states. Cobalt is the only CTA colour.
- Surfaces: hairline borders + soft elevation (`.card`, `--shadow-card`, `--shadow-lift`). Header is `.glass` (white/80 + backdrop blur).
- Type: **Familjen Grotesk** (display, h1–h4) + **Hanken Grotesk** (body). Monospace only inside real terminal/code samples.
- Icons: **Lucide** only, via `<x-lucide name="server" class="size-5" />`. Icons are vendored into `resources/icons/lucide.php`
  by `npm run icons` (scans quoted names in views + config). Run it after using a new icon name; outside production an unknown
  name throws, so `php artisan test` (RouteAuditTest) catches a missing icon.
- Buttons: `btn-primary` (cobalt), `btn-outline` (light), `btn-ghost-light` (on dark).
- Avoid generic-AI tells: no all-caps eyebrow labels, no fake "01/02/03" numbering, no fade-up on every section,
  no gradient washes behind text. One orchestrated motion moment per page at most; respect `prefers-reduced-motion`.
  Quiet ambient motion inside illustrations (`.art-led`, `.art-flow`, ticker) is allowed and stops under reduced motion.
- Illustrative numbers (speed model, mock dashboards, example inboxes) are always labelled "Illustrative" / "Example" on the card.
- Copy: plain, sentence case, user-centred, active verbs ("Get Business", "Add to cart"). Indian context: GST, UPI, RuPay, ₹ first.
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
app/Services/Domains/DomainAvailability.php  RDAP availability (registrar driver can replace lookup())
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
resources/views/components/art/*  SVG/HTML illustrations: server-rack, network-topology, iops-chart, speed-visualizer,
                                  panel-showcase (tabs), lscache-panel, whm-panel, inbox, datacenter
app/Support/Icons.php + resources/icons/lucide.php   vendored Lucide icons (`npm run icons`, scripts/build-icons.mjs)
resources/views/layouts/app.blade.php       master layout: glass mega-menu header + enterprise footer
resources/views/layouts/document.blade.php  long-form text pages (legal, about)
resources/views/home.blade.php    homepage
resources/views/hosting/{shared,wordpress,vps,reseller}.blade.php   dedicated product pages (vps page also hosts managed cloud at #cloud)
resources/views/products/{email,ssl}.blade.php  email + SSL product pages; resources/views/pages/ai-hosting.blade.php AI hosting
resources/views/components/product/*        hero-cta, plans, compare, architecture, steps, faq-section, schema (product page building blocks)
resources/views/pages/{domains,domain-transfer,contact,about,status}.blade.php
```

## 8. Workflow & handoff rule

- Work on the assigned `claude/*` branch; commit with clear messages; run `php artisan test` and `npm run build` before committing.
- Setup from a fresh clone: `composer install && npm install && cp .env.example .env && php artisan key:generate && touch database/database.sqlite && php artisan migrate --seed && npm run build`.
- **After EVERY completed task or prompt, update `PROGRESS.md`** with: (a) completed files & routes,
  (b) current architecture notes, (c) the exact next step to execute. Then commit.
