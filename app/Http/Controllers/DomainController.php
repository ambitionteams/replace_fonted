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

    /**
     * GET /domains/check?domain=example.in   -> that domain
     * GET /domains/check?domain=example      -> the name across featured TLDs (checked concurrently)
     * JSON only; the search component renders results client-side.
     */
    public function check(Request $request, DomainAvailability $availability, PricingService $pricing): JsonResponse
    {
        $request->validate(['domain' => ['required', 'string', 'max:253']]);

        $domain = DomainAvailability::normalise($request->string('domain'));
        if (! $domain) {
            return response()->json(['message' => 'Use letters, numbers and hyphens only, like mybrand.in.'], 422);
        }

        $targets = str_contains($domain, '.')
            ? [$domain]
            : array_map(fn ($t) => $domain.'.'.$t['tld'], $pricing->tlds(featuredOnly: true));

        $results = array_map(function (array $r) use ($pricing) {
            if ($r['tld']) {
                $r['register'] = $pricing->tldAmounts($r['tld'], 'register');
                $r['renew'] = $pricing->tldAmounts($r['tld'], 'renew');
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
