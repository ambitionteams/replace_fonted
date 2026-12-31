<?php

namespace App\Console\Commands;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Whmcs\WhmcsImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * php artisan whmcs:verify [--client=email or WHMCS client id] [--credit]
 *
 * Read-only check after an import: what WHMCS has (with the same filters the import uses) next to what is here.
 * With --client it compares one client's services, domains, invoices and tickets; with --credit it lists every WHMCS
 * credit balance (the wallet opening balances) with the WHMCS credit log that made it. Changes nothing.
 */
class WhmcsVerify extends Command
{
    protected $signature = 'whmcs:verify {--client= : One client: email or WHMCS client id}
        {--credit : List WHMCS credit balances and where each came from}';

    protected $description = 'Compare the WHMCS database with what was imported (read-only)';

    private const INVOICE_STATUSES = ['paid', 'unpaid', 'refunded'];

    public function handle(WhmcsImporter $importer): int
    {
        $check = $importer->check();
        if (! $check['ok']) {
            $this->error('Cannot read the WHMCS database: '.$check['error']);

            return self::FAILURE;
        }
        $src = $importer->source();

        if ($this->option('credit')) {
            return $this->credit($src);
        }
        if ($client = $this->option('client')) {
            return $this->client($src, trim((string) $client));
        }

        $in = fn (string $col, array $values) => 'LOWER('.$col.') IN (\''.implode("','", $values).'\')';
        $mapped = array_keys($importer->productMap());
        $whmcsLiveServices = $src->table('tblhosting')->whereRaw($in('domainstatus', WhmcsImporter::SERVICE_STATUSES));
        $tickets = $src->table('tbltickets');
        if ($src->getSchemaBuilder()->hasColumn('tbltickets', 'merged_ticket_id')) {
            $tickets->where('merged_ticket_id', 0);
        }
        $merged = DB::table('whmcs_client_aliases')->count();

        $rows = [
            ['Clients', $src->table('tblclients')->count(), User::whereNotNull('legacy_whmcs_client_id')->count() + $merged,
                "here = accounts + {$merged} merged (same email); a client with no email is not imported"],
            ['Services (active / suspended)', (clone $whmcsLiveServices)->count(), Service::whereNotNull('legacy_whmcs_service_id')->whereIn('status', ['active', 'suspended'])->count(),
                'of which WHMCS products not mapped to a plan: '.(clone $whmcsLiveServices)->whereNotIn('packageid', $mapped ?: [0])->count()],
            ['Domains (live)', $src->table('tbldomains')->whereRaw($in('status', WhmcsImporter::DOMAIN_STATUSES))->count(), Domain::whereNotNull('legacy_whmcs_domain_id')->where('status', '!=', 'cancelled')->count(),
                'active, pending transfer, grace, redemption'],
            ['Invoices (paid / unpaid / refunded)', $src->table('tblinvoices')->whereRaw($in('status', self::INVOICE_STATUSES))->count(), Invoice::whereNotNull('legacy_whmcs_invoice_id')->where('status', '!=', 'cancelled')->count(),
                'cancelled and draft are left out'],
        ];
        foreach (self::INVOICE_STATUSES as $status) {
            $rows[] = ['  '.ucfirst($status).' invoices', $src->table('tblinvoices')->whereRaw('LOWER(status) = ?', [$status])->count(),
                Invoice::whereNotNull('legacy_whmcs_invoice_id')->where('status', $status)->count(), ''];
        }
        $rows[] = ['  Paid invoices: total amount', number_format((float) $src->table('tblinvoices')->whereRaw('LOWER(status) = ?', ['paid'])->sum('total'), 2),
            number_format((float) Invoice::whereNotNull('legacy_whmcs_invoice_id')->where('status', 'paid')->sum('total'), 2), 'all currencies added together'];
        $rows[] = ['Payments', $src->table('tblaccounts as a')->join('tblinvoices as i', 'i.id', '=', 'a.invoiceid')->where('a.amountin', '>', 0)
            ->whereRaw($in('i.status', self::INVOICE_STATUSES))->count(), Payment::where('gateway', 'whmcs')->count(), 'payments of imported invoices'];
        if ($src->getSchemaBuilder()->hasTable('tblorders')) {
            $rows[] = ['Orders', $src->table('tblorders')->count(), Order::whereNotNull('legacy_whmcs_order_id')->count(), 'every status; an order of a client not imported is skipped'];
        }
        $rows[] = ['Tickets', $tickets->count(), Ticket::whereNotNull('legacy_whmcs_ticket_id')->count(), 'clients and guests (merged tickets are part of the one they merged into)'];

        $this->table(['What', 'WHMCS', 'Here', 'Difference', 'Note'], collect($rows)->map(function ($r) {
            $diff = is_int($r[1]) && is_int($r[2]) ? $r[2] - $r[1] : '';

            return [$r[0], is_int($r[1]) ? number_format($r[1]) : $r[1], is_int($r[2]) ? number_format($r[2]) : $r[2], $diff === 0 ? 'OK' : ($diff === '' ? '' : sprintf('%+d', $diff)), $r[3]];
        })->all());
        $open = $src->table('tblinvoices as i')->whereRaw('LOWER(i.status) = ?', ['unpaid'])
            ->whereExists(fn ($q) => $q->from('tblinvoiceitems as t')->whereColumn('t.invoiceid', 'i.id')->whereIn('t.type', ['Invoice', 'AddFunds']))->count();
        if ($open) {
            $this->line("Unpaid invoices left out on purpose: {$open} open \"pay all\" or \"add funds\" invoices of WHMCS (clients do both here again).");
        }
        $this->unfinished($src);
        $this->logins($src);
        $this->line('Check one client in detail: php artisan whmcs:verify --client=their@email.com');

        return self::SUCCESS;
    }

    private function client($src, string $key): int
    {
        $row = ctype_digit($key)
            ? $src->table('tblclients')->where('id', (int) $key)->first()
            : $src->table('tblclients')->whereRaw('LOWER(TRIM(email)) = ?', [strtolower($key)])->first();
        if (! $row) {
            $this->error("No WHMCS client {$key}.");

            return self::FAILURE;
        }
        $aliasUser = DB::table('whmcs_client_aliases')->where('legacy_whmcs_client_id', $row->id)->value('user_id');
        $user = User::where('legacy_whmcs_client_id', $row->id)->first() ?? ($aliasUser ? User::find($aliasUser) : null);
        $this->line("WHMCS client {$row->id}: {$row->firstname} {$row->lastname} <{$row->email}>, status {$row->status}");
        $this->line($user ? "Here: Client #{$user->client_number}, {$user->name} <{$user->email}>, status {$user->status}".($aliasUser ? ' (merged: same email)' : '') : 'Here: NOT imported');
        if (! $user) {
            return self::SUCCESS;
        }
        $in = fn (string $col, array $values) => 'LOWER('.$col.') IN (\''.implode("','", $values).'\')';

        $this->table(['What', 'WHMCS', 'Here'], [
            ['Services (active / suspended)', $src->table('tblhosting')->where('userid', $row->id)->whereRaw($in('domainstatus', WhmcsImporter::SERVICE_STATUSES))->count(),
                $user->services()->whereIn('status', ['active', 'suspended'])->count()],
            ['Domains (live)', $src->table('tbldomains')->where('userid', $row->id)->whereRaw($in('status', WhmcsImporter::DOMAIN_STATUSES))->count(),
                $user->domains()->whereNotIn('status', ['cancelled', 'expired'])->count()],
            ['Invoices (paid / unpaid / refunded)', $src->table('tblinvoices')->where('userid', $row->id)->whereRaw($in('status', self::INVOICE_STATUSES))->count(),
                Invoice::where('user_id', $user->id)->whereNotNull('legacy_whmcs_invoice_id')->count()],
            ['Tickets', $src->table('tbltickets')->where('userid', $row->id)->count(), Ticket::where('user_id', $user->id)->whereNotNull('legacy_whmcs_ticket_id')->count()],
            ['Credit / wallet', number_format((float) ($row->credit ?? 0), 2), number_format((float) $user->wallet_balance, 2)],
        ]);
        $this->line('A merged client (same email) adds its own records to this account, so "Here" can be higher.');

        return self::SUCCESS;
    }
    /**
     * Every WHMCS client with a credit balance: that balance is the wallet opening balance here. The WHMCS credit log
     * (tblcredit) shows how it was made: overpayment, refund to credit, "Add Funds" invoice, or added by an admin there.
     */
    private function credit(\Illuminate\Database\ConnectionInterface $src): int
    {
        $clients = $src->table('tblclients')->where('credit', '>', 0)->orderByDesc('credit')->get(['id', 'firstname', 'lastname', 'email', 'credit']);
        if ($clients->isEmpty()) {
            $this->info('No WHMCS client has a credit balance.');

            return self::SUCCESS;
        }
        $hasLog = $src->getSchemaBuilder()->hasTable('tblcredit');
        $log = $hasLog ? $src->table('tblcredit')->whereIn('clientid', $clients->pluck('id'))->orderByDesc('id')->get()->groupBy('clientid') : collect();
        $here = User::whereIn('legacy_whmcs_client_id', $clients->pluck('id'))->get(['id', 'legacy_whmcs_client_id', 'client_number', 'wallet_balance', 'wallet_currency'])->keyBy('legacy_whmcs_client_id');

        $this->table(['WHMCS ID', 'Client', 'WHMCS credit', 'Wallet here', 'How WHMCS made it (latest first, from its credit log)'],
            $clients->map(function ($c) use ($log, $here) {
                $lines = ($log[$c->id] ?? collect())->take(3)->map(fn ($l) => substr((string) $l->date, 0, 10).' '
                    .number_format((float) $l->amount, 2).' '.\Illuminate\Support\Str::limit(trim(strip_tags((string) $l->description)), 60))->implode(' | ');
                $user = $here[$c->id] ?? null;

                return [$c->id, trim("{$c->firstname} {$c->lastname}")." <{$c->email}>", number_format((float) $c->credit, 2),
                    $user ? number_format((float) $user->wallet_balance, 2).' '.$user->wallet_currency : 'not imported', $lines ?: 'no credit log in WHMCS'];
            })->all());
        $this->line($clients->count().' clients, total WHMCS credit '.number_format((float) $clients->sum('credit'), 2).' (all currencies added together).');
        $this->line('This is the "Credit Balance" WHMCS shows on each client\'s Summary page. It was not added by this app; the wallet only carries it over.');
        if (! $hasLog) {
            $this->warn('WHMCS has no tblcredit table, so the reason for each balance cannot be shown.');
        }

        return self::SUCCESS;
    }

    /**
     * Work staff must finish in WHMCS before it is closed: a service still Pending there does not come over, so an order for
     * it would be paid with nothing behind it, and a paid renewal nobody placed at the registrar lets the domain expire.
     */
    private function unfinished(\Illuminate\Database\ConnectionInterface $src): void
    {
        $lines = fn (array $types, string $table) => $src->table('tblinvoiceitems as t')->join('tblinvoices as i', 'i.id', '=', 't.invoiceid')->join($table.' as r', 'r.id', '=', 't.relid')
            ->whereIn('t.type', $types)->whereRaw('LOWER(i.status) IN (?, ?)', ['paid', 'unpaid']);
        $row = fn (string $what) => fn ($r) => [$what, $r->domain, $r->client, $r->invoice, $r->status];
        $columns = ['r.id', 'r.domain', 'i.userid as client', 'i.id as invoice', 'i.status'];
        $found = $lines(['Hosting'], 'tblhosting')->whereRaw('LOWER(r.domainstatus) = ?', ['pending'])->orderBy('i.id')->get($columns)->map($row('Service not set up (does not come over)'))
            ->concat($lines(['Domain', 'DomainRegister', 'DomainTransfer'], 'tbldomains')->whereRaw('LOWER(r.status) IN (?, ?)', ['pending', 'pending registration'])->orderBy('i.id')->get($columns)->map($row('Domain not registered')))
            ->concat($lines(['Domain'], 'tbldomains')->whereRaw('LOWER(i.status) = ?', ['paid'])->where('i.datepaid', '>=', now()->subDays(90)->toDateString())
                ->whereRaw('LOWER(r.status) IN (?, ?, ?)', ['active', 'grace', 'redemption'])->orderBy('i.id')->get([...$columns, 'i.duedate', 'r.expirydate'])
                // Renewed: the expiry date lies a year or more after the date the invoice was for.
                ->filter(fn ($r) => ! str_starts_with((string) $r->expirydate, '0000') && strtotime((string) $r->expirydate) < strtotime($r->duedate.' +180 days'))->map($row('Renewal paid, not placed at the registrar')));
        if ($found->isEmpty()) {
            return;
        }
        $this->warn($found->count().' '.str('order')->plural($found->count()).' not finished in WHMCS. Finish or cancel them there and sync again before you press "WHMCS is closed".');
        $this->table(['What', 'Name', 'WHMCS client', 'WHMCS invoice', 'Invoice is'], $found->all());
    }

    /** WHMCS 8 lets a client sign in with another email than the profile email; here the profile email is the login. */
    private function logins(\Illuminate\Database\ConnectionInterface $src): void
    {
        $schema = $src->getSchemaBuilder();
        if (! $schema->hasTable('tblusers') || ! $schema->hasTable('tblusers_clients')) {
            return;
        }
        $rows = $src->table('tblusers_clients as uc')->join('tblusers as u', 'u.id', '=', 'uc.auth_user_id')->join('tblclients as c', 'c.id', '=', 'uc.client_id')
            ->where('uc.owner', 1)->whereRaw('LOWER(TRIM(u.email)) <> LOWER(TRIM(c.email))')->orderBy('c.id')->get(['c.id', 'c.email', 'u.email as login']);
        if ($rows->isEmpty()) {
            $this->line('Login emails: every client signs in with the same email here as in WHMCS.');

            return;
        }
        $this->warn($rows->count().' '.str('client')->plural($rows->count()).' sign in to WHMCS with another email. Here the login is the profile email: tell them, or change the profile email in WHMCS (a change made here is overwritten by the next sync until WHMCS is closed).');
        $this->table(['WHMCS client', 'Login in WHMCS', 'Login here'], $rows->map(fn ($r) => [$r->id, $r->login, $r->email])->all());
    }
}
