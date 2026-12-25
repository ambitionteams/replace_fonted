@extends('layouts.client', ['title' => 'Support tickets'])

@section('client')
<x-ui.page-header icon="life-buoy" tone="rose" title="Support tickets" :description="config('ambition.contact.hours')">
    <x-slot:actions>
        <x-ui.button variant="primary" icon="message-square-plus" :href="route('dashboard.tickets.create')">Open a ticket</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if ($tickets->total() > 0 || $q !== '')
    <x-ui.list-search label="Search your tickets" placeholder="Ticket number or subject" :count="$tickets->total()" />
@endif

<x-ui.table :empty="$tickets->isEmpty()" label="Your tickets" caption="Your support tickets" class="[&_caption]:sr-only">
    <x-slot:head><th scope="col">Ticket</th><th scope="col">Department</th><th scope="col">Status</th><th scope="col">Last update</th></x-slot:head>
    <x-slot:emptyState>
        @if ($q !== '')
        <x-ui.empty-state icon="search" title="No ticket matches" description="Check the spelling, or clear the search to see all." class="border-0" />
        @else
        <x-ui.empty-state icon="life-buoy" title="No tickets yet" description="Something not working, or a billing question? We're here." class="border-0">
            <x-ui.button variant="primary" icon="message-square-plus" :href="route('dashboard.tickets.create')">Open a ticket</x-ui.button>
        </x-ui.empty-state>
        @endif
    </x-slot:emptyState>
    @foreach ($tickets as $ticket)
        <tr @class(['bg-cobalt-tint/40' => $ticket->status === 'answered'])>
            <td class="max-w-[28rem]">
                <a href="{{ route('dashboard.tickets.show', $ticket) }}" class="block truncate font-semibold text-ink hover:text-cobalt"><span class="text-ink-soft">#{{ $ticket->number }}</span> {{ $ticket->subject }}</a>
                @if ($ticket->status === 'answered')<span class="text-xs font-semibold text-cobalt">New reply from our team</span>@endif
            </td>
            <td class="whitespace-nowrap">{{ $ticket->departmentName() }}</td>
            <td><x-status :status="$ticket->status" /></td>
            <td class="whitespace-nowrap">{{ $ticket->last_reply_at?->diffForHumans() }}</td>
        </tr>
    @endforeach
</x-ui.table>
<x-ui.pagination :paginator="$tickets" class="mt-6" />
@endsection
