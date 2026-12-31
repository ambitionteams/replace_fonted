<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PromoCode;
use App\Services\Cart\Promotions;
use App\Services\Pricing\PricingService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * /admin/coupons: promo codes for the cart (billing staff). A code takes money off the first invoice only;
 * Promotions::evaluate() decides whether it applies, on prices from PricingService.
 */
class CouponController extends Controller
{
    public function index(): View
    {
        return view('admin.coupons.index', ['coupons' => PromoCode::orderByDesc('is_active')->latest()->get()]);
    }

    public function create(PricingService $pricing): View
    {
        return view('admin.coupons.form', ['coupon' => new PromoCode(['type' => 'percent', 'is_active' => true])] + $this->options($pricing));
    }

    public function store(Request $request, PricingService $pricing): RedirectResponse
    {
        $coupon = PromoCode::create($this->validated($request, $pricing, null));
        Audit::log('coupon.created', $coupon, ['code' => $coupon->code, 'type' => $coupon->type, 'value' => $coupon->value]);

        return redirect()->route('admin.coupons')->with('status', "{$coupon->code} created.");
    }

    public function edit(PromoCode $coupon, PricingService $pricing): View
    {
        return view('admin.coupons.form', ['coupon' => $coupon] + $this->options($pricing));
    }

    public function update(Request $request, PromoCode $coupon, PricingService $pricing): RedirectResponse
    {
        $coupon->update($this->validated($request, $pricing, $coupon));
        Audit::log('coupon.updated', $coupon, ['code' => $coupon->code, 'changed' => array_keys($coupon->getChanges())]);

        return redirect()->route('admin.coupons')->with('status', "{$coupon->code} saved.");
    }

    public function destroy(PromoCode $coupon): RedirectResponse
    {
        // Codes already used stay for the order history; they are switched off instead.
        if ($coupon->used_count > 0 || $coupon->orders()->exists()) {
            $coupon->update(['is_active' => false]);
            Audit::log('coupon.deactivated', $coupon, ['code' => $coupon->code]);

            return redirect()->route('admin.coupons')->with('status', "{$coupon->code} has been used, so it was switched off instead of deleted.");
        }
        Audit::log('coupon.deleted', $coupon, ['code' => $coupon->code]);
        $coupon->delete();

        return redirect()->route('admin.coupons')->with('status', 'Code deleted.');
    }

    private function options(PricingService $pricing): array
    {
        $groups = collect($pricing->groups())->map(fn ($g) => $g['name'])->all() + [Promotions::DOMAINS => 'Domains'];

        return ['groups' => $groups, 'currencies' => array_keys($pricing->currencies())];
    }

    private function validated(Request $request, PricingService $pricing, ?PromoCode $coupon): array
    {
        $request->merge(['code' => PromoCode::normalise((string) $request->input('code'))]);
        $options = $this->options($pricing);

        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('promo_codes', 'code')->ignore($coupon?->id)],
            'description' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(PromoCode::TYPES))],
            'value' => ['required', 'numeric', 'gt:0', $request->input('type') === 'percent' ? 'max:100' : 'max:9999999'],
            'currency' => [Rule::requiredIf(fn () => $request->input('type') === 'fixed' || filled($request->input('min_subtotal'))), 'nullable', Rule::in($options['currencies'])],
            'applies_to' => ['nullable', 'array'],
            'applies_to.*' => [Rule::in(array_keys($options['groups']))],
            'min_subtotal' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['nullable', 'date', 'after:1980-01-01', 'before:2038-01-01'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at', 'after:1980-01-01', 'before:2038-01-01'],
        ], [
            'code.regex' => 'Use letters, numbers, dashes or underscores only.',
            'currency.required' => 'Pick the currency for a fixed amount or a minimum spend.',
        ]);

        // The days are Indian days: a code works from the first minute of the start day to the last minute of the end day.
        $day = fn (string $key) => filled($data[$key] ?? null) ? Carbon::parse($data[$key], 'Asia/Kolkata') : null;

        return array_merge($data, [
            'starts_at' => $day('starts_at')?->startOfDay()->utc(),
            'expires_at' => $day('expires_at')?->endOfDay()->utc(),
            'applies_to' => array_values($data['applies_to'] ?? []) ?: null,
            'once_per_client' => $request->boolean('once_per_client'),
            'is_active' => $request->boolean('is_active'),
        ]);
    }
}
