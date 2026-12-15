{{-- GET filter bar (toolbar above a table). $filters: [name => [label, options]] selects; $selected: [name => value]; $placeholder: search box; $q: search text.
     $advanced (optional, WHMCS-style "Advanced search"): [name => [label, type: text|date|number|select, options|placeholder]]; a date or number
     pair is two entries ("paid_from" / "paid_to"). The panel opens by itself when one of its fields is filled. --}}
@php
    $advanced ??= [];
    $advancedOn = collect(array_keys($advanced))->contains(fn ($k) => filled(request($k)));
@endphp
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
        @if (collect(array_keys($filters ?? []))->merge(array_keys($advanced))->reject(fn ($k) => $k === 'per_page')->push('q')->contains(fn ($k) => filled(request($k))))
            <x-ui.button variant="ghost" :href="url()->current()">Reset</x-ui.button>
        @endif
    </div>
    @if ($advanced)
        <details class="group mt-3 border-t border-line-sky pt-3" @if ($advancedOn) open @endif>
            <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 rounded-md text-sm font-semibold text-cobalt hover:text-cobalt-hover focus-visible:outline-2 focus-visible:outline-cobalt">
                <x-lucide name="sliders-horizontal" class="size-4" />Advanced search
                <x-lucide name="chevron-down" class="size-4 transition group-open:rotate-180" />
            </summary>
            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($advanced as $name => $field)
                    @php [$label, $type] = $field; $extra = $field[2] ?? null; @endphp
                    <div class="grid gap-1.5">
                        <x-ui.label :for="'a-'.$name">{{ $label }}</x-ui.label>
                        @if ($type === 'select')
                            <x-ui.select :id="'a-'.$name" :name="$name" :options="$extra" :selected="(string) request($name, '')" />
                        @else
                            <x-ui.input :id="'a-'.$name" :name="$name" :type="$type" :value="request($name)" :placeholder="$extra ?? ''" :step="$type === 'number' ? '0.01' : null" :min="$type === 'number' ? '0' : null" />
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <x-ui.button variant="primary" size="sm" icon="search">Search</x-ui.button>
                <span class="text-xs text-ink-soft">Leave a box empty to ignore it. Dates are inclusive.</span>
            </div>
        </details>
    @endif
</form>
