@extends('layouts.admin', ['title' => 'Ticket #'.$ticket->number])

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.tickets') }}" class="font-semibold text-cobalt hover:underline">Tickets</a> <span aria-hidden="true">/</span> #{{ $ticket->number }}</nav>
<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="break-words text-3xl font-bold">{{ $ticket->subject }}</h1>
    <x-status :status="$ticket->status" />
</div>
<p class="mt-1 text-sm"><a href="{{ route('admin.clients.show', $ticket->user) }}" class="font-semibold text-cobalt hover:underline">{{ $ticket->user->name }}</a> · {{ $ticket->user->email }}@if ($ticket->service) · {{ $ticket->service->name() }} ({{ $ticket->service->domain }})@endif</p>

<div class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_18rem]">
    <div class="min-w-0">
        <ol class="space-y-4" aria-label="Conversation">
            @foreach ($ticket->messages as $message)
                <li class="rounded-[var(--radius-panel)] border border-line-sky p-5 {{ $message->is_staff ? 'bg-cobalt-tint' : 'bg-paper' }}">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <p class="font-semibold text-ink">{{ $message->author_name }}@if ($message->is_staff) <span class="font-normal text-ink-soft">· staff</span>@endif</p>
                        <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->timezone('Asia/Kolkata')->format('j M Y, g:i a') }} IST</time>
                    </div>
                    <div class="mt-3 whitespace-pre-line break-words text-ink-strong">{{ $message->body }}</div>
                    <x-ticket.attachments :message="$message" route="admin.tickets.attachment" />
                </li>
            @endforeach
        </ol>

        <form method="POST" action="{{ route('admin.tickets.reply', $ticket) }}" enctype="multipart/form-data" class="card mt-6 p-6" novalidate>
            @csrf
            <label for="f-reply" class="field-label">Reply to {{ $ticket->user->name }}</label>
            <textarea id="f-reply" name="body" rows="6" required class="field">{{ old('body') }}</textarea>
            @error('body')<p class="field-error">{{ $message }}</p>@enderror
            <x-ticket.attachments-input class="mt-4" />
            <div class="mt-4 flex flex-wrap items-end gap-3">
                <div>
                    <label for="f-after" class="field-label">Then set status</label>
                    <select id="f-after" name="status" class="field py-2.5"><option value="answered">Answered</option><option value="open">Open</option><option value="closed">Closed</option></select>
                </div>
                <button class="btn-primary">Send reply</button>
            </div>
        </form>
    </div>

    <aside>
        <form method="POST" action="{{ route('admin.tickets.update', $ticket) }}" class="card p-6">
            @csrf @method('PUT')
            <h2 class="text-xl font-bold">Ticket</h2>
            <label for="t-status" class="field-label mt-4">Status</label>
            <select id="t-status" name="status" class="field py-2.5">@foreach (['open' => 'Open', 'answered' => 'Answered', 'customer_reply' => 'Awaiting our reply', 'closed' => 'Closed'] as $v => $l)<option value="{{ $v }}" @selected($ticket->status === $v)>{{ $l }}</option>@endforeach</select>
            <label for="t-dept" class="field-label mt-4">Department</label>
            <select id="t-dept" name="department" class="field py-2.5">@foreach (\App\Services\Support\TicketService::departments() as $v => $l)<option value="{{ $v }}" @selected($ticket->department === $v)>{{ $l }}</option>@endforeach</select>
            <label for="t-prio" class="field-label mt-4">Priority</label>
            <select id="t-prio" name="priority" class="field py-2.5">@foreach (\App\Services\Support\TicketService::PRIORITIES as $v => $l)<option value="{{ $v }}" @selected($ticket->priority === $v)>{{ $l }}</option>@endforeach</select>
            <button class="btn-outline mt-5">Update</button>
        </form>
    </aside>
</div>
@endsection
