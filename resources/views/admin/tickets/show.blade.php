@extends('layouts.admin', ['title' => 'Ticket #'.$ticket->number])

@section('admin')
<x-ui.page-header icon="life-buoy" tone="rose" :title="$ticket->subject" :breadcrumb="[['Tickets', route('admin.tickets')], ['#'.$ticket->number]]">
    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$ticket->status" />
        <x-ui.badge variant="outline">#{{ $ticket->number }}</x-ui.badge>
        <span>@if ($ticket->user)<a href="{{ route('admin.clients.show', $ticket->user) }}" class="font-semibold text-cobalt hover:underline">{{ $ticket->user->name }}</a> · {{ $ticket->user->email }}@else<span class="font-semibold text-ink">{{ $ticket->requesterName() }}</span> · {{ $ticket->requesterEmail() }} <span class="pill-muted">Guest (no account, from WHMCS)</span>@endif @if ($ticket->service) · {{ $ticket->service->name() }} ({{ $ticket->service->domain }})@endif</span>
    </div>
</x-ui.page-header>

<div class="grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
    <div class="min-w-0">
        <ol class="grid gap-4" aria-label="Conversation">
            @foreach ($ticket->messages as $message)
                <li @class(['flex gap-3', 'flex-row-reverse' => $message->is_staff])>
                    <x-ui.avatar :name="$message->author_name" :variant="$message->is_staff ? 'gradient' : 'soft'" class="mt-1 max-sm:hidden" />
                    <div @class(['min-w-0 flex-1 rounded-xl border p-5 shadow-xs', 'border-cobalt/20 bg-cobalt-tint' => $message->is_staff, 'border-line-sky bg-paper' => ! $message->is_staff])>
                        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <p class="font-semibold text-ink">{{ $message->author_name }}@if ($message->is_staff) <x-ui.badge variant="solid" class="ml-1">Staff</x-ui.badge>@endif</p>
                            <time class="text-xs" datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->timezone('Asia/Kolkata')->format('j M Y, g:i a') }} IST</time>
                        </div>
                        <div class="mt-3 whitespace-pre-line break-words text-ink-strong">{{ $message->body }}</div>
                        <x-ticket.attachments :message="$message" route="admin.tickets.attachment" />
                    </div>
                </li>
            @endforeach
        </ol>

        <x-ui.card as="section" class="mt-6" aria-labelledby="h-reply" :padding="false">
            <x-ui.card.header border><x-ui.card.title id="h-reply">Reply to {{ $ticket->requesterName() }}</x-ui.card.title></x-ui.card.header>
            <form method="POST" action="{{ route('admin.tickets.reply', $ticket) }}" enctype="multipart/form-data" class="grid gap-4 p-6" novalidate>
                @csrf
                <x-ui.field name="body" id="f-reply" label="Message" type="textarea" rows="6" required />
                <x-ticket.attachments-input />
                <div class="flex flex-wrap items-end gap-3 border-t border-line-sky pt-4">
                    <x-ui.field name="status" id="f-after" label="Then set status" type="select" :options="['answered' => 'Answered', 'open' => 'Open', 'closed' => 'Closed']" />
                    <x-ui.button variant="primary" icon="send">Send reply</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>

    <aside class="min-w-0">
        <x-ui.card as="section" title="Ticket" description="Status, department and priority." class="xl:sticky xl:top-24">
            <form method="POST" action="{{ route('admin.tickets.update', $ticket) }}" class="grid gap-4">
                @csrf @method('PUT')
                <x-ui.field name="status" id="t-status" label="Status" type="select" :options="['open' => 'Open', 'answered' => 'Answered', 'customer_reply' => 'Awaiting our reply', 'closed' => 'Closed']" :value="$ticket->status" />
                <x-ui.field name="department" id="t-dept" label="Department" type="select" :options="\App\Services\Support\TicketService::departments()" :value="$ticket->department" />
                <x-ui.field name="priority" id="t-prio" label="Priority" type="select" :options="\App\Services\Support\TicketService::PRIORITIES" :value="$ticket->priority" />
                <x-ui.button variant="outline" class="w-fit">Update</x-ui.button>
            </form>
        </x-ui.card>
    </aside>
</div>
@endsection
