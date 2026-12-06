{{-- GET filter bar. $filters: [name => [label, options]] selects; $q: search text. --}}
<form method="GET" class="mt-6 flex flex-wrap items-end gap-3" role="search">
    @isset($placeholder)
        <div class="min-w-0 flex-1 sm:max-w-sm">
            <label for="f-q" class="field-label">Search</label>
            <input id="f-q" name="q" type="search" value="{{ $q ?? '' }}" class="field py-2.5" placeholder="{{ $placeholder }}">
        </div>
    @endisset
    @foreach ($filters ?? [] as $name => [$label, $options])
        <div>
            <label for="f-{{ $name }}" class="field-label">{{ $label }}</label>
            <select id="f-{{ $name }}" name="{{ $name }}" class="field py-2.5">
                @foreach ($options as $value => $text)<option value="{{ $value }}" @selected((string) request($name, array_key_first($options)) === (string) $value)>{{ $text }}</option>@endforeach
            </select>
        </div>
    @endforeach
    <button class="btn-outline">Filter</button>
</form>
