{{-- GET filter bar (toolbar above a table). $filters: [name => [label, options]] selects; $selected: [name => value]; $placeholder: search box; $q: search text. --}}
<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <div class="flex flex-wrap items-end gap-3">
        @isset($placeholder)
            <div class="grid min-w-0 flex-1 basis-60 gap-1.5 sm:max-w-md">
                <x-ui.label for="f-q">Search</x-ui.label>
                <x-ui.input id="f-q" name="q" type="search" icon="search" :value="$q ?? ''" :placeholder="$placeholder" />
            </div>
        @endisset
        @foreach ($filters ?? [] as $name => [$label, $options])
            <div class="grid min-w-[9.5rem] gap-1.5">
                <x-ui.label :for="'f-'.$name">{{ $label }}</x-ui.label>
                <x-ui.select :id="'f-'.$name" :name="$name" :options="$options" :selected="$selected[$name] ?? request($name, array_key_first($options))" />
            </div>
        @endforeach
        <x-ui.button variant="outline" icon="list-filter">Filter</x-ui.button>
        @if (collect(array_keys($filters ?? []))->reject(fn ($k) => $k === 'per_page')->push('q')->contains(fn ($k) => filled(request($k))))
            <x-ui.button variant="ghost" :href="url()->current()">Reset</x-ui.button>
        @endif
    </div>
</form>
