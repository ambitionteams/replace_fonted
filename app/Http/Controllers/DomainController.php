<?php

namespace App\Http\Controllers;

use App\Services\Domains\DomainAvailability;
use App\Services\Pricing\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DomainController extends Controller
{
    /**
     * GET /domains/check?domain=example.in   -> that domain
     * GET /domains/check?domain=example      -> the name across featured TLDs
     * JSON only; the /domains page (Phase 3) renders results client-side.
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

        $results = array_map(function (string $d) use ($availability, $pricing) {
            $r = $availability->check($d);
            if ($r['tld']) {
                $r['register'] = $pricing->tldAmounts($r['tld'], 'register');
                $r['renew'] = $pricing->tldAmounts($r['tld'], 'renew');
            }

            return $r;
        }, array_slice($targets, 0, 12));

        return response()->json([
            'query' => $domain,
            'currency' => $pricing->currency(),
            'results' => $results,
        ]);
    }
}
