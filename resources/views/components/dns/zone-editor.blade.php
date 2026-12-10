{{--
    DNS zone editor (client and admin). Records list with type filter + search, add / edit in modal dialogs
    (native popover, no JS needed), type-aware hints, Cloudflare proxy toggle, export.
    routes: route-name prefix with .store, .update and .destroy taking [domain] / [domain, record].
--}}
@props(['domain', 'records', 'routes', 'editable' => true, 'canProxy' => false, 'exportUrl' => null, 'bag' => 'dns'])
@php
    $errorsBag = $errors->getBag($bag);
    $openForm = $errorsBag->any() ? old('_form') : null;
    $types = \App\Models\DnsRecord::TYPES;
    $ttls = \App\Models\DnsRecord::TTLS;
    $counts = $records->countBy('type');
    $hints = [
        'A' => ['203.0.113.10', 'IPv4 address of the server.'],
        'AAAA' => ['2001:db8::1', 'IPv6 address of the server.'],
        'CNAME' => ['example.com', 'Hostname this name is an alias of.'],
        'MX' => ['mail.'.$domain->name, 'Mail server hostname. Lower priority is tried first.'],
        'TXT' => ['v=spf1 include:_spf.example.com ~all', 'Text value: SPF, DKIM, site verification codes.'],
        'SRV' => ['5 5060 sip.example.com', 'Weight, port and target. The name looks like _sip._tcp.'],
        'CAA' => ['0 issue "letsencrypt.org"', 'Which certificate authorities may issue SSL for this domain.'],
        'NS' => ['ns1.other-dns.com', 'Delegates a subdomain to other nameservers.'],
    ];
    $form = function (?\App\Models\DnsRecord $record) use ($domain, $routes, $types, $ttls, $canProxy, $hints, $bag) {
        return compact('record', 'domain', 'routes', 'types', 'ttls', 'canProxy', 'hints', 'bag');
    };
@endphp
<div {{ $attributes->class('min-w-0') }} data-zone-editor>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="Filter by type">
            <button type="button" data-zone-type="" aria-pressed="true" class="zone-chip">All <span>{{ $records->count() }}</span></button>
            @foreach ($types as $type)
                @if ($counts[$type] ?? 0)<button type="button" data-zone-type="{{ $type }}" aria-pressed="false" class="zone-chip">{{ $type }} <span>{{ $counts[$type] }}</span></button>@endif
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <label class="relative">
                <span class="sr-only">Search records</span>
                <x-lucide name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-soft" />
                <input type="search" data-zone-search placeholder="Search records" class="h-9 w-48 rounded-lg border border-input bg-paper pl-9 pr-3 text-sm text-ink shadow-xs outline-none transition-[color,box-shadow,border-color] placeholder:text-ink-soft/70 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25">
            </label>
            @if ($exportUrl)<a href="{{ $exportUrl }}" class="btn-outline px-3 py-2 text-sm"><x-lucide name="download" class="size-4" />Export</a>@endif
            @if ($editable)<button type="button" popovertarget="dns-add" class="btn-primary px-3.5 py-2 text-sm"><x-lucide name="plus" class="size-4" />Add record</button>@endif
        </div>
    </div>

    <div class="relative mt-4 overflow-x-auto rounded-xl border border-line-sky bg-paper">
        <table class="ui-table min-w-[44rem]">
            <caption class="sr-only">DNS records for {{ $domain->name }}</caption>
            <thead><tr><th scope="col" class="w-24">Type</th><th scope="col">Name</th><th scope="col">Content</th><th scope="col" class="w-24">TTL</th>@if ($canProxy)<th scope="col" class="w-28">Proxy</th>@endif<th scope="col" class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($records as $record)
                    <tr data-zone-row data-type="{{ $record->type }}" data-search="{{ strtolower($record->type.' '.$record->fqdn($domain->name).' '.$record->content) }}">
                        <td><span class="zone-type zone-type-{{ strtolower($record->type) }}">{{ $record->type }}</span></td>
                        <td class="max-w-56">
                            <span class="block truncate font-semibold text-ink" title="{{ $record->fqdn($domain->name) }}">{{ $record->name }}</span>
                            <span class="block truncate text-xs">{{ $record->fqdn($domain->name) }}</span>
                        </td>
                        <td class="max-w-md">
                            <span class="block truncate font-mono text-[0.8125rem] text-ink-strong" title="{{ $record->content }}">@if ($record->priority !== null)<span class="mr-1.5 rounded bg-ice px-1.5 py-0.5 text-ink-soft">{{ $record->priority }}</span>@endif{{ $record->content }}</span>
                        </td>
                        <td class="whitespace-nowrap">{{ $ttls[$record->ttl] ?? $record->ttl.'s' }}</td>
                        @if ($canProxy)
                            <td>@if (in_array($record->type, \App\Models\DnsRecord::PROXYABLE, true))
                                @if ($record->proxied)<span class="pill-info"><x-lucide name="cloud" class="size-3.5" />Proxied</span>@else<span class="pill-muted whitespace-nowrap"><x-lucide name="cloud-off" class="size-3.5" />DNS only</span>@endif
                            @endif</td>
                        @endif
                        <td class="text-right">
                            @if ($editable)
                                <div class="inline-flex gap-1">
                                    <button type="button" popovertarget="dns-edit-{{ $record->id }}" class="grid size-8 place-items-center rounded-lg text-ink-soft transition-colors hover:bg-cobalt-tint hover:text-cobalt" aria-label="Edit {{ $record->type }} {{ $record->name }}"><x-lucide name="pencil" class="size-4" /></button>
                                    <button type="button" data-dialog-open="dns-del-{{ $record->id }}" class="grid size-8 place-items-center rounded-lg text-ink-soft transition-colors hover:bg-danger-tint hover:text-danger" aria-label="Delete {{ $record->type }} {{ $record->name }}"><x-lucide name="trash-2" class="size-4" /></button>
                                </div>
                                <x-ui.dialog.confirm id="dns-del-{{ $record->id }}" title="Delete this record?" :action="route($routes.'.destroy', [$domain, $record])" method="DELETE" confirm="Delete record" class="text-left">
                                    The {{ $record->type }} record {{ $record->fqdn($domain->name) }} is removed and the zone is published again.
                                </x-ui.dialog.confirm>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center">
                        <span class="mx-auto grid size-11 place-items-center rounded-full bg-cobalt-tint text-cobalt"><x-lucide name="list-plus" class="size-5" /></span>
                        <p class="mt-3 font-semibold text-ink">No records yet</p>
                        <p class="text-sm">Add an A record for your website and an MX record for mail.</p>
                    </td></tr>
                @endforelse
                <tr data-zone-empty hidden><td colspan="6" class="py-8 text-center text-sm">No records match this filter.</td></tr>
            </tbody>
        </table>
    </div>

    <script type="application/json" data-dns-hints>@json($hints)</script>
    @if ($editable)
        @include('components.dns.record-form', $form(null) + ['open' => $openForm === 'add'])
        @foreach ($records as $record)
            @include('components.dns.record-form', $form($record) + ['open' => $openForm === 'edit-'.$record->id])
        @endforeach
    @endif
</div>
