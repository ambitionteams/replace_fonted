<?php

namespace App\Services\Brand;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * White-label brand engine. Settings saved at /admin/settings (site_settings table) overlay the defaults in
 * config/ambition.php at boot, so every view, email and GST invoice that reads config('ambition.*') follows them
 * with no code change. Cached forever; SiteSetting saves flush the cache.
 *
 * Frontend views never query settings directly: they read config('ambition.*') (or BrandService::get()).
 */
class BrandService
{
    private const CACHE_KEY = 'site_settings.v1';

    /** setting key => [config path it overrides, label, input type] */
    public const FIELDS = [
        'brand_name' => ['ambition.brand', 'Company / brand name', 'text'],
        'tagline' => ['ambition.tagline', 'Tagline', 'text'],
        'logo_url' => ['ambition.logo_url', 'Logo URL (SVG or PNG, leave empty for the built-in mark)', 'url'],
        'legal_name' => ['ambition.legal_name', 'GST invoice: company name', 'text'],
        'gstin' => ['ambition.gstin', 'GST invoice: our GSTIN', 'text'],
        'address' => ['ambition.address', 'GST invoice: address (clients with a GSTIN)', 'textarea'],
        'invoice_address' => ['ambition.invoice_address', 'Normal invoice: address (clients without a GSTIN)', 'textarea'],
        'support_email' => ['ambition.contact.support_email', 'Support email', 'email'],
        'sales_email' => ['ambition.contact.sales_email', 'Sales email', 'email'],
        'phone' => ['ambition.contact.phone', 'Phone', 'text'],
        'whatsapp' => ['ambition.contact.whatsapp', 'Support WhatsApp (digits with country code)', 'text'],
        'sales_whatsapp' => ['ambition.contact.sales_whatsapp', 'Sales WhatsApp (digits with country code)', 'text'],
        'theme' => ['ambition.theme', 'Active frontend theme', 'theme'],
        'admin_path' => ['admin.path', 'Admin URL path', 'admin_path'],
        'nameservers' => ['billing.nameservers', 'Default nameservers', 'list'],
    ];

    private ?array $settings = null;

    private ?array $defaults = null;

    /** config('ambition') as loaded, before any overlay (page copy that names the brand). */
    private ?array $copy = null;

    /** @return array<string, string> saved settings only (empty when the table is missing or empty) */
    public function saved(): array
    {
        if ($this->settings !== null) {
            return $this->settings;
        }

        try {
            return $this->settings = Cache::rememberForever(self::CACHE_KEY, fn () => SiteSetting::pluck('value', 'key')
                ->filter(fn ($v) => $v !== null && $v !== '')->all());
        } catch (Throwable) {
            return []; // before migrations, or the database is unreachable: config defaults still render the site
        }
    }

    public function get(string $key): mixed
    {
        return config(self::FIELDS[$key][0] ?? $key);
    }

    /** Current value of every field (saved setting or config default), for the admin form. */
    public function values(): array
    {
        return array_map(fn ($field) => config($field[0]), self::FIELDS);
    }

    /** Saves the given fields (empty string = back to the default) and applies them immediately. */
    public function set(array $values): void
    {
        foreach (array_intersect_key($values, self::FIELDS) as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => is_string($value) ? trim($value) : $value]);
        }
        $this->flush();
        $this->apply();
    }

    /** Overlays saved settings on config. Called from AppServiceProvider::boot() and after every save. */
    public function apply(): void
    {
        $defaults = $this->defaults();
        $this->copy ??= (array) config('ambition');

        // Page copy in config/ambition.php that names the default brand follows a renamed brand.
        $brand = $this->saved()['brand_name'] ?? $defaults['brand_name'];
        config(['ambition' => $brand !== $defaults['brand_name'] && $defaults['brand_name']
            ? $this->rename($this->copy, (string) $defaults['brand_name'], (string) $brand)
            : $this->copy]);

        foreach (self::FIELDS as $key => [$path, , $type]) {
            $value = $this->saved()[$key] ?? $defaults[$key];
            if ($type === 'list' && is_string($value)) {
                $value = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $value))));
            }
            config([$path => $value]);
        }

        // Owner 2026-12-22: only support@ / sales@ambitionhost.com. An old .in address or billing@ (server .env or Settings) never shows.
        foreach (['support_email' => 'support', 'sales_email' => 'sales', 'inquiry_recipient' => 'sales'] as $key => $box) {
            $email = strtolower(trim((string) config('ambition.contact.'.$key)));
            if ($email === '' || str_contains($email, 'ambitionhost.in') || str_starts_with($email, 'billing@') || str_starts_with($email, 'abuse@')) {
                config(['ambition.contact.'.$key => $box.'@ambitionhost.com']);
            }
        }

        // Things derived from the brand: outgoing mail sender name and our GST state (GSTIN prefix).
        // app.name too, so nothing (a framework mail or page) ever says "Laravel" when APP_NAME is left at its default.
        config(['mail.from.name' => config('ambition.brand'), 'app.name' => config('ambition.brand')]);
        $gstin = strtoupper((string) config('ambition.gstin'));
        if (! env('AMBITION_GST_STATE') && preg_match('/^\d{2}/', $gstin)) {
            config(['billing.seller_state' => substr($gstin, 0, 2)]);
        }
    }

    private function rename(array $copy, string $from, string $to): array
    {
        array_walk_recursive($copy, function (&$value) use ($from, $to) {
            if (is_string($value)) {
                $value = str_replace($from, $to, $value);
            }
        });

        return $copy;
    }

    public function flush(): void
    {
        $this->settings = null;
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
        }
    }

    /** Config values as loaded from files/env, captured once before any overlay. */
    private function defaults(): array
    {
        return $this->defaults ??= array_map(fn ($field) => config($field[0]), self::FIELDS);
    }
}
