@extends('layouts.admin', ['title' => 'Suspended accounts'])

@section('admin')
<x-ui.page-header icon="circle-pause" tone="amber-strong" title="Suspended accounts" :breadcrumb="[['Servers', route('admin.servers')], ['Suspended accounts']]"
    description="Compares the status here with the real account on the server. Checking changes nothing; accounts are suspended only when you tick them and press the button." />

@if ($whmcsOpen)
    <x-ui.alert variant="warning" class="mb-6" title="WHMCS is still open">
        A client may have paid there a moment ago. Press Sync now on the WHMCS page before you suspend anything. Last sync: {{ $lastSync?->diffForHumans() ?? 'never' }}.
    </x-ui.alert>
@endif
@if ($error)<x-ui.alert variant="destructive" class="mb-6" :title="$server->name.' did not answer'">{{ $error }}</x-ui.alert>@endif
@error('ids')<x-ui.alert variant="destructive" class="mb-6">{{ $message }}</x-ui.alert>@enderror

<x-ui.table label="Servers with client accounts" :empty="$servers->isEmpty()" empty-title="No accounts linked to a server" empty-icon="hard-drive">
    <x-slot:head><th scope="col">Server</th><th scope="col" class="num">Active here</th><th scope="col" class="num">Suspended here</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
    @foreach ($servers as $s)
        <tr>
            <td class="font-semibold text-ink">{{ $s->name }}</td>
            <td class="num">{{ $s->active_here }}</td>
            <td class="num">{{ $s->suspended_here }}</td>
            <td class="text-right"><x-ui.button variant="outline" size="sm" icon="refresh-cw" :href="route('admin.servers.suspensions', ['server' => $s->id])">{{ $server?->id === $s->id ? 'Check again' : 'Check' }}<span class="sr-only"> {{ $s->name }}</span></x-ui.button></td>
        </tr>
    @endforeach
</x-ui.table>
@if ($byHand)
    <p class="mt-3 text-sm text-ink-soft">{{ $byHand }} suspended {{ str('service')->plural($byHand) }} {{ $byHand === 1 ? 'has' : 'have' }} no server or username here, so {{ $byHand === 1 ? 'it' : 'they' }} cannot be checked. <a href="{{ route('admin.services', ['status' => 'suspended']) }}" class="font-semibold text-cobalt hover:underline">Show suspended services</a></p>
@endif

@if ($lists)
    <h2 class="mt-8 font-display text-lg font-bold text-ink">{{ $server->name }}: suspended here, still running on the server ({{ $lists['running']->count() }})</h2>
    <form id="suspend-form" method="POST" action="{{ route('admin.servers.suspensions.apply', $server) }}" class="mb-3 mt-2 flex flex-wrap items-center gap-3"
          data-confirm="Suspend the ticked accounts on {{ $server->name }}? Their websites and email stop working. Files are kept.">
        @csrf
        <x-ui.button variant="primary" icon="circle-pause" name="do" value="suspend" :disabled="$lists['running']->isEmpty()">Suspend ticked accounts on the server</x-ui.button>
        <span class="text-sm text-ink-soft">{{ $lists['same'] }} {{ str('account')->plural($lists['same']) }} already the same on both sides.</span>
    </form>
    <x-ui.table label="Suspended here, running on the server" :empty="$lists['running']->isEmpty()" empty-title="Nothing to suspend" empty-text="Every service suspended here is suspended on this server too." empty-icon="badge-check">
        <x-slot:head><th scope="col" class="w-10"><input type="checkbox" id="suspend-all" aria-label="Select all overdue accounts" class="size-4 rounded border-line-strong"></th><th scope="col">Client</th><th scope="col">Service</th><th scope="col">Username</th><th scope="col">Next due</th><th scope="col">Reason</th></x-slot:head>
        @foreach ($lists['running'] as $service)
            @php($ahead = $service->next_due_at?->isFuture())
            <tr>
                <td><input type="checkbox" name="ids[]" value="{{ $service->id }}" form="suspend-form" aria-label="Select {{ $service->username }}" @class(['size-4 rounded border-line-strong', 'suspend-row' => ! $ahead])></td>
                <td>@include('admin.servers.partials.suspension-client')</td>
                <td>{{ $service->name() }}<span class="block text-xs">{{ $service->domain }}</span></td>
                <td>{{ $service->username }}</td>
                <td>{{ $service->next_due_at?->format('j M Y') ?? '—' }}@if ($ahead)<span class="mt-0.5 block"><x-ui.badge variant="warning">Not overdue: check first</x-ui.badge></span>@endif</td>
                <td>{{ $service->suspension_reason ?: '—' }}@if ($service->provisioning_error)<span class="mt-0.5 block text-xs text-danger">{{ $service->provisioning_error }}</span>@endif</td>
            </tr>
        @endforeach
    </x-ui.table>

    @foreach (['stopped' => ['Active here, suspended on the server', 'Unsuspend the ones that should run. For the others open the service and suspend it here too.'], 'missing' => ['Not found on this server', 'The username or the server saved here is wrong, or the account was deleted there.']] as $key => [$title, $text])
        @if ($lists[$key]->isNotEmpty())
            <h2 class="mt-8 font-display text-lg font-bold text-ink">{{ $title }} ({{ $lists[$key]->count() }})</h2>
            <p class="mb-3 text-sm text-ink-soft">{{ $text }}</p>
            @if ($key === 'stopped')
                <form id="unsuspend-form" method="POST" action="{{ route('admin.servers.suspensions.apply', $server) }}" class="mb-3"
                      data-confirm="Unsuspend the ticked accounts on {{ $server->name }}? Their websites and email start again.">
                    @csrf
                    <x-ui.button variant="outline" icon="circle-play" name="do" value="unsuspend">Unsuspend ticked accounts on the server</x-ui.button>
                </form>
            @endif
            <x-ui.table :label="$title">
                <x-slot:head>@if ($key === 'stopped')<th scope="col" class="w-10"><input type="checkbox" id="unsuspend-all" aria-label="Select all" class="size-4 rounded border-line-strong"></th>@endif<th scope="col">Client</th><th scope="col">Service</th><th scope="col">Username</th><th scope="col">Status here</th></x-slot:head>
                @foreach ($lists[$key] as $service)
                    <tr>
                        @if ($key === 'stopped')<td><input type="checkbox" name="ids[]" value="{{ $service->id }}" form="unsuspend-form" aria-label="Select {{ $service->username }}" class="unsuspend-row size-4 rounded border-line-strong"></td>@endif
                        <td>@include('admin.servers.partials.suspension-client')</td>
                        <td>{{ $service->name() }}<span class="block text-xs">{{ $service->domain }}</span></td>
                        <td>{{ $service->username }}</td>
                        <td><x-status :status="$service->status" /></td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    @endforeach

    @push('scripts')
    <script>
    document.getElementById('unsuspend-all')?.addEventListener('change', function () {
        document.querySelectorAll('.unsuspend-row').forEach(cb => { cb.checked = this.checked; });
    });
    document.getElementById('suspend-all')?.addEventListener('change', function () {
        document.querySelectorAll('.suspend-row').forEach(cb => { cb.checked = this.checked; }); // accounts not overdue are ticked by hand only
    });
    </script>
    @endpush
@endif
@endsection
