# AmbitionHost Platform: Software Requirements Specification (SRS)

Version 1.0 · 9 December 2026 · Branch `claude/confident-goodall-a38udz`

This document describes what the platform is, what is already built, what is being built now and what is still to
build. It is also the **handoff document**: a new developer or a new Claude account should read, in this order,
`CLAUDE.md` (permanent rules), this SRS, then `PROGRESS.md` (latest state and the exact next step), and continue from there.

---

## 1. Purpose and vision

AmbitionHost.in (an Indian web hosting company) is replacing WHMCS with its own self-hosted Laravel application:

1. **Public website:** every page of the live site https://www.ambitionhost.in/ with **the same prices**, in a new, bright design.
2. **Billing and automation backend at WHMCS level:** cart, checkout, GST invoices, payments, client area, support,
   hosting/VPS/domain automation and an admin portal.
3. **A resellable product.** The backend never depends on a theme and the brand is data, so the same software can
   be installed for **other hosting and domain companies that still use WHMCS**. Their old WHMCS data comes across with
   `php artisan whmcs:import`. Any theme, or a custom PHP frontend, can sit on top of it.

WHMCS is retired: there are no WHMCS redirects, API calls or product IDs at runtime.

## 2. Scope and definitions

| Term | Meaning |
|---|---|
| Client | A customer account (`users.role = client`). |
| Staff | An account with an admin role (admin, billing, support, sales, domain team, managed team, or a custom role). |
| Group / plan | A product family (Premium hosting, VPS, AI Agent VPS …) and its plans, priced per billing cycle. |
| Cycle | monthly, quarterly, semi-annually, annually, biennially, triennially. The DB stores cycle totals. |
| Registrar module | A driver for a domain registrar API, listed in `config/registrars.php`. |
| Server module | A driver for a hosting panel (cPanel/WHM, DirectAdmin) or a virtualization panel (Virtualizor, Proxmox, SolusVM). |
| Theme | A folder of Blade views that restyle the site, without touching the backend (like WHMCS `/templates`). |

## 3. Stack and constraints

- Laravel 12, PHP 8.2+ (CI: 8.2, 8.3, 8.4), Blade, Tailwind CSS v4 via Vite, vanilla JS. Fonts are self-hosted.
- SQLite locally, MySQL/MariaDB in production. Migrations must work on both.
- Queue and cron: `* * * * * php artisan schedule:run` in production.
- **Pricing rule:** no price, rate or currency symbol is ever typed in a view, JS file or controller. There is one read path
  (`PricingService`) and one place to edit prices (**Admin > Pricing**).
- Light design system "Daylight & Cobalt" (see CLAUDE.md §6). WCAG AA contrast, works at 360px, keyboard accessible.

## 4. Users and roles

| Role | Can do (default; editable like WHMCS Administrator Roles) |
|---|---|
| Administrator | Everything, including settings, staff and roles. At least one must always exist. |
| Billing | Invoices, payments, wallet top-ups, coupons, clients. |
| Support | Tickets, clients (view), services and domains (view). |
| Sales | Orders, clients (view), coupons (view), pricing (view). |
| Domain team | Domain orders, "Mark active / Mark renewed", nameservers and DNS, registrars (view), orders (view). |
| Managed team | Hosting services, VPS control (power, console, reinstall), servers and VPS nodes. |
| Custom role | Any set of ticked permissions (WHMCS-style checklist). |
| Client | Own services, domains, invoices, tickets, wallet, account, 2FA. Another client's record returns 404. |

Staff may be required to use TOTP 2FA (`ADMIN_REQUIRE_2FA`). The admin URL is configurable and is not listed in robots.txt.

## 5. Functional requirements and status

Status key: **Done** = built and tested · **In progress** = being built on this branch (9 Dec 2026) · **Planned** = not started.

### 5.1 Public website
| ID | Requirement | Status |
|---|---|---|
| W1 | Every live page with live prices: Premium, Unlimited, WordPress, Cloud, Self-managed VPS (39 plans), Fully managed VPS, AI hosting, Business email, Workspace, Domains, Transfer, Offers, Sales, About, Contact, Status, Legal | Done |
| W2 | **AI Agent VPS** page with the 10 live plans (Maple ₹799 … Infinity ₹16,549), sold natively | In progress |
| W3 | Old live URLs (`*.php`) redirect 301 to the new pages | Done |
| W4 | Currency switcher **INR / USD / EUR**. First visit: India gets INR, every other country gets USD; the visitor's choice always wins | In progress (EUR added; to be committed) |
| W5 | Live domain search (RDAP, concurrent), TLD prices from the DB | Done |
| W6 | SEO: titles, canonical, Open Graph, JSON-LD (Organization, Product, FAQ), dynamic sitemap and robots | Done |
| W7 | Real reviews and rating only (hidden until real data is entered) | Done |
| W8 | **Full UI redesign** of the public site, client area and admin, using shadcn/ui patterns (shadcn MCP added in `.mcp.json`) ported to Blade components in the light theme | Planned (after the backend work) |

### 5.2 Catalogue and pricing
| ID | Requirement | Status |
|---|---|---|
| P1 | Groups, plans, prices per cycle and currency in the DB; seeded from `config/ambition_pricing.php` (also the fallback) | Done |
| P2 | Admin Pricing Manager: edit per-month prices, renewals, resources, free domain, automation module/package | Done |
| P3 | Currencies with exchange rates; missing prices auto-converted from INR | Done (EUR rate 0.0102 to be confirmed) |
| P4 | TLD register / renew / transfer prices | Done |
| P5 | Coupons (percent / fixed, per plan, per cycle, limits, dates) | Done |
| P6 | Product add-ons and configurable options (WHMCS "Configurable Options": extra RAM, IPs, backups …) | Planned |

### 5.3 Cart, checkout, billing
| ID | Requirement | Status |
|---|---|---|
| B1 | Session cart with prices recalculated on every view; domain pairing; managed add-on needs a VPS | Done |
| B2 | Sign-up (personal / business + GSTIN), email code before checkout, address at checkout | Done |
| B3 | GST engine: CGST+SGST in-state, IGST inter-state, 0% export for non-INR; FY-numbered tax invoices | Done |
| B4 | Billing currency: India INR, or USD / EUR when the client chooses it (GST stays); outside India USD, or EUR if the client chose EUR | In progress |
| B5 | Gateways: Razorpay (INR), Stripe (USD, EUR), test gateway (never in production); verified webhooks | Done |
| B6 | Wallet / credit balance: staff top-up with a unique transaction ID, pay invoices from the wallet | Done |
| B7 | Renewal invoices, overdue suspension, prorated upgrade and downgrade, "Pay all" mass-pay invoice | Done |
| B8 | Credit notes, refunds, partial payments, late fees | Planned |
| B9 | Quotes (WHMCS Quotes) | Planned |

### 5.4 Orders and notifications
| ID | Requirement | Status |
|---|---|---|
| O1 | On every new order: Telegram message to the team, email to sales, and email to the domain team when the order has a domain | In progress |
| O2 | Telegram reminder **every 30 minutes** while a paid order still has a service or domain that is not active | In progress |
| O3 | Telegram bot token, chat IDs, sales and domain-team emails, reminder interval: edited in Admin > Settings | In progress |
| O4 | WHMCS-style Orders module (list, accept, cancel, fraud flag, order notes) | Planned |
| O5 | Email template editor, mass mail, client activity log | Planned |

### 5.5 Domains
| ID | Requirement | Status |
|---|---|---|
| D1 | **Buying is manual:** register, transfer and renew are done by the domain team at the registrar, who then press "Mark active" or "Mark renewed" (choosing the registrar account) | In progress |
| D2 | **Nameservers, DNS records, lock, EPP code and daily sync are automatic** through the registrar API | Done (core), drivers in progress |
| D3 | **BigRock is the exception:** fully manual. NS and DNS changes are saved and a staff task is raised | In progress |
| D4 | Registrar modules: Namecheap, ConnectReseller, Cosmotown (being corrected against docs), Spaceship, Name.com, GoDaddy, Cloudflare Registrar (beta), Wix (experimental, test first), Dynadot, Porkbun, NameSilo, Epik, NameBright, Vebonix, and the Postman-documented API | In progress (Spaceship, Name.com, GoDaddy, Cloudflare, Wix written and tested with mocked APIs) |
| D5 | DNS hosting on Cloudflare or PowerDNS, a full zone editor for admin and client, default nameservers, NS check, import/export | Done |
| D6 | WHOIS contact editing, ID protection, child nameservers, email forwarding, premium domains | Planned |

### 5.6 Hosting and VPS automation
| ID | Requirement | Status |
|---|---|---|
| H1 | Hosting accounts created automatically on WHM/cPanel (or DirectAdmin) after payment; suspend, unsuspend, terminate, change package, single sign-on | Done (being re-checked) |
| H2 | **VPS created automatically** after payment on Virtualizor / Proxmox / SolusVM; suspend and terminate follow billing | In progress |
| H3 | VPS control panel for the **client**: power, OS reinstall, root password, SSH keys, telemetry, noVNC console | Done |
| H4 | The same VPS control panel on the **admin** side, plus create/retry, suspend, unsuspend, terminate, link to a node | In progress |
| H5 | Plesk, Hestia, Webuzo, Enhance modules | Planned |

### 5.7 Client area, support, admin
| ID | Requirement | Status |
|---|---|---|
| C1 | Client dashboard: KPIs, services, domains, invoices, tickets, wallet, search, notifications, account, 2FA | Done |
| C2 | Tickets with departments and attachments; staff replies email the client | Done |
| C3 | Knowledgebase, announcements, downloads, client sub-accounts (contacts) | Planned |
| A1 | Admin: dashboard (revenue chart, KPIs), clients, services, domains, invoices, tickets, wallet, coupons, pricing, servers, VPS nodes, registrars, DNS, themes, settings, audit log, WHMCS import | Done |
| A2 | **Staff and roles like WHMCS:** system roles (Administrator, Billing, Support, Sales, Domain team, Managed team) and custom roles with a permission checklist; staff list and invite | In progress |
| A3 | Reports (sales, tax, income by product), exports | Planned |

### 5.8 White-label, themes, resale
| ID | Requirement | Status |
|---|---|---|
| T1 | Brand as data (name, logo, contacts, GSTIN, address) edited in Admin > Settings | Done |
| T2 | Themes: gallery, staff preview, one-click activate, validated ZIP upload, `theme:use` recovery | Done |
| T3 | WHMCS importer: clients (with legacy password hashes), services, domains, invoices, tickets, products | Done |
| T4 | **Headless API** (catalogue, prices, cart, domain check, client auth, orders) and a small PHP SDK, so any custom PHP frontend can use the backend | Planned |
| T5 | Install wizard, licence key per company, update channel (to sell the backend to other companies) | Planned |
| T6 | Multi-language (Hindi and others) | Planned |

## 6. Non-functional requirements

- **Security:** CSRF everywhere except signed webhooks. Secrets (server, registrar, DNS, Telegram tokens) are encrypted,
  write-only in forms and redacted from logs. Every staff and automation action is written to the audit log. Clients can
  reach only their own records. Throttles are applied per route. 2FA is available for staff and clients.
- **Reliability:** a registrar, server or gateway failure never breaks the client's page. The error is recorded on the
  record, staff are alerted, and staff can retry. Payment marking is idempotent.
- **Performance:** the catalogue is cached and flushed when an admin saves. Domain checks run concurrently.
- **Quality:** `php artisan test` must pass before every commit (over 200 feature tests, including a crawl that checks every
  internal link). `npm run build` must succeed.
- **Accessibility and design:** light theme only, AA contrast, visible focus, works at 360px.

## 7. External interfaces

| Interface | Used for |
|---|---|
| Razorpay, Stripe | Payments and webhooks |
| cPanel/WHM API 1, DirectAdmin | Hosting automation |
| Virtualizor, Proxmox VE, SolusVM | VPS automation and control |
| Registrar APIs (section 5.5, D4) | NS, DNS, lock, EPP, sync |
| Cloudflare API, PowerDNS API | DNS hosting |
| Telegram Bot API | Order alerts and 30-minute reminders |
| SMTP (any) | Mail to clients, sales and the domain team |
| RDAP | Domain availability |

## 8. Completion estimate (9 December 2026)

| Area | Done |
|---|---|
| Public website and live catalogue | about 90% (Agent VPS and the redesign still to do) |
| Pricing, cart, checkout, GST billing, payments, wallet | about 90% |
| Domains (manual buying + API NS/DNS, registrars) | about 70% (in progress) |
| Hosting and VPS automation | about 75% (in progress) |
| Admin portal | about 70% (roles, orders module and reports still to do) |
| WHMCS parity overall | about 65 to 70% |
| Resale readiness (headless API, installer, licence) | about 30% (themes and white-label done) |

## 9. Open questions for the owner

1. **Resale model:** one separate installation per company (like WHMCS; recommended), or one shared SaaS hosting many companies?
2. **AI Agent VPS:** the live page does not state the billing period. Are ₹799 … ₹16,549 per month? What are the yearly and USD prices?
3. **EUR rate:** confirm 1 INR = 0.0102 EUR, or enter exact EUR prices in Admin > Pricing.
4. **Unpaid orders:** they get the first alert only, with no 30-minute reminders. Is that right?
5. **Vebonix and the Postman API:** confirm which reseller platform and account they belong to, and share API access.
6. **Redesign:** keep the Daylight & Cobalt colours with shadcn component shapes (recommended), or a new palette?

## 10. Handoff: how to continue

1. Clone the repo and run the setup line in CLAUDE.md §8.
2. Read `CLAUDE.md`, this SRS and `PROGRESS.md`. The "Next step" in PROGRESS.md is the exact task to pick up.
3. Work on the `claude/*` branch. Run `php artisan test` and `npm run build` before every commit. Update PROGRESS.md
   after every task.
4. Planned order of work: finish the in-progress items above, then the UI redesign with the shadcn MCP
   (public site, then client area, then admin), then the orders module and reports, then the headless API and installer.
