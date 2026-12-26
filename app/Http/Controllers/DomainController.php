<?php

namespace App\Http\Controllers;

use App\Services\Domains\DomainAvailability;
use App\Services\Pricing\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DomainController extends Controller
{
    /** GET /domains: search + full TLD price table. */
    public function index(PricingService $pricing): View
    {
        return view('pages.domains', ['tlds' => $pricing->tlds()]);
    }

    /** The price list of every extension on its own address (it is also a section of the domain page). */
    public function pricing(PricingService $pricing): View
    {
        return view('pages.domain-pricing', ['tlds' => $pricing->tlds()]);
    }

    /**
     * GET /domains/check?domain=example.in   -> that domain first, then the same name on the other featured TLDs
     * GET /domains/check?domain=example      -> the name across featured TLDs (checked concurrently)
     * JSON only; the search component renders results client-side (results.0 is the exact match).
     */
    public function check(Request $request, DomainAvailability $availability, PricingService $pricing): JsonResponse
    {
        $request->validate(['domain' => ['required', 'string', 'max:253']]);

        $domain = DomainAvailability::normalise($request->string('domain'));
        if (! $domain) {
            return response()->json(['message' => 'Use letters, numbers and hyphens only, like mybrand.in.'], 422);
        }

        $featured = array_column($pricing->tlds(featuredOnly: true), 'tld');
        if (str_contains($domain, '.')) {
            // Suggest the same name on the other featured extensions (not for sub-domains like shop.brand.in).
            $base = ($availability->split($domain) ?? [explode('.', $domain)[0]])[0];
            $targets = array_values(array_unique([$domain, ...(str_contains($base, '.') ? [] : array_map(fn ($t) => $base.'.'.$t, $featured))]));
        } else {
            $targets = array_map(fn ($t) => $domain.'.'.$t, $featured);
        }

        $results = array_map(function (array $r) use ($pricing) {
            if ($r['tld']) {
                $r['register'] = $pricing->tldAmounts($r['tld'], 'register');
                $r['renew'] = $pricing->tldAmounts($r['tld'], 'renew');
                $r['transfer'] = $pricing->tldAmounts($r['tld'], 'transfer');
                $r['min_years'] = $pricing->tldYears($r['tld'])[0];
            }

            return $r;
        }, $availability->checkMany(array_slice($targets, 0, 12)));

        return response()->json([
            'query' => $domain,
            'currency' => $pricing->currency(),
            'results' => $results,
        ]);
    }
}
