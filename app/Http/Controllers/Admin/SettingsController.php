<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Rules\Gstin;
use App\Services\Brand\BrandService;
use App\Services\Brand\ThemeManager;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** White-label settings: brand, contact, GST identity and the active frontend theme. Applied site-wide at once. */
class SettingsController extends Controller
{
    public function __construct(private readonly BrandService $brand, private readonly ThemeManager $themes) {}

    public function edit(): View
    {
        return view('admin.settings', [
            'fields' => BrandService::FIELDS,
            'values' => $this->brand->values(),
            'themes' => $this->themes->available(),
            'activeTheme' => $this->themes->active(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'brand_name' => ['required', 'string', 'max:60'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'logo_url' => ['nullable', 'url:https', 'max:500'],
            'legal_name' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:300'],
            'gstin' => ['nullable', 'string', new Gstin],
            'support_email' => ['nullable', 'email', 'max:120'],
            'sales_email' => ['nullable', 'email', 'max:120'],
            'billing_email' => ['nullable', 'email', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+?\d{8,15}$/'],
            'theme' => ['sometimes', Rule::in(array_keys($this->themes->available()))],
        ], ['whatsapp.regex' => 'Digits only, with the country code, like 919876543210.']);

        if (! empty($data['gstin'])) {
            $data['gstin'] = strtoupper($data['gstin']);
        }
        $before = $this->brand->values();
        $this->brand->set(array_map(fn ($v) => $v ?? '', $data));
        Audit::log('settings.updated', null, ['changed' => array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $before)))]);

        return redirect()->route('admin.settings')->with('status', 'Saved. The whole site, emails and new invoices now use these details.');
    }
}
