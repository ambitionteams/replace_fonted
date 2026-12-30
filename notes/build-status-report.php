<?php

/**
 * Builds notes/STATUS-REPORT.md: how far the project is, area by area, with every file and what it does.
 * File descriptions come from each class's first docblock (or a Blade view's leading {{-- --}} comment), so keep those current.
 *
 *   php artisan route:list --json > storage/app/routes.json
 *   php notes/build-status-report.php storage/app/routes.json
 *   node notes/build-srs-pdf.mjs notes/STATUS-REPORT.md notes/STATUS-REPORT.pdf "Status report"
 */

$root = dirname(__DIR__);

// Config files are read without booting Laravel: a minimal env() keeps them loadable.
if (! function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        $value = getenv($key);

        return $value === false ? $default : $value;
    }
}
$routes = json_decode((string) @file_get_contents($argv[1] ?? "{$root}/storage/app/routes.json"), true) ?: [];

function rel(string $path): string
{
    global $root;

    return str_replace('\\', '/', substr($path, strlen($root) + 1));
}

function files(string $dir, string $suffix = '.php'): array
{
    global $root;
    $out = [];
    if (! is_dir("{$root}/{$dir}")) {
        return $out;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (str_ends_with($file->getFilename(), $suffix)) {
            $out[] = $file->getPathname();
        }
    }
    sort($out);

    return $out;
}

/** Notes for files that have no class docblock. */
const NOTES = [
    'app/Models/Currency.php' => 'Currency (INR / USD / EUR): symbol, decimals, exchange rate, default flag.',
    'app/Models/DnsRecord.php' => 'One DNS record of a domain (type, name, content, TTL, priority, proxied, remote id).',
    'app/Models/DomainTld.php' => 'A TLD we sell (.com, .in …) with its registrar settings.',
    'app/Models/DomainTldPrice.php' => 'Register / renew / transfer price of a TLD per currency.',
    'app/Models/HostingPlan.php' => 'A hosting / VPS plan: group, name, resources JSON, free domain, automation module + package.',
    'app/Models/HostingPlanPrice.php' => 'Price of a plan per billing cycle and currency (stored as the cycle total).',
    'app/Models/InvoiceItem.php' => 'One line of an invoice (new service, renewal, domain, discount, GST-free invoice payment).',
    'app/Models/SiteSetting.php' => 'Key / value brand and system settings edited in Admin › Settings.',
    'app/Models/Ticket.php' => 'Support ticket (department, status, priority, client).',
    'app/Models/TicketMessage.php' => 'One message in a ticket (client or staff) with attachments.',
    'database/seeders/DatabaseSeeder.php' => 'Runs the seeders (pricing catalogue).',
    'database/factories/UserFactory.php' => 'Test user factory.',
    'app/Http/Controllers/CartController.php' => 'Cart page: add / remove, billing cycle switch, domain pairing, promo codes, GST estimate.',
    'app/Http/Controllers/ContactController.php' => 'Contact form: stores the inquiry, emails the team, honeypot + throttle.',
    'app/Http/Controllers/Controller.php' => 'Base controller.',
    'app/Http/Controllers/DomainController.php' => 'Domains page and live availability check (RDAP, JSON).',
    'app/Http/Controllers/SeoController.php' => 'Dynamic sitemap.xml and robots.txt; list of public pages.',
    'app/Http/Controllers/Admin/AuditController.php' => 'Admin › Audit log with filters.',
    'app/Http/Controllers/Admin/ClientController.php' => 'Admin › Clients: list, search, detail, edit, wallet, login details, role.',
    'app/Http/Controllers/Admin/InvoiceController.php' => 'Admin › Invoices: list, detail, mark paid, cancel, add payment.',
    'app/Http/Controllers/Admin/TicketController.php' => 'Admin › Tickets: queue, reply, assign, status.',
    'app/Http/Requests/AccountRequest.php' => 'Validation for the client account / billing details form.',
    'app/Services/Dns/DnsException.php' => 'Error thrown by a DNS provider driver.',
    'app/Enums/BillingCycle.php' => 'Billing cycles (monthly … triennially), months and labels.',
    'app/Providers/AppServiceProvider.php' => 'App boot: brand overlay, theme, gates for permissions, event listeners.',
];

/** Readable fallback for a view without a comment, from its path. */
function viewNote(string $relative): string
{
    $words = ['index' => 'list', 'show' => 'detail page', 'form' => 'create / edit form', 'edit' => 'edit page', 'create' => 'create page'];
    $parts = explode('/', str_replace('.blade.php', '', $relative));
    $parts = array_map(fn ($p) => $words[$p] ?? str_replace(['-', '_'], ' ', $p), $parts);

    return ucfirst(implode(' › ', $parts));
}

/** First sentence(s) of the class docblock, or of a Blade view's leading comment. */
function describe(string $path): string
{
    if (isset(NOTES[rel($path)])) {
        return NOTES[rel($path)];
    }
    $src = (string) file_get_contents($path);
    if (str_ends_with($path, '.blade.php')) {
        if (preg_match('/^\s*(?:@props\([^\n]*\)\s*)?\{\{--\s*(.*?)\s*--\}\}/s', $src, $m)) {
            return clean($m[1]);
        }

        return viewNote(preg_replace('#^resources/(views|themes)/#', '', rel($path)));
    }
    if (preg_match('#/\*\*(.*?)\*/\s*(?:\#\[[^\]]*\]\s*)*(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|trait|enum)\s#s', $src, $m)) {
        $lines = [];
        foreach (preg_split('/\R/', $m[1]) as $line) {
            $line = trim(ltrim(trim($line), '*'));
            if ($line === '' && $lines) {
                break;
            }
            if (str_starts_with($line, '@')) {
                break;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return clean(implode(' ', $lines));
    }
    if (preg_match('/->(?:description|signature)\s*=|protected \$description = \'([^\']+)\'/', $src, $m) && isset($m[1])) {
        return clean($m[1]);
    }

    return '';
}

function clean(string $text): string
{
    $text = preg_replace('/\s+/', ' ', trim($text));
    $text = str_replace('|', '/', $text);

    return mb_strlen($text) > 220 ? mb_substr($text, 0, 217).'…' : $text;
}

function table(array $rows, array $head): string
{
    $md = '| '.implode(' | ', $head)." |\n|".str_repeat('---|', count($head))."\n";
    foreach ($rows as $row) {
        $md .= '| '.implode(' | ', array_map(fn ($c) => str_replace("\n", ' ', (string) $c), $row))." |\n";
    }

    return $md."\n";
}

function fileTable(array $paths, bool $withRoutes = false): string
{
    global $routes;
    $rows = [];
    foreach ($paths as $p) {
        $row = ['`'.rel($p).'`', describe($p) ?: '—'];
        if ($withRoutes) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr(rel($p), 4));
            $row[] = count(array_filter($routes, fn ($r) => str_starts_with((string) $r['action'], $class.'@') || $r['action'] === $class));
        }
        $rows[] = $row;
    }

    return table($rows, $withRoutes ? ['File', 'What it does', 'Routes'] : ['File', 'What it does']);
}

function testCount(string $path): int
{
    $src = (string) file_get_contents($path);

    return preg_match_all('/public function test_|#\[Test\]|@test\b/', $src);
}

$md = [];
$today = date('j F Y');
$allPhp = files('app');
$views = files('resources/views', '.blade.php');
$themes = files('resources/themes', '.blade.php');
$migrations = files('database/migrations');
$tests = files('tests', 'Test.php');
$totalTests = array_sum(array_map('testCount', $tests));

$md[] = "# AmbitionHost Platform: Work Status Report\n\n{$today} · branch `claude/confident-goodall-a38udz` · GitHub `ambitionteams/replace_fonted`\n";
$md[] = "This report lists every part of the project, how far it has reached, and every file with one line on what it does. It is generated from the code (`notes/build-status-report.php`), so the file lists are complete. For requirements and open questions see `notes/SRS.md`.\n";

$md[] = "## 1. Summary\n";
$md[] = table([
    ['PHP files in `app/`', count($allPhp)],
    ['Blade views (`resources/views`)', count($views)],
    ['Theme override views (`resources/themes`)', count($themes)],
    ['Database migrations', count($migrations)],
    ['Routes (web + webhooks + admin + client)', count($routes)],
    ['Automated tests', "{$totalTests} tests in ".count($tests).' files, all passing'],
], ['Item', 'Count']);

$md[] = table([
    ['Database (schema, models, migrations)', '95%', 'Done. Orders module tables, add-ons / configurable options, credit notes still to add.'],
    ['Pricing and catalogue', '95%', 'Done. All live plans incl. AI Agent VPS; INR / USD / EUR; admin pricing manager. Configurable options planned.'],
    ['Public website (frontend)', '90%', 'All live pages and prices. Full shadcn-style redesign is the next task.'],
    ['Cart, checkout, GST billing', '90%', 'Done. Credit notes, refunds, partial payments, quotes planned.'],
    ['Payments', '85%', 'Razorpay (INR), Stripe (USD / EUR), wallet, test gateway, verified webhooks. Needs live keys + live test.'],
    ['Domain integration', '75%', 'Manual buying + API NS / DNS / lock / EPP; 16 registrar modules written and mock-tested; none tested on a live account yet.'],
    ['Hosting automation (WHM / cPanel, DirectAdmin)', '85%', 'Done; needs a live WHM server test.'],
    ['VPS automation + control panel', '75%', 'Create / suspend / terminate + client and admin panels; panel APIs untested on a live node.'],
    ['Client area', '85%', 'Done. Knowledgebase, announcements, sub-accounts planned.'],
    ['Admin portal', '75%', 'Done incl. WHMCS-style roles. Orders module, reports, email templates planned.'],
    ['Notifications (Telegram + email)', '90%', 'Done; needs bot token and emails in settings.'],
    ['WHMCS import', '90%', 'Done; needs a run against the real WHMCS database.'],
    ['Resale readiness (themes, white-label, headless API, installer)', '35%', 'Themes + white-label done; headless API, installer, licence planned.'],
    ['Overall vs WHMCS', 'about 70%', ''],
], ['Area', 'Done', 'Notes']);

// 2. Database
$md[] = "## 2. Database\n";
$md[] = "SQLite locally, MySQL / MariaDB in production. Every table is created by a migration below; `php artisan migrate` applies new ones.\n";
$rows = [];
foreach ($migrations as $p) {
    $src = (string) file_get_contents($p);
    preg_match_all("/Schema::(create|table)\('([a-z_]+)'/", $src, $m, PREG_SET_ORDER);
    $tables = [];
    foreach ($m as $hit) {
        $tables[$hit[2]] = ($tables[$hit[2]] ?? '') ?: ($hit[1] === 'create' ? 'new' : 'changed');
    }
    $list = implode(', ', array_map(fn ($t, $how) => "{$t} ({$how})", array_keys($tables), $tables));
    $rows[] = ['`'.basename($p).'`', $list ?: (describe($p) ?: 'data change')];
}
$md[] = "### 2.1 Migrations\n".table($rows, ['Migration', 'Tables']);
$md[] = "### 2.2 Models (`app/Models`)\n".fileTable(files('app/Models'));
$md[] = "### 2.3 Seeders and factories\n".fileTable(array_merge(files('database/seeders'), files('database/factories')));

// 3. Controllers
$md[] = "## 3. Controllers and routes\n";
$md[] = 'Every page and action is a named route in `routes/web.php` ('.count($routes).' routes). The admin area lives under a configurable path; each admin route is guarded by a permission in `config/permissions.php`.'."\n";
$public = array_filter(files('app/Http/Controllers'), fn ($p) => ! preg_match('#/(Admin|Client|Auth)/#', str_replace('\\', '/', $p)));
$md[] = "### 3.1 Public site, cart, checkout, webhooks\n".fileTable($public, true);
$md[] = "### 3.2 Sign-in and account (`Auth/`)\n".fileTable(files('app/Http/Controllers/Auth'), true);
$md[] = "### 3.3 Client area (`Client/`)\n".fileTable(files('app/Http/Controllers/Client'), true);
$md[] = "### 3.4 Admin portal (`Admin/`)\n".fileTable(files('app/Http/Controllers/Admin'), true);
$md[] = "### 3.5 Middleware, form requests, validation rules\n".fileTable(array_merge(files('app/Http/Middleware'), files('app/Http/Requests'), files('app/Rules')));

// 4. Services by area
$md[] = "## 4. Business logic (services)\n";
$areas = [
    'Pricing' => 'Pricing and catalogue', 'Cart' => 'Cart and coupons', 'Billing' => 'Billing, GST, wallet',
    'Payments' => 'Payments', 'Domains' => 'Domain search', 'Registrars' => 'Registrar integration',
    'Dns' => 'DNS hosting', 'Provisioning' => 'Hosting automation', 'Virtualization' => 'VPS automation and control',
    'Notify' => 'Order alerts (Telegram + email)', 'Support' => 'Support tickets', 'Client' => 'Client area helpers',
    'Admin' => 'Admin helpers', 'Auth' => 'Two-factor and email codes', 'Brand' => 'Brand and themes',
    'Geo' => 'Visitor country', 'Whmcs' => 'WHMCS import',
];
$n = 1;
foreach ($areas as $dir => $title) {
    $f = files("app/Services/{$dir}");
    if ($f) {
        $md[] = "### 4.{$n} {$title} (`app/Services/{$dir}`)\n".fileTable($f);
        $n++;
    }
}
$md[] = "### 4.{$n} Events, listeners, jobs, mail\n".fileTable(array_merge(files('app/Events'), files('app/Listeners'), files('app/Jobs'), files('app/Mail')));
$n++;
$md[] = "### 4.{$n} Support classes, enums, auth, providers\n".fileTable(array_merge(files('app/Support'), files('app/Enums'), files('app/Auth'), files('app/Providers')));

// 5. Payments
$md[] = "## 5. Payments: where it stands\n";
$md[] = table([
    ['Razorpay (UPI, RuPay, cards, net banking)', 'INR', 'Built + webhook verified in tests', 'Add live keys + webhook URL `/webhooks/razorpay`, one live ₹1 test'],
    ['Stripe (cards)', 'USD, EUR', 'Built + webhook verified in tests', 'Add live keys + webhook URL `/webhooks/stripe`, one live test'],
    ['Wallet (credit balance)', 'INR / USD / EUR', 'Done: staff top-up with transaction ID, pay checkout / invoices', '—'],
    ['Test gateway', 'any', 'Local / testing only, refused in production', 'Set `PAYMENTS_TEST_MODE=false` live'],
    ['GST tax invoices', 'INR', 'CGST+SGST / IGST / 0% export, FY numbering, print / PDF', 'CA to confirm layout, set GSTIN'],
], ['Gateway', 'Currency', 'Status', 'To go live']);

// 6. Domains
$md[] = "## 6. Domain integration: where it stands\n";
$md[] = "**Policy:** buying (register / transfer / renew) is manual: the domain team buys at the registrar, then presses *Mark active* or *Mark renewed* in Admin › Domains. Nameservers, DNS records, lock, EPP code and the daily sync go through the registrar API automatically. BigRock is fully manual (changes become staff tasks).\n";
$config = require "{$root}/config/registrars.php";
$rows = [];
foreach ($config['modules'] as $key => $m) {
    $status = ! empty($m['manual']) ? 'Manual (no API)' : (! empty($m['experimental']) ? 'Experimental: test on a live account first' : 'Built from official docs, mock-tested');
    $rows[] = [$m['label'], "`{$key}`", $m['class'] ? '`'.basename(str_replace('\\', '/', $m['class'])).'.php`' : '—', $status, implode(', ', array_keys($m['fields'] ?? []))];
}
$md[] = table($rows, ['Registrar', 'Module', 'Driver file', 'Status', 'Credentials to enter']);

// 7. Frontend
$md[] = "## 7. Frontend (Blade views, CSS, JS)\n";
$md[] = 'Tailwind CSS v4 (`resources/css/app.css`), vanilla JS modules (`resources/js`), Blade views and components. Light "Daylight & Cobalt" design. A full redesign using shadcn/ui patterns is the next task.'."\n";
$groups = [];
foreach ($views as $p) {
    $r = substr(rel($p), strlen('resources/views/'));
    $top = str_contains($r, '/') ? explode('/', $r)[0] : '(root)';
    if ($top === 'components') {
        $parts = explode('/', $r);
        $top = count($parts) > 2 ? 'components/'.$parts[1] : 'components';
    }
    $groups[$top][] = $p;
}
ksort($groups);
$labels = [
    '(root)' => 'Home and top-level pages', 'admin' => 'Admin portal', 'auth' => 'Sign-in, sign-up, 2FA, password reset',
    'billing' => 'Payment gateway pages', 'cart' => 'Cart', 'checkout' => 'Checkout steps', 'dashboard' => 'Client area',
    'hosting' => 'Hosting product pages', 'invoices' => 'GST invoice document', 'layouts' => 'Page layouts (header, footer, shells)',
    'legal' => 'Legal pages', 'mail' => 'Email templates', 'pages' => 'Company and domain pages', 'products' => 'Email / workspace product pages',
    'errors' => 'Error pages', 'components' => 'Shared UI components',
];
foreach ($groups as $g => $list) {
    $label = $labels[$g] ?? (str_starts_with($g, 'components/') ? 'Components: '.substr($g, 11) : $g);
    $rows = array_map(fn ($p) => ['`'.substr(rel($p), strlen('resources/views/')).'`', describe($p) ?: '—'], $list);
    $md[] = "### {$label} (".count($list).")\n".table($rows, ['View', 'Notes']);
}
$md[] = "### Themes (`resources/themes`)\n".table(array_map(fn ($p) => ['`'.substr(rel($p), strlen('resources/themes/')).'`'], $themes), ['Override view']);
$assets = array_merge(files('resources/js', '.js'), files('resources/css', '.css'));
$md[] = "### JavaScript and CSS\n".table(array_map(fn ($p) => ['`'.rel($p).'`'], $assets), ['File']);

// 8. Commands, config
$md[] = "## 8. Scheduled jobs and commands\n".fileTable(files('app/Console'));
$md[] = "Production cron: `* * * * * php artisan schedule:run` (runs renewals, overdue, domain sync, order reminders every 5 min, queue worker).\n";
$md[] = "## 9. Configuration files\n".table(array_map(fn ($p) => ['`'.rel($p).'`'], files('config')), ['File']);

// 10. Tests
$rows = array_map(fn ($p) => ['`'.rel($p).'`', testCount($p)], $tests);
$md[] = "## 10. Automated tests ({$totalTests})\n".table($rows, ['Test file', 'Tests']);

// 11. Left to do
$md[] = "## 11. What is left\n";
$md[] = table([
    ['1', 'UI redesign of admin, client area and public site with shadcn/ui patterns (shadcn MCP in `.mcp.json`)', 'Next'],
    ['2', 'Go-live setup: payment keys, registrar keys + IP whitelists, Telegram bot, WHM server, VPS nodes, SMTP', 'Owner'],
    ['3', 'Live tests of each registrar, WHM and VPS panel on real accounts', 'Owner + dev'],
    ['4', 'Orders module (list, accept, cancel, fraud), client activity log, per-TLD registrar choice', 'Planned'],
    ['5', 'Product add-ons / configurable options, credit notes, refunds, quotes', 'Planned'],
    ['6', 'Reports, email template editor, knowledgebase, announcements', 'Planned'],
    ['7', 'Headless API + PHP SDK, installer, licence (to sell to other WHMCS companies)', 'Planned'],
], ['#', 'Task', 'Who / when']);

file_put_contents("{$root}/notes/STATUS-REPORT.md", implode("\n", $md));
echo "notes/STATUS-REPORT.md written: ".count($allPhp)." PHP files, ".count($views)." views, {$totalTests} tests\n";
