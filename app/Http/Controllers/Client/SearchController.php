<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Support\ClientSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Global client-area search over the signed-in client's own services, domains, invoices and tickets. */
class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $q = ClientSearch::term($request->query('q'));
        $user = $request->user();
        $results = ['services' => collect(), 'domains' => collect(), 'invoices' => collect(), 'tickets' => collect()];

        if (mb_strlen($q) >= 2) {
            $results['services'] = ClientSearch::services($user->services(), $q, $user)->latest()->take(10)->get();
            $results['domains'] = ClientSearch::domains($user->domains(), $q)->orderBy('name')->take(10)->get();
            $results['invoices'] = ClientSearch::invoices($user->invoices()->where('type', '!=', 'mass_pay'), $q)->latest('id')->take(10)->get();
            $results['tickets'] = ClientSearch::tickets($user->tickets(), $q)->latest('last_reply_at')->take(10)->get();
        }

        return view('dashboard.search', ['q' => $q, 'results' => $results, 'total' => collect($results)->sum->count()]);
    }
}
