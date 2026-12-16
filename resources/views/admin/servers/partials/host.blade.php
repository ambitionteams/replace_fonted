{{-- Host + nameservers cell of the servers list (also re-rendered by the live refresh). --}}
<span class="block truncate font-mono text-xs" title="{{ $server->hostname }}">{{ $server->hostname }}</span>
@if ($server->ip_address)
    <span class="mt-0.5 flex min-w-0 items-center gap-1 font-mono text-xs font-semibold text-ink" title="Server IP"><x-lucide name="network" class="size-3 shrink-0 text-emerald-strong" /><span class="sr-only">IP </span>{{ $server->ip_address }}</span>
@else
    <span class="mt-0.5 block text-xs">IP not known yet</span>
@endif
@if ($server->nameservers)
    <ul class="mt-1 grid gap-0.5" aria-label="Nameservers of {{ $server->name }}">
        @foreach ($server->nameservers as $ns)
            <li class="flex min-w-0 items-center gap-1 font-mono text-xs text-ink-strong"><x-lucide name="globe" class="size-3 shrink-0 text-cobalt" /><span class="truncate" title="{{ $ns }}">{{ $ns }}</span></li>
        @endforeach
    </ul>
    <span class="mt-0.5 block text-xs">{{ $server->nameservers_checked_at ? 'From the panel '.$server->nameservers_checked_at->diffForHumans() : 'Typed in by staff' }}</span>
@else
    <span class="mt-1 block text-xs">Nameservers not checked yet</span>
@endif
