<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** /dashboard: KPI cards, service quick actions (SSO, webmail, VPS), domain quick-renew, recent invoices and tickets. */
class DashboardController extends Controller
{
    public function __invoke(Request $request, BillingService $billing): View
    {
        $user = $request->user();
        $soon = now()->addDays(30);
        $unpaid = $user->invoices()->billable()->where('status', 'unpaid')->orderBy('due_at')->get();
        $domains = $user->domains()->whereIn('status', ['active', 'pending_transfer', 'expired'])->get();

        return view('dashboard.index', [
            'user' => $user,
            'kpi' => [
                'services' => $user->services()->where('status', 'active')->count(),
                'suspended' => $user->services()->where('status', 'suspended')->count(),
                'domains' => $domains->whereIn('status', ['active', 'pending_transfer'])->count(),
                'expiring' => $domains->filter(fn ($d) => $d->status === 'expired' || ($d->status === 'active' && $d->expires_at && $d->expires_at->lte($soon)))->count(),
                'unpaid' => $unpaid->count(),
                'overdue' => $unpaid->filter(fn ($i) => $i->due_at->isPast() && ! $i->due_at->isToday())->count(),
                'tickets' => $user->tickets()->where('status', '!=', 'closed')->count(),
                'awaiting' => $user->tickets()->where('status', 'answered')->count(),
            ],
            // Never summed across currencies.
            'unpaidTotals' => $unpaid->groupBy('currency')->map(fn ($g) => round((float) $g->sum(fn ($i) => $i->balance()), 2)),
            'billingCurrency' => $billing->currencyFor($user),
            'services' => $user->services()->with('server', 'vpsNode')->whereIn('status', ['active', 'suspended', 'pending'])
                ->orderByRaw("case status when 'active' then 0 when 'suspended' then 1 else 2 end")->latest()->take(6)->get(),
            'renewable' => $domains->filter(fn ($d) => in_array($d->status, ['active', 'expired'], true) && $d->expires_at && $d->expires_at->lte(now()->addDays(60)))
                // Only what can be renewed now: not long expired, not already paid.
                ->sortBy('expires_at')->lazy()->filter(fn ($d) => $d->renewal()['open'])->take(5)->collect()->values(),
            'invoices' => $user->invoices()->billable()->latest('id')->take(5)->get(),
            'tickets' => $user->tickets()->latest('last_reply_at')->take(5)->get(),
        ]);
    }
}
