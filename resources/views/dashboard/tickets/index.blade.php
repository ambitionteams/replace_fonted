@extends('layouts.dashboard', ['title' => 'Support tickets'])

@section('dashboard')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">Support tickets</h1>
        <p class="mt-1">{{ config('ambition.contact.hours') }}</p>
    </div>
    <a href="{{ route('dashboard.tickets.create') }}" class="btn-primary"><x-lucide name="message-square-plus" class="size-4" />Open a ticket</a>
</div>

@if ($tickets->isEmpty())
    <div class="card mt-8 p-8 text-center">
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="life-buoy" class="size-6" /></span>
        <p class="mt-4 text-lg font-semibold text-ink">No tickets yet</p>
        <p class="mt-1">Something not working, or a billing question? We're here.</p>
    </div>
@else
    <ul class="mt-8 space-y-3">
        @foreach ($tickets as $ticket)
            <li>
                <a href="{{ route('dashboard.tickets.show', $ticket) }}" class="card flex flex-wrap items-center gap-x-6 gap-y-2 p-5 transition hover:border-cobalt">
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-semibold text-ink">#{{ $ticket->number }} {{ $ticket->subject }}</span>
                        <span class="text-sm">{{ $ticket->departmentName() }} · updated {{ $ticket->last_reply_at?->diffForHumans() }}</span>
                    </span>
                    <x-status :status="$ticket->status" />
                </a>
            </li>
        @endforeach
    </ul>
    <div class="mt-6">{{ $tickets->links() }}</div>
@endif
@endsection
