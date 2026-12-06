<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Global client-area search over the signed-in client's own services, domains, invoices and tickets. */
class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $q = Str::limit(trim((string) $request->query('q', '')), 80, '');
        $user = $request->user();
        $results = ['services' => collect(), 'domains' => collect(), 'invoices' => collect(), 'tickets' => collect()];

        if (mb_strlen($q) >= 2) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
            $digits = ltrim(preg_replace('/\D/', '', $q), '0');

            $results['services'] = $user->services()->where(fn ($w) => $w->where('domain', 'like', $like)->orWhere('plan_slug', 'like', $like)
                ->orWhere('username', 'like', $like)->orWhere('group', 'like', $like))->latest()->take(10)->get();
            $results['domains'] = $user->domains()->where('name', 'like', $like)->orderBy('name')->take(10)->get();
            $results['invoices'] = $user->invoices()->billable()->where(fn ($w) => $w->where('number', 'like', $like)
                ->when($digits !== '' && strlen($digits) <= 9, fn ($w) => $w->orWhere('id', (int) $digits)))->latest('id')->take(10)->get();
            $results['tickets'] = $user->tickets()->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('subject', 'like', $like))
                ->latest('last_reply_at')->take(10)->get();
        }

        return view('dashboard.search', ['q' => $q, 'results' => $results, 'total' => collect($results)->sum->count()]);
    }
}
