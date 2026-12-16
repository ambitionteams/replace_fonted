@extends('layouts.admin', ['title' => 'Tickets'])

@section('admin')
<x-ui.page-header icon="life-buoy" tone="rose" title="Tickets" description="The support queue. Waiting for us shows open tickets and new customer replies. Latest reply on top: click Last reply to flip the order.">
    <x-slot:actions>
        @can('tickets.reply')
            <x-ui.button variant="primary" icon="plus" :href="route('admin.tickets.create')">Open ticket</x-ui.button>
        @endcan
    </x-slot:actions>
</x-ui.page-header>

@include('admin.partials.search', ['placeholder' => 'Ticket number, client email or name, subject', 'q' => $q, 'selected' => ['status' => $status, 'sort' => $sort], 'filters' => [
    'status' => ['Show', ['waiting' => 'Waiting for us', 'all' => 'All', 'answered' => 'Answered', 'closed' => 'Closed']],
    'department' => ['Department', ['' => 'All'] + \App\Services\Support\TicketService::departments()],
    'sort' => ['Order', ['newest' => 'Latest reply first', 'oldest' => 'Oldest reply first']],
]])

<x-ui.table label="Tickets" :empty="$tickets->isEmpty()" :empty-title="$q !== '' ? 'No ticket matches' : 'No tickets here'" :empty-text="$q !== '' ? 'Nothing found for “'.$q.'”. Try the number without letters, or the client\'s email.' : 'Nothing is waiting in this view.'" empty-icon="life-buoy">
    <x-slot:head><th scope="col">Ticket</th><th scope="col">Client</th><th scope="col">Department</th><th scope="col">Priority</th><th scope="col" aria-sort="{{ $sort === 'oldest' ? 'ascending' : 'descending' }}"><a href="{{ request()->fullUrlWithQuery(['sort' => $sort === 'oldest' ? 'newest' : 'oldest', 'page' => null]) }}" class="inline-flex items-center gap-1 hover:text-cobalt hover:underline" title="{{ $sort === 'oldest' ? 'Show the latest reply first' : 'Show the oldest reply first' }}">Last reply <x-lucide :name="$sort === 'oldest' ? 'arrow-up' : 'arrow-down'" class="size-3.5" /></a></th><th scope="col">Status</th></x-slot:head>
    @foreach ($tickets as $ticket)
        <tr>
            <td class="min-w-56"><a href="{{ route('admin.tickets.show', $ticket) }}" class="font-semibold text-ink hover:text-cobalt hover:underline"><span class="text-cobalt">#{{ $ticket->number }}</span> {{ \Illuminate\Support\Str::limit($ticket->subject, 50) }}</a></td>
            <td class="max-w-[14rem]"><span class="block truncate" title="{{ $ticket->requesterEmail() }}">{{ $ticket->requesterEmail() }}@unless ($ticket->user) <span class="pill-muted">Guest</span>@endunless</span></td>
            <td>{{ $ticket->departmentName() }}</td>
            <td>@php $prio = $ticket->priority; @endphp<x-ui.badge :variant="['high' => 'danger', 'urgent' => 'danger', 'medium' => 'warning'][$prio] ?? 'muted'">{{ \App\Services\Support\TicketService::PRIORITIES[$prio] ?? $prio }}</x-ui.badge></td>
            <td class="whitespace-nowrap">{{ $ticket->last_reply_at?->diffForHumans() }}</td>
            <td><x-status :status="$ticket->status" /></td>
        </tr>
    @endforeach
</x-ui.table>
<div class="mt-4">{{ $tickets->links('admin.partials.pager') }}</div>
@endsection
