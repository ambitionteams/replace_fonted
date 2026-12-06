# AmbitionHost.in — Live Progress Tracker

> Updated at the end of every task (see `CLAUDE.md` › Handoff rule). Newest status first.

## Current status

**Phase 2: complete.** "Midnight & Cobalt" palette, glass mega-menu, enterprise footer and homepage are live.
Phase 3 was partly done early: every product page, `/domains`, company, status and legal pages exist so the
menu and footer have zero broken links.

⚠️ **Not yet on GitHub.** Every `git push` to `ambitionteams/replace_fonted` fails with HTTP 403 because Claude
has no GitHub access to this repo. The commits exist only locally in the session that made them. Fix: reconnect
GitHub at https://claude.ai/connect-github and install the Claude GitHub App on the repo, then run
`git push -u origin claude/confident-goodall-a38udz`.

### ▶ Exact next step to execute
1. Push the branch (see above) as soon as GitHub access is fixed.
2. Start **Phase 3 (deepen content)**. The pages exist and work; now make each one rank and convert:
   - Bespoke hero visual + "who it's for" section per product page (`products/show.blade.php` can `@includeIf("products.partials.{$group}")`).
   - `/domains/transfer` page (cart already supports `action=transfer`) and add it to the Domains mega-menu.
   - Contact form with mail + spam protection (currently mailto cards).
   - SEO: per-page Open Graph, `sitemap.xml`, `robots.txt`, JSON-LD (Organization, Product/Offer from PricingService).
   - Legal review of `resources/views/legal/*` (drafts) and replace sample testimonials in `config/ambition.php`.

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

### Phase 3: Public product, domain, company & legal pages 🟡 (pages exist, content to deepen)
- [x] Shared `/shared-hosting`, WordPress `/wordpress-hosting`, Cloud `/cloud-hosting`, VPS `/vps-hosting`, Reseller `/reseller-hosting`, Business Email `/business-email`, SSL `/ssl-certificates` (one data-driven template: plans, cycle toggle, compare table, included list, FAQ)
- [x] AI Hosting `/ai-hosting`
- [x] Domains `/domains`: search (auto-runs from `?domain=`) + filterable TLD table (search + category chips)
- [x] About `/about`, Contact `/contact` (team mailto cards), Status `/status`
- [x] Terms `/terms`, Privacy `/privacy`, Refund `/refund-policy`, AUP `/acceptable-use` (**drafts: need legal review**)
- [ ] Bespoke per-product sections, `/domains/transfer`, contact form, SEO (OG, sitemap.xml, JSON-LD)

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
- **Routes:** product pages are registered in a loop over `config('ambition_pricing.groups')` (`products.{group}`), except `ai` → `hosting.ai`. Adding a group to the pricing config + copy to `ambition.products` creates its page automatically (also add it to the menu `$menu` array in `layouts/app.blade.php`).
- **Mega-menu panels** are absolutely positioned against the header container; JS adds `.is-open`. Without JS the panels stay closed and the footer sitemap/mobile links remain usable.
- **Domain search:** form GETs `/domains?domain=…` without JS; with JS it fetches `/domains/check` and adds to cart via `fetch` (CSRF from `<meta name="csrf-token">`).
- **Network note (cloud sessions):** `fonts.bunny.net` and `rdap.org` are blocked inside the Claude cloud container, so live search shows "Couldn't check" there. Tests fake RDAP; on a real server lookups work.
- **Status page** is config-driven (`ambition.status`), not live monitoring yet.

## Routes (all GET pages must be reachable from `/`; enforced by `RouteAuditTest`)

| Method | URI | Name |
|---|---|---|
| GET | `/` | `home` |
| GET | `/shared-hosting`, `/wordpress-hosting`, `/cloud-hosting`, `/vps-hosting`, `/reseller-hosting`, `/business-email`, `/ssl-certificates` | `products.{group}` |
| GET | `/ai-hosting` | `hosting.ai` |
| GET | `/domains` | `domains.index` |
| GET | `/domains/check` | `domains.check` (JSON, throttled) |
| GET | `/about`, `/contact`, `/status` | `about`, `contact`, `status` |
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

## Changelog
- **Phase 2:** new enterprise palette; glass mega-menu header; enterprise footer with status + payment badges; homepage; data-driven product pages; domains page; company/status/legal pages; client login + dashboard shell; concurrent RDAP; 17 tests passing.
- **Phase 1:** Laravel 13 scaffold; WHMCS retired for native architecture; pricing DB + `PricingService`; currency switcher; native cart + RDAP check; AI Hosting page.
