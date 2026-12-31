# Moving ambitionhost.in from WHMCS to this app

This guide copies the live WHMCS data (clients, services, domains, invoices, payments, tickets) into this app.
The importer only **reads** WHMCS. You can run it as many times as you like: every row is matched on its WHMCS id,
so a second run updates records and never makes duplicates.

## What carries over

| WHMCS | Here |
|---|---|
| Client id (`tblclients.id`) | **Client number**, shown as "Client #1234" everywhere (admin, invoices, client area). New sign-ups continue from the highest number. |
| Client details | Name, email, company, GSTIN (checked; a foreign VAT number goes to Tax ID), phone, address, state (as GST state code), country, currency (INR / USD / EUR), status (active / inactive / closed), sign-up date |
| Client password | The WHMCS password hash. Clients sign in with their **old password**; it is upgraded to bcrypt at first login. |
| Credit balance (`tblclients.credit`) | Wallet balance, as one "Imported from WHMCS" ledger line with transaction ID `WHMCS-CREDIT-{client id}` (no GST). |
| — | A new random **6-digit support PIN** for every client (WHMCS has none). |
| Services (`tblhosting`) | Plan (through the product map), domain, server, username, **dedicated IP** (a VPS keeps its IP, so its SSH details and control panel work), billing cycle (Free / One time kept, never renewed), **first payment amount**, **recurring amount**, registration date, next due date, status, suspension reason. WHMCS service id kept ("WHMCS #id" in admin). |
| Service passwords | Copied (stored encrypted) only if you enter the WHMCS encryption hash, see step 2. |
| Domains (`tbldomains`) | Name, registrar (through the registrar map), first payment amount, recurring amount (per year), registration date, expiry date, status, auto-renew (off when WHMCS "Do not renew" is ticked). |
| Invoices + items | Paid invoices keep their **WHMCS invoice number** and are never renumbered. Unpaid ones stay proformas and get a new number only when paid here. GST split (CGST + SGST or IGST) is kept. Drafts are not imported. |
| Payments (`tblaccounts`) | One payment per transaction, with the WHMCS gateway and transaction ID. |
| Tickets + replies | Number, department (support / billing / sales), subject, status, priority, the linked service, every reply with its date. |
| Servers | Name, hostname, IP, module (cPanel / DirectAdmin). The API token is **not** copied: enter it at `/admin/servers`, then mark the server active. A server you already added by hand at `/admin/servers` with the **same hostname or IP** is linked instead of copied (its token and packages are kept). Once a server is here, re-runs leave its details alone. |

**Only live records (owner, 2026-12-14):** services that are Active or Suspended, domains that are Active, Pending
Transfer, Grace or Redemption, and invoices that are Paid, Unpaid or Refunded (with their payments; a refunded invoice keeps its WHMCS number). Cancelled / terminated /
pending services, cancelled / expired / transferred-away domains and cancelled / draft invoices are counted
as "Left out" in the run report. A record already here always follows WHMCS (terminated or cancelled later = updated here).

**No email to imported clients:** the import sends nothing. Until staff press **"WHMCS is closed"** at
`/admin/migrate-whmcs`, renewal invoices, reminders, overdue notices / suspension, domain expiry and mass mail skip every
client, service, domain and invoice that came from WHMCS (`App\Support\WhmcsSync::onlyOurs()`), whether Live sync is on or off.

**Not imported:** credit card data, WHMCS admin users (create staff at `/admin/staff`), product add-ons, configurable
options, affiliates, quotes, email templates, the WHMCS "DNS management" / "ID protection" flags, and refunds
of paid invoices (`tblaccounts.amountout`; a part payment given back on an open invoice is owed again). Tickets of guests do come over.

## Steps

### 1. Make a read-only database user

In the cPanel account that holds WHMCS: **MySQL Databases** > Add New User (strong password) > Add User To Database, pick the
WHMCS database and tick **SELECT** only. That user can read WHMCS but never change it. (Or load a dump,
`mysqldump --single-transaction whmcs > whmcs.sql`, into a MySQL database next to this app.)

The WHMCS database name is the `$db_name` line in the WHMCS `configuration.php` (e.g. `account_whmcs`).

### 2. Enter it in the admin (no `.env`)

`/admin/migrate-whmcs` > **Source database**: host (`localhost` when both sites are on one server), port `3306`, database name,
the read-only username and its password, then **Save and test**. The badge turns **Connected** and the table counts appear.
The password is stored encrypted and never shown again (blank = keep it); **Remove** forgets the details.

**Encryption hash (optional):** the `$cc_encryption_hash` line in the WHMCS `configuration.php`. WHMCS keeps service
(cPanel) passwords encrypted with it, so **without it service passwords are not copied** (everything else is). The run log
says how many were copied or could not be read. It is stored encrypted and write-only too.

(The old `.env` keys `WHMCS_DB_*` / `WHMCS_CC_ENCRYPTION_HASH` still work when nothing is saved in the admin.)

### 3. Map products to our plans

`/admin/migrate-whmcs` > **Product mapping** lists every WHMCS product (pid, name, group, number of services). Pick the plan
for each product with services and press **Save mapping**, or save many at once from the shell with
`php artisan whmcs:import --map="5:unlimited-grow,32:shared-basic"` (`pid:` clears one). (`php artisan whmcs:import --products` prints the same list;
the old `.env` `WHMCS_PRODUCT_MAP` and `hosting_plans.legacy_whmcs_pid` still work.) Services of an unmapped product are
skipped and named in the run log; map it and run the services step again.

### 4. Map registrars and departments

- Add your registrar accounts at `/admin/registrars` first (Namecheap, ConnectReseller, BigRock, ...).
- WHMCS registrar module names that match ours (`namecheap`, `connectreseller`, `bigrock`, `godaddy`, ...) map by themselves.
  For others add pairs: `WHMCS_REGISTRAR_MAP="resellerclub:bigrock"`. Unmapped ones are listed in the log; the domain is
  still imported, without a registrar.
- Ticket departments go by name: "bill / account / payment" become Billing, "sales" becomes Sales, everything else Support
  (`config/whmcs.php` → `departments`).

**Same email twice in WHMCS** (e.g. `Ravi@gmail.com` and `ravi@gmail.com`, one inbox): here one email logs in to one account, so the second WHMCS client is merged into the first (counted "Merged", named in the log) with all its services, domains, invoices and tickets.

### 5. Dry run

```
php artisan whmcs:import --dry-run
```

Everything runs and is then rolled back: nothing is saved. Read the table (created / updated / skipped / errors per step)
and the log. Fix what it reports (unmapped products, unknown registrars, invalid emails) and dry-run again until you are
happy. The full log of every run is at `/admin/migrate-whmcs` → Details (errors, skipped rows with the reason, warnings).

### 6. Import for real

Put WHMCS in maintenance mode (so nothing changes during the copy), then:

```
php artisan whmcs:import
```

For a big database add `--chunk=1000`. A row that fails is counted under "errors" with the reason and the run goes on;
fix the cause and run again (only that step if you like: `--only=services`). You can also start a run from
`/admin/migrate-whmcs` (it runs on the queue worker).

### 7. Check the counts

Compare with WHMCS: clients, active services, active domains, unpaid invoices and open tickets at `/admin/clients`,
`/admin/services`, `/admin/domains`, `/admin/invoices`, `/admin/tickets`. Open three clients and check their client number,
services (first payment / recurring / next due), domains, invoices and wallet balance against WHMCS.

Then run `php artisan whmcs:verify`: it puts the WHMCS counts (with the same filters) next to what is here, and `--client=email` checks one client.
`--credit` lists every WHMCS credit balance (the wallet opening balances) with the WHMCS credit log that made it.
Orders: `php artisan whmcs:import --only=orders` once (after invoices); live sync keeps them up to date.

### 8. Test three client logins

Sign in at `/login` as three real clients with their **old WHMCS passwords** (ask them, or use test accounts). Each should land
on the dashboard. Also enter each server's API token at `/admin/servers` and press "Test" before activating it.

### 8a. Live sync until the switch-over (optional)

While WHMCS still takes orders and payments, switch on **Live sync** at `/admin/migrate-whmcs` (pick every 15 / 30 / 60
minutes, 3 / 6 hours or once a day). The scheduler (`whmcs:sync`, every minute, its own background process) re-runs the
same import when it is due, so new clients, orders, renewals, paid invoices, suspensions, domains and ticket replies made in
WHMCS follow here. "Sync now" runs one sync within a minute (also when the sync is off). It only reads WHMCS, runs at low CPU
priority (`proc_nice`) and pauses 200 ms between batches (`WHMCS_SYNC_PAUSE_MS`), so the website on the same server stays fast.

Until "WHMCS is closed" is pressed, WHMCS is the master for the rows it imported: our renewal invoices, reminders, overdue
suspension, domain expiry and mass mail skip every record with a `legacy_whmcs_*` id (`App\Support\WhmcsSync::onlyOurs()`),
so nobody is billed, suspended or emailed twice. New orders placed here are billed here. An invoice paid here is never turned back to unpaid by a sync (the log asks
you to mark it paid in WHMCS too). Rows deleted in WHMCS are not deleted here. Do not send clients to the new client area
while the sync is on.

### 9. Switch over: the order of steps

Before the day:

1. **Tell clients from WHMCS, 7 to 10 days before** (mass mail there, plus a notice on the WHMCS login page): from which day they log in at
   ambitionhost.com, with the **same email and password**. This app mails no imported client before the switch.
2. **Suspended accounts:** `/{admin}/servers/suspended`, one server at a time. Suspend one or two first and look at the site, then the rest.
3. **Login emails:** `php artisan whmcs:verify` lists clients whose WHMCS login email differs from their profile email (here the profile email is
   the login). Change the profile email **in WHMCS**, or tell them. A change on the client page here is overwritten by the next sync; it stays only
   after "WHMCS is closed".
4. **Open "pay all" and "add funds" invoices** of WHMCS do not come over (clients do both here again). A partly paid invoice does: only the rest is asked.
5. Ticket attachments of WHMCS are not imported: keep its `attachments` folder.
6. **Finish open orders in WHMCS:** `php artisan whmcs:verify` lists them ("not finished in WHMCS"). A service still Pending there does not come
   over, so its client would pay for nothing; a paid renewal nobody placed at the registrar lets the domain expire and the client gets
   expiry mails although they paid. Set them up, register or cancel them in WHMCS, then sync again until the list is empty.

On the day:

1. Put WHMCS in maintenance mode and switch its cron job off, so it takes no orders and sends no more invoices, reminders or suspensions.
   Do this before the last sync: what WHMCS changes after it would be missing here. Then back up both databases (cPanel > Backup).
2. `php artisan whmcs:sync --force --full`. "An import is already running" = wait for it and start again. If a sync was stopped half way
   (terminal closed), start it again after 10 minutes: it carries on and doubles nothing.
3. `php artisan whmcs:verify`: every "Difference" must be OK or explained, and no order "not finished in WHMCS".
4. Press **"WHMCS is closed"** at `/{admin}/migrate-whmcs` (Live sync goes off, Undo is there). From now on this app reminds imported clients.
   Closing also: marks invoices already overdue as notified (no mail about old ones), and accepts orders left Pending in WHMCS whose services run.
   It is refused while a sync still runs.
   Expiry mails go out at 10:00 IST. Press the button **after 10:00**, so the first ones leave the next morning and there is a day to look at
   `/{admin}/renewals` first. The first morning brings the most mails: also domains that expired in the last days hear of it once.
5. Redirect ambitionhost.in to ambitionhost.com **with the path** (301). Old addresses such as `/user/login`, `/user/clientarea.php` and
   `/user/viewinvoice.php?id=…` open the matching page here.
6. Payment gateway webhooks must point to ambitionhost.com only.

After it:

- **Never run `whmcs:sync --force` or `whmcs:import` again.** It would set services, dates and statuses back to what WHMCS says, also for clients
  who already paid here (their service would show Suspended again). The same goes for a sync after "Undo": press Undo only on the same day, before clients pay here.
- **Keep the domain ambitionhost.in registered for good.** Client domains use its nameservers (ns1 / ns2): if it lapses, their sites go down.
- Keep WHMCS offline but its database and files untouched for at least a year (old invoices, tickets, attachments).
- The first two weeks: look daily at Renewals, Transactions (filter "To refund"), Services with errors, and tickets about login.

## Support PIN and client number

- Every client has a 6-digit support PIN (random, unique) in the client area: top bar (key icon) and Account page, where
  they can regenerate it. When someone calls or writes on WhatsApp, ask for the PIN and type it into **Clients → Verify a
  caller by support PIN** (it is posted, so it never shows in a URL). The client list search also accepts the PIN, the client
  number (`1234` or `#1234`), name, email, company, GSTIN, phone or domain.
- The client number never changes. Imported clients keep their WHMCS id; new clients continue after the highest number.
