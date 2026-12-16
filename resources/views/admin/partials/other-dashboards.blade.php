{{-- Settings > Other dashboards: admin panels of other projects (e.g. SaluteHost). Open = new tab, where staff sign in with their own login.
     Only name + address are kept. "Add dashboard" adds a row (ui-kit.js data-add-row), Remove drops it; Save keeps the list. --}}
@php
    $rows = old('dashboards', $otherDashboards);
    $rows = array_values(array_filter((array) $rows, fn ($r) => is_array($r) && (filled($r['name'] ?? null) || filled($r['url'] ?? null))));
    if ($rows === []) {
        $rows[] = ['name' => '', 'url' => '']; // nothing yet: one empty row to fill
    }
    $saved = collect($otherDashboards)->pluck('url')->all();
    $err = $errors->getBag('dashboards');
@endphp
<form id="other-dashboards" method="POST" action="{{ route('admin.settings.other-dashboards') }}" class="scroll-mt-24" novalidate>
    @csrf @method('PUT')
    <x-ui.card :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title>Other dashboards</x-ui.card.title>
            <x-ui.card.description>Admin panels of your other projects. Open takes you there in a new tab, where each person signs in with their own ID and password. No login is saved here.</x-ui.card.description>
        </x-ui.card.header>
        <div class="grid gap-3 p-6">
            @if ($err->any())
                <x-ui.alert variant="destructive" title="Check the dashboards">{{ $err->first() }}</x-ui.alert>
            @endif
            <div id="od-rows" class="grid gap-3" data-next="{{ count($rows) }}">
                @foreach ($rows as $i => $row)
                    @php $url = (string) ($row['url'] ?? ''); @endphp
                    <div data-row class="grid grid-cols-1 items-end gap-3 rounded-lg border border-line-sky p-3 sm:grid-cols-[12rem_minmax(0,1fr)_auto]">
                        <div class="grid gap-1.5">
                            <x-ui.label :for="'od-name-'.$i">Name</x-ui.label>
                            <x-ui.input :id="'od-name-'.$i" :name="'dashboards['.$i.'][name]'" :value="$row['name'] ?? ''" maxlength="40" placeholder="e.g. SaluteHost" />
                        </div>
                        <div class="grid gap-1.5">
                            <x-ui.label :for="'od-url-'.$i">Admin address</x-ui.label>
                            <x-ui.input :id="'od-url-'.$i" :name="'dashboards['.$i.'][url]'" type="url" :value="$url" maxlength="255" placeholder="https://example.com/admin" spellcheck="false" />
                        </div>
                        <div class="flex gap-2">
                            @if ($url !== '' && in_array($url, $saved, true))
                                <x-ui.button variant="outline" icon="external-link" :href="$url" target="_blank" rel="noopener noreferrer">Open</x-ui.button>
                            @endif
                            <x-ui.button type="button" variant="ghost" icon="trash-2" data-remove-row aria-label="Remove this dashboard">Remove</x-ui.button>
                        </div>
                    </div>
                @endforeach
                <template data-row-template>
                    <div data-row class="grid grid-cols-1 items-end gap-3 rounded-lg border border-dashed border-cobalt/40 bg-cobalt-tint/40 p-3 sm:grid-cols-[12rem_minmax(0,1fr)_auto]">
                        <div class="grid gap-1.5">
                            <label for="od-name-__N__" class="text-sm font-semibold text-ink">Name</label>
                            <x-ui.input id="od-name-__N__" name="dashboards[__N__][name]" maxlength="40" placeholder="e.g. SaluteHost" />
                        </div>
                        <div class="grid gap-1.5">
                            <label for="od-url-__N__" class="text-sm font-semibold text-ink">Admin address</label>
                            <x-ui.input id="od-url-__N__" name="dashboards[__N__][url]" type="url" maxlength="255" placeholder="https://example.com/admin" spellcheck="false" />
                        </div>
                        <div class="flex gap-2">
                            <x-ui.button type="button" variant="ghost" icon="trash-2" data-remove-row aria-label="Remove this dashboard">Remove</x-ui.button>
                        </div>
                    </div>
                </template>
            </div>
            <div>
                <x-ui.button type="button" variant="secondary" icon="plus" data-add-row="od-rows">Add dashboard</x-ui.button>
            </div>
            <p class="text-sm">Press Save after adding, changing or removing. Open appears once a dashboard is saved.</p>
        </div>
        <x-ui.card.footer><x-ui.button variant="primary" icon="check">Save dashboards</x-ui.button></x-ui.card.footer>
    </x-ui.card>
</form>
