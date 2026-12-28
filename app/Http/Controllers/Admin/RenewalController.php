<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\ExpiryReminder;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\ExpiryReminders;
use App\Support\AdminTable;
use App\Support\Audit;
use App\Support\WhmcsSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Renewals (owner 2026-12-28): what expires soon, what has expired, and which expiry email each client got. */
class RenewalController extends Controller
{
    public const VIEWS = ['upcoming' => 'Expiring in 15 days', 'expired' => 'Expired in the last 30 days', 'sent' => 'Emails sent'];

    public function __construct(private readonly ExpiryReminders $reminders) {}

    public function index(Request $request): View
    {
        $view = array_key_exists((string) $request->query('view'), self::VIEWS) ? (string) $request->query('view') : 'upcoming';
        $q = trim((string) $request->query('q'));
        $perPage = AdminTable::perPage($request, 25);
        $page = ($view === 'sent' ? $this->sent($q) : $this->items($view, $q))->paginate($perPage)->withQueryString();

        $records = $last = collect();
        if ($view !== 'sent') {
            $ids = fn (string $type) => collect($page->items())->where('type', $type)->pluck('id');
            $records = collect([
                'domain' => Domain::with('user')->findMany($ids('domain'))->keyBy('id'),
                'service' => Service::with('user')->findMany($ids('service'))->keyBy('id'),
            ]);
            $last = ExpiryReminder::where(fn ($w) => $w->where('item_type', 'domain')->whereIn('item_id', $ids('domain')))
                ->orWhere(fn ($w) => $w->where('item_type', 'service')->whereIn('item_id', $ids('service')))
                ->orderBy('id')->get()->keyBy(fn (ExpiryReminder $r) => $r->item_type.':'.$r->item_id);
        }

        return view('admin.renewals', [
            'view' => $view, 'q' => $q, 'page' => $page, 'records' => $records, 'last' => $last,
            'perPage' => $perPage, 'perPageOptions' => AdminTable::perPageOptions(),
            'canInvoice' => $request->user()->hasPermission('invoices.manage'),
            'enabled' => $this->reminders->enabled(),
            'whmcs' => $this->reminders->includesWhmcs(),
            'whmcsClosed' => WhmcsSync::closed(),
            'dueOwn' => $this->reminders->due(false)->count(),
            'dueAll' => $this->reminders->due(true)->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['nullable', 'boolean'], 'whmcs' => ['nullable', 'boolean']]);
        $enabled = (bool) ($data['enabled'] ?? false);
        $whmcs = (bool) ($data['whmcs'] ?? false);
        $this->reminders->configure($enabled, $whmcs);
        Audit::log('renewals.emails_updated', null, ['enabled' => $enabled, 'whmcs_clients' => $whmcs]);

        return redirect()->route('admin.renewals')->with('status', 'Saved. Expiry emails are '.($enabled ? 'on' : 'off').'.');
    }

    private function items(string $view, string $q)
    {
        $today = ExpiryReminders::today();
        [$from, $to] = $view === 'expired' ? [$today->copy()->subDays(30), $today->copy()->subDay()] : [$today, $today->copy()->addDays(15)];
        $like = '%'.addcslashes($q, '%_\\').'%';

        $domains = Domain::query()->withoutPendingRenewal()->whereIn('status', ['active', 'expired'])
            ->whereDate('expires_at', '>=', $from)->whereDate('expires_at', '<=', $to)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', $like)->orWhereIn('user_id', $this->clients($q))))
            ->selectRaw("'domain' as type, id, expires_at as due_at");
        $services = Service::query()->whereIn('status', ['active', 'suspended'])
            ->whereDate('next_due_at', '>=', $from)->whereDate('next_due_at', '<=', $to)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('domain', 'like', $like)->orWhereIn('user_id', $this->clients($q))))
            ->selectRaw("'service' as type, id, next_due_at as due_at");

        return DB::query()->fromSub($domains->toBase()->unionAll($services->toBase()), 'items')
            ->orderBy('due_at', $view === 'expired' ? 'desc' : 'asc')->orderBy('type')->orderBy('id');
    }

    /** Clients matching the search themselves: User::search() also finds a client by one domain, which would list all their items. */
    private function clients(string $q)
    {
        $like = '%'.addcslashes($q, '%_\\').'%';

        return User::query()->search($q)->select('id')->when(! preg_match('/^#?\d+$/', $q), fn ($w) => $w->where(fn ($x) => $x
            ->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('company', 'like', $like)->orWhere('phone', 'like', $like)));
    }

    private function sent(string $q)
    {
        $like = '%'.addcslashes($q, '%_\\').'%';

        return ExpiryReminder::with('user')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('item_name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhereIn('user_id', $this->clients($q))))
            ->latest('id');
    }
}
