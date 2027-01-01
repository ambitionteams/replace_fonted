{{-- Domain search source: what answers the public domain search (/domains, homepage, transfer page). The API key is write-only. --}}
@php
    $ds = $domainSearch;
    $v = fn ($key) => old($key, $ds['values'][$key]);
    $current = $v('domain_search_source');
    $test = session('domainSearchTest');
    $sources = [
        'rdap' => ['globe', 'Free RDAP', 'Public registry lookup. No key needed; a few extensions may answer "couldn\'t check".'],
        'registrar' => ['building-2', 'Registrar API', 'Your registrar account: '.(implode(', ', $ds['modules']) ?: 'none available').'. Enter its API details below.'],
        'resellerclub' => ['server', 'ResellerClub', 'Uses the ResellerClub account from Email provider. Accurate for every extension it sells.'],
        'whoisxml' => ['search-check', 'WhoisXML API', 'Paid availability API with a free monthly allowance. Paste your API key.'],
        'custom' => ['braces', 'Custom JSON API', 'Any availability API that answers in JSON. Set the URL and the field to read.'],
    ];
    $labels = ['available' => ['Available', 'success'], 'registered' => ['Taken', 'muted'], 'unknown' => ['No answer', 'warning'], 'unsupported' => ['Not offered', 'muted']];
@endphp
<x-ui.card as="section" id="domain-search" class="scroll-mt-24" aria-labelledby="h-domain-search" :padding="false">
    <x-ui.card.header border>
        <x-ui.card.title id="h-domain-search">Domain search</x-ui.card.title>
        <x-ui.card.description>Where the domain search on the website gets its answers: the Domains page, the homepage search and the transfer page. Results are cached for 10 minutes.</x-ui.card.description>
        <x-ui.card.action><x-ui.badge variant="info" dot>{{ $ds['label'] }}</x-ui.badge></x-ui.card.action>
    </x-ui.card.header>

    <form method="POST" action="{{ route('admin.settings.domain-search') }}" novalidate data-ds-form>
        @csrf @method('PUT')
        <div class="grid gap-6 p-6">
            <fieldset>
                <legend class="text-sm font-semibold text-ink">Search source</legend>
                <div class="mt-2 grid gap-2 md:grid-cols-2">
                    @foreach ($sources as $key => [$icon, $title, $hint])
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line-strong bg-paper p-4 transition-colors hover:border-cobalt/50 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint/60 has-[:checked]:ring-1 has-[:checked]:ring-cobalt has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/25">
                            <input type="radio" name="domain_search_source" value="{{ $key }}" class="ui-radio mt-1" @checked($current === $key)>
                            <span class="min-w-0">
                                <span class="flex items-center gap-2 font-semibold text-ink"><x-lucide :name="$icon" class="size-4 text-cobalt" />{{ $title }}</span>
                                <span class="mt-0.5 block text-sm">{{ $hint }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('domain_search_source', 'domainSearch')<p class="mt-2 text-sm font-medium text-danger">{{ $message }}</p>@enderror
            </fieldset>

            <div data-ds-for="registrar" class="grid gap-5" data-reg-setup>
                @if ($ds['registrars']->isNotEmpty())
                    <x-ui.field name="domain_search_registrar" id="ds-registrar" type="select" bag="domainSearch" label="Saved registrar account"
                                  :options="['' => 'Add or update one below'] + $ds['registrars']->mapWithKeys(fn ($r) => [(string) $r->id => $r->name.' ('.$r->label().($r->sandbox ? ', sandbox' : '').')'])->all()"
                                  :value="$v('domain_search_registrar')"
                                  hint="Uses the credentials saved under Registrars." />
                @endif
                <fieldset class="rounded-lg border border-line-sky bg-ice/60 p-4 sm:p-5">
                    <legend class="px-1 text-sm font-semibold text-ink">{{ $ds['registrars']->isNotEmpty() ? 'Or add / update a registrar' : 'Add your registrar' }}</legend>
                    <p class="text-sm">Pick the registrar and enter its API details. It is saved under @can('registrars.view')<a href="{{ route('admin.registrars') }}" class="font-semibold text-cobalt hover:underline">Registrars</a>@else<span class="font-semibold text-ink">Registrars</span>@endcan too and switched on.</p>
                    <div class="mt-3 grid gap-2 sm:grid-cols-3">
                        @foreach ($ds['setup'] as $module => $info)
                            <label class="flex cursor-pointer items-center gap-2.5 rounded-lg border border-line-strong bg-paper px-3 py-2.5 text-sm font-semibold text-ink transition-colors hover:border-cobalt/50 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint/60 has-[:checked]:ring-1 has-[:checked]:ring-cobalt has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/25">
                                <input type="radio" name="registrar_module" value="{{ $module }}" class="ui-radio" @checked(old('registrar_module') === $module)>
                                <span class="min-w-0">{{ $info['label'] }}@if ($info['saved'])<span class="block text-xs font-medium text-emerald-strong">Saved{{ $info['saved']->is_active ? '' : ' (off)' }}</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                    @foreach ($ds['setup'] as $module => $info)
                        <div class="mt-4 grid gap-4 md:grid-cols-2" data-reg-fields="{{ $module }}" hidden>
                            @foreach ($info['fields'] as $key => [$label, $secret])
                                @php $saved = $info['saved']?->credentials[$key] ?? ''; @endphp
                                <x-form.field :name="'registrar_credentials['.$key.']'" :id="'rc-'.$module.'-'.$key" :type="$secret ? 'password' : 'text'" :label="$label"
                                              :value="$secret ? '' : old('registrar_credentials.'.$key, $saved)" autocomplete="off" spellcheck="false"
                                              :placeholder="$secret && $saved ? 'Saved. Leave blank to keep it' : ''" data-reg-input />
                            @endforeach
                            <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-3">
                                <x-ui.checkbox name="registrar_sandbox" value="1" :id="'rs-'.$module" label="Sandbox / test account (leave off for your live API key)" :checked="(bool) ($info['saved']?->sandbox && $info['saved']?->exists && $info['saved']?->is_active)" data-reg-input />
                                @if ($info['docs'])<a href="{{ $info['docs'] }}" target="_blank" rel="noopener" class="text-sm font-semibold text-cobalt hover:underline">Where to find these</a>@endif
                            </div>
                        </div>
                    @endforeach
                    @error('registrar_credentials', 'domainSearch')<p class="mt-2 text-sm font-medium text-danger">{{ $message }}</p>@enderror
                    <p class="mt-3 text-sm">Most registrars only answer from allow-listed IP addresses: add this server's IP in the registrar's API settings.</p>
                </fieldset>
            </div>

            <div data-ds-for="resellerclub">
                @if ($ds['resellerclub'])
                    <x-ui.alert variant="success" icon="circle-check">Uses the reseller ID and API key saved under <a href="#email-provider" class="font-semibold underline">Email provider</a>. One call checks a name on every extension.</x-ui.alert>
                @else
                    <x-ui.alert variant="warning">Save your ResellerClub reseller ID and API key under <a href="#email-provider" class="font-semibold underline">Email provider</a> first, then choose this.</x-ui.alert>
                @endif
            </div>

            <div data-ds-for="whoisxml custom" class="grid gap-3">
                <x-form.field name="domain_search_api_key" id="ds-key" type="password" bag="domainSearch" label="API key"
                              autocomplete="new-password" spellcheck="false"
                              :placeholder="$ds['key_saved'] ? 'Saved. Leave blank to keep it' : 'Paste the API key'"
                              :hint="$ds['key_saved'] ? 'A key is saved (encrypted). Type a new one only to replace it.' : 'WhoisXML: get it at whoisxmlapi.com > My products. Custom API: optional.'" />
                @if ($ds['key_saved'])
                    <x-ui.checkbox name="domain_search_clear_key" value="1" id="ds-clear" label="Remove the saved key" />
                @endif
            </div>

            <div data-ds-for="custom" class="grid gap-5 md:grid-cols-2">
                <x-form.field class="md:col-span-2" name="domain_search_custom_url" id="ds-url" bag="domainSearch" label="API URL" :value="$v('domain_search_custom_url')"
                              placeholder="https://api.example.com/check?domain={domain}&key={key}" spellcheck="false"
                              hint="{domain} is replaced by the name searched. {key} by the API key; without {key} the key is sent as a Bearer token." />
                <x-form.field name="domain_search_custom_field" id="ds-field" bag="domainSearch" label="Answer field in the JSON" :value="$v('domain_search_custom_field')"
                              placeholder="available" spellcheck="false" hint="Dot path, e.g. available or data.status." />
                <x-form.field name="domain_search_custom_available" id="ds-yes" bag="domainSearch" label="Values that mean available" :value="$v('domain_search_custom_available')"
                              hint="Comma separated, not case sensitive. Any other value means taken." />
            </div>

            <div data-ds-for="registrar resellerclub whoisxml custom">
                <input type="hidden" name="domain_search_fallback" value="0">
                <x-ui.switch name="domain_search_fallback" value="1" id="ds-fallback" :checked="(bool) $v('domain_search_fallback')"
                             label="Fall back to free RDAP" description="If the API is down, out of credit or gives no answer for a name, the search asks RDAP instead of showing 'couldn't check'." />
            </div>

            @if ($test)
                <div @class(['rounded-lg border p-4 text-sm', 'border-emerald/40 bg-emerald-tint' => $test['ok'], 'border-danger/30 bg-danger-tint' => ! $test['ok']]) role="status">
                    <p class="font-semibold text-ink">Test with {{ $test['source'] }} · {{ $test['ms'] }} ms</p>
                    @if ($test['error'])<p class="mt-1 font-medium text-danger [overflow-wrap:anywhere]">{{ $test['error'] }}</p>@endif
                    <ul class="mt-2 grid gap-1.5">
                        @foreach ([$test['taken'] => 'registered', $test['free'] => 'available'] as $name => $expected)
                            @php [$text, $variant] = $labels[$test['results'][$name] ?? 'unknown'] ?? $labels['unknown']; @endphp
                            <li class="flex flex-wrap items-center gap-2"><span class="font-mono text-ink">{{ $name }}</span><x-ui.badge :variant="$variant">{{ $text }}</x-ui.badge><span class="text-ink-soft">expected {{ $expected === 'registered' ? 'Taken' : 'Available' }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
        <x-ui.card.footer>
            <x-ui.button variant="primary" icon="check">Save domain search</x-ui.button>
            <x-ui.button variant="outline" icon="flask-conical" form="domain-search-test">Test saved settings</x-ui.button>
            <span class="text-sm">Save first, then test: it checks a taken name and a free one.</span>
        </x-ui.card.footer>
    </form>
    <form id="domain-search-test" method="POST" action="{{ route('admin.settings.domain-search.test') }}" class="hidden">@csrf</form>
</x-ui.card>
<script>
    (() => {
        const form = document.querySelector('[data-ds-form]');
        if (!form) return;
        const sync = () => {
            const source = form.querySelector('input[name="domain_search_source"]:checked')?.value ?? 'rdap';
            form.querySelectorAll('[data-ds-for]').forEach((el) => { el.hidden = !el.dataset.dsFor.split(' ').includes(source); });
            // Registrar: only the chosen module's fields are shown and sent (modules share field names).
            const module = source === 'registrar' ? form.querySelector('input[name="registrar_module"]:checked')?.value : null;
            form.querySelectorAll('[data-reg-fields]').forEach((group) => {
                const on = group.dataset.regFields === module;
                group.hidden = !on;
                group.querySelectorAll('input, select, textarea').forEach((input) => { input.disabled = !on; });
            });
        };
        form.addEventListener('change', (e) => { if (['domain_search_source', 'registrar_module'].includes(e.target.name)) sync(); });
        sync();
    })();
</script>
