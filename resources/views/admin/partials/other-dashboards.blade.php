{{-- Settings > Other dashboards: admin panels of other projects (e.g. SaluteHost) for the top bar Switch menu. Only name + address are kept; staff sign in there with their own login. --}}
@php
    $rows = old('dashboards', $otherDashboards);
    $rows = array_values(array_filter((array) $rows, fn ($r) => is_array($r) && (filled($r['name'] ?? null) || filled($r['url'] ?? null))));
    $rows[] = ['name' => '', 'url' => '']; // blank row = add another
    $err = $errors->getBag('dashboards');
@endphp
<form id="other-dashboards" method="POST" action="{{ route('admin.settings.other-dashboards') }}" class="scroll-mt-24" novalidate>
    @csrf @method('PUT')
    <x-ui.card :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title>Other dashboards</x-ui.card.title>
            <x-ui.card.description>Admin panels of your other projects. They show under Switch in the top bar and open in a new tab, where each person signs in with their own ID and password. No login is saved here.</x-ui.card.description>
        </x-ui.card.header>
        <div class="grid gap-3 p-6">
            @if ($err->any())
                <x-ui.alert variant="destructive" title="Check the dashboards">{{ $err->first() }}</x-ui.alert>
            @endif
            @foreach ($rows as $i => $row)
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-[12rem_minmax(0,1fr)]">
                    <div class="grid gap-1.5">
                        <x-ui.label :for="'od-name-'.$i">{{ $loop->last ? 'Add a dashboard: name' : 'Name' }}</x-ui.label>
                        <x-ui.input :id="'od-name-'.$i" :name="'dashboards['.$i.'][name]'" :value="$row['name'] ?? ''" maxlength="40" :placeholder="$loop->last ? 'e.g. SaluteHost' : ''" />
                    </div>
                    <div class="grid gap-1.5">
                        <x-ui.label :for="'od-url-'.$i">Admin address</x-ui.label>
                        <x-ui.input :id="'od-url-'.$i" :name="'dashboards['.$i.'][url]'" type="url" :value="$row['url'] ?? ''" maxlength="255" placeholder="https://example.com/admin" spellcheck="false" />
                    </div>
                </div>
            @endforeach
            <p class="text-sm">To remove one, clear its name and address, then save. Change an address the same way.</p>
        </div>
        <x-ui.card.footer><x-ui.button variant="outline" icon="check">Save dashboards</x-ui.button></x-ui.card.footer>
    </x-ui.card>
</form>
