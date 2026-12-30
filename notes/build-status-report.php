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

$md[] = "# AmbitionHost Platform: Work Status Report\n\n{$today} · branch `main` · GitHub `ambitionteams/replace_fonted`\n";
$md[] = "This report lists every part of the project, how far it has reached, and every file with one line on what it does. It is generated from the code (`notes/build-status-report.php`), so the file lists are complete. For requirements and open questions see `notes/SRS.md`.\n";

$md[] = "## 1. Summary\n";
$md[] = table([
    ['PHP files in `app/`', count($allPhp)],
    ['Blade views (`resources/views`)', count($views)],
    ['Theme override views (`resources/themes`)', count($themes)],
    ['Database migrations', count($migrations)],
    ['Routes (web + webhooks + admin + client)', count($routes)],
    ['Automated tests', "{$totalTests} tests in ".count($tests).' files'],
], ['Item', 'Count']);

$md[] = "No percentages: a percentage is a guess. Each area says what was proven here, and what only the live site can prove.\n";
$md[] = table([
    ['Database', 'Automated tests on SQLite and on MariaDB', 'Backup before each migrate'],
    ['Pricing and catalogue', 'Automated tests: terms, currencies, no tax text on public pages', 'Owner reads the prices once'],
    ['Public website', 'Every internal link opened; pages at 1366 and 360 px', '—'],
    ['Cart, checkout, orders', 'Automated tests: payment, Accept, Active; coupons; one cart = one order', 'One real order of each kind'],
    ['Payments: USDT', 'Automated tests, and a real payment by the owner', 'A small TRC20 payment'],
    ['Payments: Razorpay, Stripe, Dodo', 'Automated tests with signed webhooks', 'One small real payment on each gateway in use'],
    ['Invoices, wallet, refunds', 'Automated tests; partly paid and double payments covered', 'CA confirms the GST display'],
    ['Hosting set-up, suspend, unsuspend', 'Automated tests against a fake WHM', 'One or two real accounts first'],
    ['Domains and registrars', 'Automated tests with recorded answers', 'One nameserver change per registrar in use'],
    ['VPS panels', 'Automated tests with recorded answers', 'One real server per panel in use'],
    ['Client area, admin, staff roles', 'Automated tests: another client gets 404, missing permission 403', '—'],
    ['Login security', 'Automated tests: captcha, two-step, sessions end after a password change', '—'],
    ['WHMCS import and closing', 'Automated tests with a made-up WHMCS database', 'Full sync and `whmcs:verify` on the live data, then the steps in `WHMCS-MIGRATION.md` 9'],
    ['AI assistants (MCP)', 'Automated tests', 'Switched off for now (owner)'],
], ['Area', 'Proven here', 'Only the live site can prove']);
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
    ['USDT (TRC20, BEP20)', 'USDT', 'Built, one real payment confirmed', 'A small TRC20 payment'],
    ['Invoices', 'INR / USD / EUR', 'GST and normal invoice, one line 18.00% GST, PDF', 'CA to confirm the GST display'],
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
$md[] = 'Tailwind CSS v4 (`resources/css/app.css`), vanilla JS modules (`resources/js`), Blade views and components. Light "Daylight & Cobalt" design.'."\n";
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
$md[] = "Production cron: `* * * * * php artisan schedule:run` (expiry mails, overdue, domain sync, WHMCS sync, USDT, order reminders, queue worker).\n";
$md[] = "## 9. Configuration files\n".table(array_map(fn ($p) => ['`'.rel($p).'`'], files('config')), ['File']);

// 10. Tests
$rows = array_map(fn ($p) => ['`'.rel($p).'`', testCount($p)], $tests);
$md[] = "## 10. Automated tests ({$totalTests})\n".table($rows, ['Test file', 'Tests']);

// 11. Left to do
$md[] = "## 11. What is left\n";
$md[] = table([
    ['1', 'Live checks from the table in section 1', 'Owner + developer'],
    ['2', 'Closing WHMCS: `WHMCS-MIGRATION.md` step 9', 'Owner + developer'],
    ['3', 'Permanent audit log on a subdomain', 'Planned'],
    ['4', 'WHMCS features that are not here: database backup command, old ticket attachments, mail replies into tickets, saved replies and private staff notes, disk / bandwidth usage of cPanel accounts, extra contacts per client, announcements', 'Owner decides'],
], ['#', 'Task', 'Who']);
file_put_contents("{$root}/notes/STATUS-REPORT.md", implode("\n", $md));
echo "notes/STATUS-REPORT.md written: ".count($allPhp)." PHP files, ".count($views)." views, {$totalTests} tests\n";
