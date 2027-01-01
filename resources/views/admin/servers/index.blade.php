@extends('layouts.admin', ['title' => 'Servers'])

@section('admin')
<x-ui.page-header icon="hard-drive" tone="cyan" title="Servers" description="cPanel/WHM and DirectAdmin servers that hosting accounts are created on. New accounts go to the server picked on the plan, or else the least-full active server of the plan's type.">
    <x-slot:actions>
        @can('services.manage')<x-ui.button variant="outline" icon="circle-pause" :href="route('admin.servers.suspensions')">Check suspended accounts</x-ui.button>@endcan
        @can('servers.manage')<x-ui.button variant="primary" icon="plus" :href="route('admin.servers.create')">Add server</x-ui.button>@endcan
    </x-slot:actions>
</x-ui.page-header>

{{-- Owner 2026-12-14: the whole hosting automation in three steps, so nobody has to guess. --}}
<x-ui.card as="section" class="mb-6" aria-labelledby="h-auto-steps">
    <x-ui.card.header>
        <x-ui.card.title id="h-auto-steps">Automatic hosting in three steps</x-ui.card.title>
        <x-ui.card.description>Once done, a client who pays gets the cPanel account at once, with one-click login and their own password change in the client area.</x-ui.card.description>
    </x-ui.card.header>
    <x-ui.card.content>
        <ol class="grid gap-3 text-sm md:grid-cols-3">
            <li class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><span class="font-semibold text-ink">1. Add the WHM server</span><br>Press Add server, enter the hostname and a WHM API token, then Test connection.</li>
            <li class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><span class="font-semibold text-ink">2. Load packages</span><br>Open the server's menu (…) and press Load packages to read the packages you made in WHM.</li>
            <li class="rounded-lg border border-line-sky bg-ice/60 px-4 py-3"><span class="font-semibold text-ink">3. Assign them to plans</span><br>In @can('pricing.view')<a href="{{ route('admin.pricing') }}" class="font-semibold text-cobalt hover:underline">Products &amp; pricing</a>@else<span class="font-semibold text-ink">Products &amp; pricing</span>@endcan  open a plan, go to Set-up, choose Automatic, then pick the Server and its Package and save. A plan left on Manual is set up by your team.</li>
        </ol>
    </x-ui.card.content>
</x-ui.card>

@php [$active, $inactive] = $servers->partition(fn ($s) => $s->is_active); @endphp
<x-ui.table label="Active servers" :empty="$active->isEmpty()" empty-title="No active servers" empty-text="Until one is active, hosting orders are set up by hand." empty-icon="hard-drive">
    <x-slot:head><th scope="col">Name</th><th scope="col">Panel</th><th scope="col">Host, IP &amp; nameservers</th><th scope="col">Accounts</th><th scope="col">Packages</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    @foreach ($active as $server)
        @include('admin.servers.partials.row')
    @endforeach
</x-ui.table>

{{-- Owner 2026-12-16: inactive servers (mostly old WHMCS ones) are folded away here; "Delete unused inactive servers" removes
     every one with no live account and no product pinned to it (the WHMCS import only brings servers with live accounts). --}}
@if ($inactive->isNotEmpty())
    <details class="group mt-6 rounded-xl border border-line-sky bg-paper shadow-xs" id="inactive-servers">
        <summary class="flex cursor-pointer list-none items-center gap-2 px-5 py-4 font-semibold text-ink">
            <x-lucide name="chevron-right" class="size-4 transition-transform group-open:rotate-90" />
            Inactive servers ({{ $inactive->count() }})
            <span class="font-normal text-sm text-ink-soft">Not used for new accounts. {{ $inactive->sum('services_count') }} old services still point at them.</span>
        </summary>
        <div class="border-t border-line-sky p-3">
            @can('servers.manage')
            <form method="POST" action="{{ route('admin.servers.destroy-inactive') }}" class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-danger-tint/60 px-4 py-3"
                  data-confirm="Delete every inactive server with no active or suspended account? Old cancelled services keep their record.">
                @csrf @method('DELETE')
                <p class="text-sm text-ink-strong">Old servers from WHMCS that you do not use: delete them all at once. A server that still holds live accounts or a product is kept.</p>
                <x-ui.button variant="destructive" size="sm" icon="trash-2">Delete unused inactive servers</x-ui.button>
            </form>
            @endcan
            <x-ui.table label="Inactive servers" flush>
                <x-slot:head><th scope="col">Name</th><th scope="col">Panel</th><th scope="col">Host, IP &amp; nameservers</th><th scope="col">Accounts</th><th scope="col">Packages</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
                @foreach ($inactive as $server)
                    @include('admin.servers.partials.row')
                @endforeach
            </x-ui.table>
        </div>
    </details>
@endif
@endsection
