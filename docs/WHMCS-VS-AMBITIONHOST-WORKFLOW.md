                           ``````````````````s `1# WHMCS vs AmbitionHost Platform — Complete Workflow & Architecture Comparison

Version 1.0 · Updated 10 December 2026 · Branch `claude/confident-goodall-a38udz`

यह दस्तावेज़ (Document) दिखाता है कि **WHMCS** में हर बिज़नेस और टेक्निकल वर्कफ़्लो कैसे काम करता है, और **AmbitionHost Laravel Platform** में वही हर वर्कफ़्लो **बिना WHMCS लाइसेंस और बिना थर्ड-पार्टी लॉक-इन** के कैसे बना है (और आगे के Milestones में क्या जुड़ रहा है)।

---

## 1. Executive Summary (एक नज़र में तुलना)

| Area | WHMCS (Legacy) | AmbitionHost Laravel Platform | Status |
|---|---|---|---|
| **Architecture & Stack** | Legacy PHP + Smarty templates + ionCube encoded core | Open Laravel 12 (PHP 8.2+) + Blade + Tailwind CSS v4 + Vite (100% readable source) | Done |
| **Pricing & Currencies** | Product pricing in WHMCS DB, currency conversion cron | **Single-source DB Pricing** (`PricingService` + `/admin/pricing`), INR / USD / EUR instant JS switcher, zero hardcoded prices | Done |
| **Taxation & Invoices** | Basic tax rules; Indian GST needs paid addons | **Native Indian GST Engine** (`TaxCalculator`): CGST+SGST, IGST, 0% Export, Proforma → sequential FY Tax Invoice | Done |
| **Payment Gateways** | Paid/third-party modules for Razorpay, UPI, Stripe | Native **Razorpay** (UPI/RuPay/Cards), **Stripe** (USD/EUR), **Client Wallet** (with unique TXN ID), signed webhooks | Done |
| **Orders & Notifications** | Admin Orders list, email alerts | `/admin/orders` (Accept / Cancel / Fraud / Add New Order), **Telegram + Sales + Domain Team alerts**, 30-min reminders | Done |
| **Domains & Own DNS** | Auto/manual registrars; DNS needs extra addons | **16 Registrar Drivers**, Manual + per-TLD Auto-Purchase, **60-Day EPP Lock + Ticket**, **PowerDNS / Cloudflare Zone Editor** | Done |
| **Hosting Automation** | cPanel/WHM & DirectAdmin modules | **cPanel/WHM** (Token/Root + Load Packages) & **DirectAdmin**, 1-click **cPanel & Webmail SSO** | Done |
| **VPS Virtualization** | Needs paid Virtualizor / SolusVM licenses | **Self-Hosted License-Free KVM Agent** (libvirt/QEMU/noVNC) + **Proxmox VE** (+ Virtualizor & SolusVM support) | Done (M2) |
| **Themes & White-Label** | `/templates` Smarty themes | **Plug-and-Play Blade ZIP Themes** (`/admin/themes`), Starter Kit download, live preview, brand as data (`/admin/settings`) | Done (M1) |
| **Staff RBAC & Security** | Administrator Roles + 2FA | **32 Granular Permissions**, 6 System Roles + Custom Roles, TOTP 2FA, configurable secret Admin URL, redacted Audit Log | Done |
| **WHMCS Migration** | N/A | **Idempotent WHMCS Importer** (`php artisan whmcs:import` + `/admin/migrate-whmcs`), preserves legacy passwords & client # | Done |

---

## 2. Detailed Workflow Comparisons (WHMCS vs AmbitionHost)

### 2.1 Order Placement, Cart & Checkout Workflow

**WHMCS Workflow:**
`cart.php` → Select product/domain → Apply promo code → Enter billing address → Choose gateway → Order created as *Pending* + Unpaid Invoice → Payment callback marks invoice *Paid* → Module auto-runs or waits for Admin "Accept Order".

**AmbitionHost Workflow:**
```text
Public / Client Catalogue (PricingService, live INR/USD/EUR)
   │  POST /cart/add (plan + cycle + optional domain / transfer EPP encrypted)
   ▼
Session Cart (/cart)
   │  Cart::lines() recalculates every price from DB; Promotions::evaluate() applies coupons
   │  Guard: Managed VPS add-on requires a VPS in cart or existing active VPS
   ▼
Sign-Up / 6-Digit Email Code Verification (email.code middleware)
   ▼
Checkout (/checkout) → Billing Address & GSTIN (TaxCalculator picks INR+GST or USD/EUR 0% export)
   │  BillingService::placeOrder() under DB transaction & promo row lock
   ▼
Order (pending) + Proforma Invoice (no FY tax number yet)
   │  Fires OrderPlaced → Telegram + Sales Email (+ Domain Team Email)
   ▼
Payment (Razorpay / Stripe / Wallet / Offline Staff Mark Paid)
   │  BillingService::markPaid() (idempotent) → Assigns FY Tax Invoice # (AH/2026-27/00001)
   │  Fires InvoicePaid → Queued ProvisionPaidInvoice listener
   ▼
Auto-Provisioning (cPanel / DirectAdmin / KVM VPS / TLD Auto-Purchase) + 30-min Telegram Reminder until active
```

---

### 2.2 Billing, GST Invoices, Wallet & 10/5/3 Renewal Loop

| Step | WHMCS | AmbitionHost |
|---|---|---|
| **Before Due Date (10 Days)** | Cron generates unpaid invoice | `billing:generate-renewals` (06:10 IST) creates Proforma Invoice using service's own `recurring_amount` + sends Reminder 1 (`InvoiceReminder`) |
| **Before Due Date (5 & 3 Days)** | Email reminder cron | `billing:send-reminders` sends automated 5-day and 3-day payment reminder emails |
| **On Due Date (Overdue)** | Suspend after X days | `billing:process-overdue` suspends service on panel (`Provisioner` / `VpsManager`), emails client, alerts staff on Telegram & Email (`OverdueAlerts`) |
| **Tax Invoice Numbering** | Separate Paid Invoice # addon | Automatic FY sequential tax invoice number on `markPaid()`, print/A4 GST layout with SAC, Place of Supply, CGST+SGST / IGST, LUT note |
| **Client Credit / Wallet** | Admin adds credit | `WalletService` with **mandatory unique Transaction ID**, no GST on top-up, row-locked atomic `payInvoice()` |
| **Pay All** | Mass Pay invoice | `BillingService::massPay()` groups unpaid invoices into one `mass_pay` checkout without duplicating GST |

---

### 2.3 Domain Registration, 60-Day EPP Lock & Own DNS Workflow

**WHMCS Workflow:**
Registrar module auto-registers or shows EPP directly if registrar API returns it; DNS relies on registrar DNS or paid DNS manager addons.

**AmbitionHost Workflow (Owner Rules Enforced):**
1. **Manual & TLD Auto-Purchase:**
   - By default, paid domain register/transfer/renew orders stay `pending_action` in `/admin/domains?tasks=1` ("Waiting for staff") until Domain Team registers at the registrar and clicks **Mark active** / **Mark renewed**.
   - **TLD Auto-Purchase Toggle (`/admin/pricing`):** When `auto_purchase` is ON for a TLD and an API registrar is active, new registrations/renewals execute immediately via API (falling back safely to manual queue if the API fails). Transfers always remain manual.
2. **60-Day EPP Lock & Request Workflow:**
   - Client dashboard disables the EPP button for `registrars.epp_lock_days` (60 days) from `registered_at` (and blocks POST).
   - After 60 days, clicking **Request EPP Code** never exposes the raw API EPP code to the client automatically; instead `EppRequests` logs the request, opens a high-priority support ticket, and alerts the Domain Team via Telegram + Email + Admin Bell. Staff retrieve it once in `/admin/domains?epp=1` and click **Mark sent**.
3. **Self-Hosted DNS & Zone Editor (`DnsManager`):**
   - Supports **PowerDNS** (your own `ns1`/`ns2` VPS cluster) and **Cloudflare API**.
   - `dns_records` DB table is the source of truth; unified Zone Editor (`components/dns/zone-editor`) allows A, AAAA, CNAME, MX, TXT, SRV management, import/export, and default nameservers lock (`clients_can_change_nameservers`).

---

### 2.4 Hosting & License-Free KVM VPS Workflow

**WHMCS Workflow:**
- cPanel/DirectAdmin provisioning + requires paid Virtualizor / SolusVM license per compute node for KVM VPS.

**AmbitionHost Workflow (Zero Virtualization License Cost):**
1. **Shared / Cloud Hosting (`Provisioner`):**
   - Admin connects WHM/cPanel (API token or root password) or DirectAdmin in `/admin/servers`, clicks **Load packages**, and maps plans in `/admin/pricing`.
   - Paid orders auto-create accounts; clients get **1-Click SSO to cPanel and Webmail** from `/dashboard`.
2. **License-Free KVM VPS (`KvmDriver` + `scripts/kvm-agent/` + `ProxmoxDriver`):**
   - **Self-Hosted KVM Agent (`driver = kvm`, Port `8443`):** Open-source FastAPI + `libvirt` + `qemu-img` + `cloud-init` + `noVNC` agent installed on bare-metal Ubuntu/Debian hosts with zero license fee (`scripts/kvm-agent/install.sh`).
   - **Proxmox VE (`driver = proxmox`, Port `8006`):** Open-source hypervisor with full clone, cloud-init, disk resize, QEMU guest agent IP/password reset, plus optional `allow_reinstall` & `vnc_proxy_url` noVNC support.
   - **Full Client & Admin Control (`VpsManager`):** Power (Start / Stop / Reboot / Force Off), Live Telemetry polling (CPU, RAM, Disk, I/O, Bandwidth), OS Reinstall with saved SSH keys, One-Time Root Password Reset (never stored/logged), HTML5 noVNC Console, and Billing Suspend / Unsuspend / Resize / Terminate.

---

### 2.5 Plug-and-Play Frontend Theme Upload & Centralised Pricing

**WHMCS Workflow:**
- Agencies copy `/templates/six` or `/templates/twentyone` and edit `.tpl` files with Smarty tags.

**AmbitionHost Workflow:**
1. **100% Swappable Brand & Blade Themes (`/admin/themes`):**
   - Any company uploads a validated `.zip` theme (`theme.json` + `views/**/*.blade.php` + `assets/*.css` + screenshot).
   - `ThemeInstaller` strictly blocks PHP tags, `@inject`, `@use`, facades, models, JS, SVG uploads, and overrides of `/admin`, GST invoices, mail, or payment pages.
   - **Starter Theme Kit (`GET /{admin}/themes/starter-kit`):** Admins can download a ready-to-edit ZIP starter kit directly from `/admin/themes`.
2. **Single-Source Admin Pricing Guarantee:**
   - Every theme automatically reads live prices, discounts, TLD rates, and currency switching from `PricingService` via `<x-price>`, `<x-tld-price>`, `<x-add-to-cart>`, and `config('ambition.*')`. Changing a price once in `/admin/pricing` updates every theme instantly.

---

### 2.6 Staff Roles, Audit Trail & WHMCS Migration

- **RBAC (`config/permissions.php`):** 32 granular permissions across 6 system roles (Administrator, Billing, Support, Sales, Domain team, Managed services team) + unlimited custom roles.
- **Security:** Configurable hidden Admin URL (`/{admin_path}/login`), TOTP 2FA, encrypted write-only credentials, client 404 isolation (`Concerns::own()`), unique 6-digit Client Support PIN, and redacted `AuditLog`.
- **WHMCS Importer:** `php artisan whmcs:import --dry-run` and `/admin/migrate-whmcs` migrate clients (including legacy bcrypt/md5 passwords), servers, services, domains, invoices, payments, and tickets idempotently using `legacy_whmcs_*` columns.

---

## 3. Implementation Roadmap & Milestones

| Milestone | Scope | Status |
|---|---|---|
| **Core Platform (Phases 1–7)** | Pricing DB, Cart, GST Billing, Razorpay/Stripe/Wallet, 16 Registrars, PowerDNS/Cloudflare, cPanel/DA, Orders, Roles, Sales Report, WHMCS Importer | **Complete** |
| **Milestone 1: UI/UX Redesign & Starter Theme Kit** | Verified shadcn-style Blade UI Kit (`x-ui.*`), Homepage/Admin/Client polish, Starter Theme ZIP download on `/admin/themes` | **Complete** |
| **Milestone 2: License-Free KVM VPS & Workflow PDF** | `KvmDriver`, open-source `scripts/kvm-agent/` (libvirt/cloud-init/noVNC), Proxmox noVNC/reinstall options, Workflow Comparison PDF | **Complete** |
| **Milestone 3: WHMCS Admin & Client Parity** | Client Activity Log & Email Log tabs, Admin Email Template Editor + Mass Mail, Admin Payment Gateways Config UI, Downloadable PDF Tax Invoices, Credit Notes / Refunds / Quotes | **Next** |
| **Milestone 4: Product Add-ons & Domain/Support Extras** | Configurable Options (extra RAM/IPs/backups), Per-TLD Registrar selector, WHOIS/ID Protection/Child NS, Knowledgebase & Announcements | **Planned** |
| **Milestone 5: Resale & Headless Packaging** | Headless REST API + PHP SDK (connect any external HTML/PHP/React site to backend + pricing), Web Install Wizard, License Key & Update Channel | **Planned** |
