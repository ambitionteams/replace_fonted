@extends('layouts.admin', ['title' => $client ? 'Log of '.$client->name : 'Client log'])

@php $ist = fn ($date) => $date?->timezone('Asia/Kolkata')->format('j M Y, g:i a'); @endphp

@section('admin')
@if ($client)
    <x-ui.page-header icon="scroll-text" tone="violet" :title="'Log of '.$client->name" :breadcrumb="[['Clients', route('admin.clients')], [$client->name, route('admin.clients.show', $client)], ['Log']]"
        description="Emails and reminders sent, tickets and replies, invoices, payments, renewals and every change, newest first." />
    <dl class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([['Reminders sent', $summary['reminders'], $summary['last_reminder'] ? 'Last on '.$ist($summary['last_reminder']) : 'None yet', 'reminders'], ['Emails sent', $summary['emails'], 'Reminders included', 'emails'],
            ['Tickets', $summary['tickets'], 'Opened in total', 'tickets'], ['Unpaid invoices', $summary['unpaid'], 'Open now', 'invoices']] as [$label, $count, $note, $filter])
            <a href="{{ route('admin.clients.log', ['user' => $client, 'type' => $filter]) }}" class="card block p-4 hover:border-cobalt"><dt class="text-sm">{{ $label }}</dt><dd class="price font-display text-2xl font-bold text-ink">{{ $count }}</dd><dd class="text-xs">{{ $note }}</dd></a>
        @endforeach
    </dl>
@else
    <x-ui.page-header icon="scroll-text" tone="violet" title="Client log" description="What happened with every client, in one place: emails, reminders, tickets, invoices, payments, renewals and changes. Staff settings and server work are in the Audit log.">
        <x-slot:actions><x-ui.button variant="outline" icon="shield-check" :href="route('admin.audit')">Audit log</x-ui.button></x-slot:actions>
    </x-ui.page-header>
@endif

<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <div class="flex flex-wrap items-end gap-3">
        @unless ($client)
            <div class="grid min-w-0 flex-1 basis-56 gap-1.5 sm:max-w-md">
                <x-ui.label for="l-q">Client</x-ui.label>
                <x-ui.input id="l-q" name="q" type="search" icon="search" :value="$q" placeholder="Name, email, domain or client number" />
            </div>
        @endunless
        <div class="grid gap-1.5"><x-ui.label for="l-type">Show</x-ui.label><x-ui.select id="l-type" name="type" :options="\App\Services\Audit\ActivityLog::TYPES" :value="$type" /></div>
        <div class="grid gap-1.5"><x-ui.label for="l-from">From</x-ui.label><x-ui.input id="l-from" name="from" type="date" :value="$from" /></div>
        <div class="grid gap-1.5"><x-ui.label for="l-to">To</x-ui.label><x-ui.input id="l-to" name="to" type="date" :value="$to" /></div>
        <x-ui.button variant="outline" icon="list-filter">Filter</x-ui.button>
        @if ($q !== '' || $type !== '' || $from || $to)<x-ui.button variant="ghost" :href="url()->current()">Reset</x-ui.button>@endif
    </div>
</form>

<x-ui.table label="Log" :empty="$entries->isEmpty()" empty-title="Nothing recorded here" empty-text="Try another type or other dates." empty-icon="scroll-text">
    <x-slot:head><th scope="col">When</th>@unless ($client)<th scope="col">Client</th>@endunless<th scope="col">What happened</th><th scope="col">By</th></x-slot:head>
    @foreach ($entries as $e)
        <tr>
            <td class="whitespace-nowrap"><time datetime="{{ $e['at']?->toIso8601String() }}">{{ $ist($e['at']) }}</time></td>
            @unless ($client)
                <td class="max-w-[14rem]">@if ($e['client'])<a href="{{ route('admin.clients.log', $e['client']) }}" class="font-semibold text-cobalt hover:underline">{{ $e['client']->name }}</a>@if ($e['client']->client_number)<span class="block text-xs">#{{ $e['client']->client_number }}</span>@endif @else<span class="text-sm">No client</span>@endif</td>
            @endunless
            <td>
                <div class="flex min-w-0 items-start gap-2.5">
                    <x-lucide :name="$e['icon']" class="mt-0.5 size-4 shrink-0 text-cobalt" />
                    <div class="min-w-0 break-words">
                        @if ($e['url'])<a href="{{ $e['url'] }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $e['title'] }}</a>@else<span class="font-semibold text-ink">{{ $e['title'] }}</span>@endif
                        @foreach ($e['detail'] as $line)<span class="block text-sm">{{ $line }}</span>@endforeach
                        @if (filled($e['body']))
                            <details class="mt-1"><summary class="cursor-pointer text-xs font-semibold text-cobalt hover:underline">Read the email</summary>
                                <pre class="mt-2 max-h-64 overflow-y-auto whitespace-pre-wrap break-words rounded-lg border border-line-sky bg-ice p-3 font-sans text-xs text-ink-strong">{{ $e['body'] }}</pre></details>
                        @endif
                    </div>
                </div>
            </td>
            <td class="text-sm">{{ $e['by'] }}@if ($e['ip'])<span class="block font-mono text-xs">{{ $e['ip'] }}</span>@endif</td>
        </tr>
    @endforeach
</x-ui.table>
<div class="mt-4">{{ $entries->links() }}</div>
@endsection
