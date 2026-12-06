<?php

namespace App\Http\Controllers;

use App\Services\Pricing\PricingService;
use Illuminate\View\View;

/** Renders every hosting product page from PricingService (plans) + config/ambition.php (copy). */
class ProductController extends Controller
{
    public function show(string $group, PricingService $pricing): View
    {
        $meta = $pricing->group($group);
        $plans = $pricing->plans($group);
        abort_if(! $meta || ! $plans, 404);

        return view('products.show', [
            'group' => $group,
            'meta' => $meta,
            'copy' => config("ambition.products.{$group}", []),
            'plans' => $plans,
        ]);
    }
}
