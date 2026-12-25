{{--
    Small GET search above a long list (client domains, services...). Keeps the other query values (another tab's search
    or page) and drops this list's page so a new search starts at page 1. `anchor` reopens a hash tab after the reload.
    <x-ui.list-search name="dq" label="Search this client's domains" placeholder="Domain name" anchor="domains" page="domains_page" />
--}}
@props(['name' => 'q', 'label', 'placeholder' => 'Search', 'anchor' => null, 'page' => 'page', 'action' => null, 'count' => null])
@php
    $value = is_string($value = request()->query($name, '')) ? trim($value) : '';
    $keep = collect(request()->query())->except([$name, $page])->filter(fn ($v) => is_scalar($v) && $v !== '');
    $base = ($action ?? url()->current()).($anchor ? '#'.$anchor : '');
    $clear = ($action ?? url()->current()).($keep->isNotEmpty() ? '?'.http_build_query($keep->all()) : '').($anchor ? '#'.$anchor : '');
@endphp
<form method="GET" action="{{ $base }}" role="search" {{ $attributes->class('mb-3 flex flex-wrap items-center gap-2') }} data-list-search>
    @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <label for="search-{{ $name }}" class="sr-only">{{ $label }}</label>
    <div class="w-full max-w-xs"><x-ui.input id="search-{{ $name }}" type="search" icon="search" :name="$name" :value="$value" :placeholder="$placeholder" /></div>
    <x-ui.button type="submit" variant="outline" size="sm">Search</x-ui.button>
    @if ($value !== '' && $count !== null)<p class="text-sm" role="status"><span class="font-semibold text-ink">{{ number_format($count) }}</span> found</p>@endif
    @if ($value !== '')<x-ui.button variant="ghost" size="sm" :href="$clear">Clear</x-ui.button>@endif
</form>
