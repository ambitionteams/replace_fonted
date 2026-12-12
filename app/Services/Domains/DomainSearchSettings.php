<?php

namespace App\Services\Domains;

use App\Models\Registrar;
use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use App\Services\Domains\Lookup\CustomApiLookup;
use App\Services\Domains\Lookup\ResellerClubLookup;
use App\Services\Email\ResellerClubClient;
use App\Services\Email\ResellerClubSettings;
use App\Services\Domains\Lookup\WhoisXmlLookup;
use App\Services\Registrars\DomainOperations;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Where the public domain search (/domains, /domains/check, the homepage and transfer pages) gets its answers.
 * Saved in site_settings at /{admin path}/settings#domain-search; config ambition.domains.availability_driver is the
 * default. The API key is stored encrypted and is write-only: it is never sent back to a form or a page.
 *
 * Sources: rdap (free public registry lookups, default) · registrar (a saved registrar account whose driver
 * implements ChecksAvailability) · whoisxml (WhoisXML API Domain Availability) · custom (any JSON API).
 */
class DomainSearchSettings
{
    public const SOURCES = [
        'rdap' => 'Free RDAP lookup (no API key)',
        'registrar' => 'Registrar API (from Registrars)',
        'resellerclub' => 'ResellerClub (Email provider account)',
        'whoisxml' => 'WhoisXML API',
        'custom' => 'Custom JSON API',
    ];

    public const KEY = 'domain_search_api_key';

    /** setting key => default */
    public const KEYS = [
        'domain_search_source' => null, // null: config ambition.domains.availability_driver
        'domain_search_registrar' => '',
        'domain_search_custom_url' => '',
        'domain_search_custom_field' => 'available',
        'domain_search_custom_available' => 'true, yes, available, 1',
        'domain_search_fallback' => '1',
    ];

    public function __construct(private readonly BrandService $brand) {}

    public function source(): string
    {
        $source = $this->value('domain_search_source') ?: config('ambition.domains.availability_driver', 'rdap');

        return array_key_exists($source, self::SOURCES) ? $source : 'rdap';
    }

    public function value(string $key): string
    {
        return (string) ($this->brand->saved()[$key] ?? self::KEYS[$key] ?? '');
    }

    /** RDAP answers whatever the API could not (on by default). */
    public function fallback(): bool
    {
        return $this->value('domain_search_fallback') !== '0';
    }

    public function apiKey(): ?string
    {
        $saved = $this->brand->saved()[self::KEY] ?? null;
        if (! $saved) {
            return null;
        }
        try {
            return Crypt::decryptString($saved);
        } catch (Throwable) {
            return null; // APP_KEY changed: the key must be entered again
        }
    }

    public function hasApiKey(): bool
    {
        return ! empty($this->brand->saved()[self::KEY] ?? null);
    }

    /** Active registrar accounts whose module can check availability. @return \Illuminate\Support\Collection<int, Registrar> */
    public function registrars()
    {
        try {
            return Registrar::query()->where('is_active', true)->orderBy('name')->get()
                ->filter(fn (Registrar $r) => is_subclass_of(Registrar::modules()[$r->module]['class'] ?? '', ChecksAvailability::class))
                ->values();
        } catch (Throwable) {
            return collect();
        }
    }

    /** Registrar modules that can power the search, with their credential fields and the saved account (if any). */
    public static function registrarSetup(): array
    {
        $saved = Registrar::query()->get()->keyBy('module');

        return collect(Registrar::modules())
            ->filter(fn ($m) => is_subclass_of($m['class'] ?? '', ChecksAvailability::class))
            ->map(fn ($m, $module) => ['label' => $m['label'], 'fields' => $m['fields'], 'docs' => $m['docs'] ?? null, 'saved' => $saved->get($module)])
            ->all();
    }

    /** Registrar modules that can power the search (for the hint under the select). @return list<string> */
    public static function registrarModules(): array
    {
        return array_values(array_map(fn ($m) => $m['label'], array_filter(Registrar::modules(),
            fn ($m) => is_subclass_of($m['class'] ?? '', ChecksAvailability::class))));
    }

    /** The configured API, or null for RDAP (or an API that is missing its settings). */
    public function checker(): ?ChecksAvailability
    {
        return match ($this->source()) {
            'registrar' => $this->registrarChecker(),
            'resellerclub' => app(ResellerClubSettings::class)->configured() ? new ResellerClubLookup(app(ResellerClubClient::class)) : null,
            'whoisxml' => ($key = $this->apiKey()) ? new WhoisXmlLookup($key) : null,
            'custom' => filled($url = $this->value('domain_search_custom_url'))
                ? new CustomApiLookup($url, $this->apiKey(), $this->value('domain_search_custom_field'), $this->value('domain_search_custom_available'))
                : null,
            default => null,
        };
    }

    /** Short name of the source in effect, for the admin badge and the test result. */
    public function label(): string
    {
        $source = $this->source();
        if ($source !== 'rdap' && ! $this->checker()) {
            return 'RDAP (the '.self::SOURCES[$source].' is not set up yet)';
        }
        if ($source === 'registrar') {
            $registrar = $this->registrar();

            return $registrar ? $registrar->name.' ('.$registrar->label().')' : 'RDAP';
        }

        return ['rdap' => 'RDAP', 'resellerclub' => 'ResellerClub', 'whoisxml' => 'WhoisXML API', 'custom' => 'Custom API'][$source];
    }

    /** @return array{values: array<string,string>, source: string, label: string, key_saved: bool, registrars: \Illuminate\Support\Collection, modules: list<string>} */
    public function form(): array
    {
        $values = [];
        foreach (array_keys(self::KEYS) as $key) {
            $values[$key] = $this->value($key);
        }
        $values['domain_search_source'] = $this->source();

        return [
            'values' => $values,
            'source' => $this->source(),
            'label' => $this->label(),
            'key_saved' => $this->hasApiKey(),
            'registrars' => $this->registrars(),
            'modules' => self::registrarModules(),
            'setup' => self::registrarSetup(),
            'resellerclub' => app(ResellerClubSettings::class)->configured(),
        ];
    }

    public function save(array $values, ?string $apiKey = null, bool $clearKey = false): void
    {
        foreach (array_intersect_key($values, self::KEYS) as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => trim((string) $value)]);
        }
        if ($clearKey) {
            SiteSetting::where('key', self::KEY)->delete();
        } elseif (filled($apiKey)) {
            SiteSetting::updateOrCreate(['key' => self::KEY], ['value' => Crypt::encryptString(trim($apiKey))]);
        }
        $this->brand->flush();
        $this->brand->apply();
    }

    private function registrar(): ?Registrar
    {
        $id = (int) $this->value('domain_search_registrar');

        return $id ? $this->registrars()->firstWhere('id', $id) : null;
    }

    private function registrarChecker(): ?ChecksAvailability
    {
        $registrar = $this->registrar();
        if (! $registrar) {
            return null;
        }
        $driver = app(DomainOperations::class)->driver($registrar);

        return $driver instanceof ChecksAvailability ? $driver : null;
    }
}
