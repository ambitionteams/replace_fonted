<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Domains\DomainAvailability;
use App\Services\Domains\DomainSearchSettings;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Domain search source at /{admin path}/settings#domain-search: RDAP, a registrar API, WhoisXML API or a custom JSON
 * API, plus a test that checks a taken and a free name with the saved settings. The API key is write-only.
 */
class DomainSearchSettingsController extends Controller
{
    public function __construct(private readonly DomainSearchSettings $settings) {}

    public function update(Request $request): RedirectResponse
    {
        $source = (string) $request->input('domain_search_source');
        $data = $request->validateWithBag('domainSearch', [
            'domain_search_source' => ['required', Rule::in(array_keys(DomainSearchSettings::SOURCES))],
            'domain_search_registrar' => [Rule::requiredIf($source === 'registrar'), 'nullable', Rule::in($this->settings->registrars()->pluck('id')->map(fn ($id) => (string) $id)->all())],
            'domain_search_api_key' => ['nullable', 'string', 'max:500'],
            'domain_search_clear_key' => ['nullable', 'boolean'],
            'domain_search_custom_url' => [Rule::requiredIf($source === 'custom'), 'nullable', 'string', 'max:500', 'regex:/\{domain\}/',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (! preg_match('#^https://[^\s/{}]+\.[^\s/{}]+(/\S*)?$#', (string) $value)) {
                        $fail('Enter a full https:// URL.');
                    }
                }],
            'domain_search_custom_field' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.\-]+$/'],
            'domain_search_custom_available' => ['nullable', 'string', 'max:200'],
            'domain_search_fallback' => ['nullable', 'boolean'],
        ], [
            'domain_search_registrar.required' => 'Choose a registrar account, or add one with an API at Registrars first.',
            'domain_search_registrar.in' => 'Choose an active registrar whose module can check availability.',
            'domain_search_custom_url.required' => 'Enter the API URL.',
            'domain_search_custom_url.regex' => 'Put {domain} in the URL where the domain name goes.',
            'domain_search_custom_field.regex' => 'Use a dot path like available or data.status.',
        ]);

        $needsKey = $source === 'whoisxml' && ! filled($data['domain_search_api_key'] ?? null)
            && (! $this->settings->hasApiKey() || ($data['domain_search_clear_key'] ?? false));
        if ($needsKey) {
            return back()->withErrors(['domain_search_api_key' => 'Enter your WhoisXML API key.'], 'domainSearch')->withInput()
                ->withFragment('domain-search');
        }

        $values = [
            'domain_search_source' => $source,
            'domain_search_registrar' => (string) ($data['domain_search_registrar'] ?? ''),
            'domain_search_custom_url' => (string) ($data['domain_search_custom_url'] ?? ''),
            'domain_search_custom_field' => (string) ($data['domain_search_custom_field'] ?? '') ?: 'available',
            'domain_search_custom_available' => (string) ($data['domain_search_custom_available'] ?? '') ?: DomainSearchSettings::KEYS['domain_search_custom_available'],
            'domain_search_fallback' => ($data['domain_search_fallback'] ?? false) ? '1' : '0',
        ];
        $newKey = filled($data['domain_search_api_key'] ?? null);
        $this->settings->save($values, $data['domain_search_api_key'] ?? null, (bool) ($data['domain_search_clear_key'] ?? false));

        Audit::log('settings.domain_search_updated', null, [
            'source' => $source,
            'registrar' => $values['domain_search_registrar'] ?: null,
            'fallback' => $values['domain_search_fallback'] === '1',
            'key' => $newKey ? 'replaced' : (($data['domain_search_clear_key'] ?? false) ? 'removed' : 'unchanged'),
        ]);

        return redirect()->to(route('admin.settings').'#domain-search')->with('status', 'Domain search saved. It now uses '.$this->settings->label().'.');
    }

    /** Checks a name that is surely taken and one that is surely free with the saved source (no cache, no fallback). */
    public function test(DomainAvailability $availability): RedirectResponse
    {
        $tld = collect(app(\App\Services\Pricing\PricingService::class)->tlds())->pluck('tld')->contains('com') ? 'com' : 'in';
        $taken = 'google.'.$tld;
        $free = 'ah-test-'.bin2hex(random_bytes(5)).'.'.$tld;
        $run = $availability->diagnose([$taken, $free]);
        $ok = ! $run['error'] && ($run['results'][$taken] ?? null) === DomainAvailability::STATUS_REGISTERED
            && ($run['results'][$free] ?? null) === DomainAvailability::STATUS_AVAILABLE;

        Audit::log('settings.domain_search_tested', null, ['source' => $run['source'], 'ok' => $ok, 'error' => $run['error']]);

        $back = redirect()->to(route('admin.settings').'#domain-search')->with('domainSearchTest', $run + ['ok' => $ok, 'taken' => $taken, 'free' => $free]);

        return $ok
            ? $back->with('status', "Domain search works ({$run['source']}, {$run['ms']} ms).")
            : $back->with('error', 'Domain search test failed with '.$run['source'].($run['error'] ? ': '.$run['error'] : '. See the results below.'));
    }
}
