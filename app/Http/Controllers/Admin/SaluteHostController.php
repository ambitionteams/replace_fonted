<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SaluteHost\SaluteHostReport;
use App\Services\SaluteHost\SaluteHostSource;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SaluteHost reports (owner 2026-12-16): administrators read the SaluteHost database (same server, other cPanel account)
 * from this dashboard: sales by date and month, domains, hosting, VPS, WHM servers and accounts. Read-only: nothing on
 * SaluteHost is ever changed from here. The database login is entered on this page (password encrypted, write-only).
 */
class SaluteHostController extends Controller
{
    public const PERIODS = [
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'this_week' => 'This week',
        'last_7' => 'Last 7 days',
        'last_30' => 'Last 30 days',
        'this_year' => 'This year (Jan to today)',
        'custom' => 'Choose dates',
    ];

    public function __construct(private readonly SaluteHostSource $source) {}

    /** Administrators only (owner). The route map asks for staff.manage first; a custom role with it still gets 403 here. */
    private function onlyAdministrators(Request $request): void
    {
        abort_unless($request->user()?->isAdministrator(), 403);
    }

    public function index(Request $request): View
    {
        $this->onlyAdministrators($request);
        [$period, $from, $to] = $this->range($request);
        $this->source->apply();
        $error = null;
        $report = null;
        if ($this->source->ready()) {
            $error = $this->source->test();
            $report = $error === null ? (new SaluteHostReport)->build($from, $to) : null;
        }

        return view('admin.salutehost.index', [
            'form' => $this->source->form(),
            'ready' => $this->source->ready(),
            'error' => $error,
            'report' => $report,
            'period' => $period,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function connection(Request $request): RedirectResponse
    {
        $this->onlyAdministrators($request);
        $data = $request->validateWithBag('connection', [
            'salutehost_db_host' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9.\-:]+$/'],
            'salutehost_db_port' => ['required', 'integer', 'between:1,65535'],
            'salutehost_db_database' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'salutehost_db_username' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-.@]+$/'],
            'salutehost_db_password' => [$this->source->form()['password_saved'] ? 'nullable' : 'required', 'string', 'max:200'],
        ]);
        $this->source->save($data, $data['salutehost_db_password'] ?? null);
        Audit::log('salutehost.connection_saved', null, ['host' => $data['salutehost_db_host'], 'database' => $data['salutehost_db_database'], 'username' => $data['salutehost_db_username']]);

        $this->source->apply();
        $error = $this->source->test();

        return redirect()->route('admin.salutehost')->with($error ? 'error' : 'status', $error
            ? 'Saved, but the database did not answer: '.$error
            : 'Connected to the SaluteHost database (read-only).');
    }

    public function forget(Request $request): RedirectResponse
    {
        $this->onlyAdministrators($request);
        $this->source->forget();
        Audit::log('salutehost.connection_removed');

        return redirect()->route('admin.salutehost')->with('status', 'SaluteHost database login removed.');
    }

    /** @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable} */
    private function range(Request $request): array
    {
        $period = array_key_exists((string) $request->query('period'), self::PERIODS) ? (string) $request->query('period') : 'this_month';
        $now = CarbonImmutable::now();
        [$from, $to] = match ($period) {
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            'this_week' => [$now->startOfWeek(), $now],
            'last_7' => [$now->subDays(6), $now],
            'last_30' => [$now->subDays(29), $now],
            'this_year' => [$now->startOfYear(), $now],
            'custom' => [$this->date($request->query('from')) ?? $now->startOfMonth(), $this->date($request->query('to')) ?? $now],
            default => [$now->startOfMonth(), $now],
        };
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$period, $from->startOfDay(), $to->endOfDay()];
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        try {
            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('Y-m-d', $value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
