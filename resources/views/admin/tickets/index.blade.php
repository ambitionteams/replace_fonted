@extends('layouts.admin', ['title' => 'Tickets'])

@section('admin')
<h1 class="text-3xl font-bold">Tickets</h1>
@include('admin.partials.search', ['filters' => [
    'status' => ['Show', ['waiting' => 'Waiting for us', 'all' => 'All', 'answered' => 'Answered', 'closed' => 'Closed']],
    'department' => ['Department', ['' => 'All'] + \App\Services\Support\TicketService::departments()],
]])

<div class="card mt-6 overflow-x-auto p-2">
    <table class="data-table w-full min-w-[48rem]">
        <caption class="sr-only">Tickets</caption>
        <thead><tr><th scope="col">Ticket</th><th scope="col">Client</th><th scope="col">Department</th><th scope="col">Priority</th><th scope="col">Last reply</th><th scope="col">Status</th></tr></thead>
        <tbody>
            @forelse ($tickets as $ticket)
                <tr>
                    <td><a href="{{ route('admin.tickets.show', $ticket) }}" class="font-semibold text-cobalt hover:underline">#{{ $ticket->number }} {{ \Illuminate\Support\Str::limit($ticket->subject, 50) }}</a></td>
                    <td class="break-all">{{ $ticket->user->email }}</td>
                    <td>{{ $ticket->departmentName() }}</td>
                    <td>{{ \App\Services\Support\TicketService::PRIORITIES[$ticket->priority] ?? $ticket->priority }}</td>
                    <td>{{ $ticket->last_reply_at?->diffForHumans() }}</td>
                    <td><x-status :status="$ticket->status" /></td>
                </tr>
            @empty
                <tr><td colspan="6">No tickets here.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $tickets->links('admin.partials.pager') }}
@endsection
