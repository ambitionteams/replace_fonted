@extends('layouts.dashboard', ['title' => 'Ticket #'.$ticket->number])

@section('dashboard')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('dashboard.tickets') }}" class="font-semibold text-cobalt hover:underline">Support tickets</a> <span aria-hidden="true">/</span> #{{ $ticket->number }}</nav>

<div class="mt-3 flex flex-wrap items-start justify-between gap-4">
    <div class="min-w-0">
        <h1 class="break-words text-3xl font-bold">{{ $ticket->subject }}</h1>
        <p class="mt-2 flex flex-wrap items-center gap-2 text-sm">
            <x-status :status="$ticket->status" />
            <span>#{{ $ticket->number }} · {{ $ticket->departmentName() }} · {{ \App\Services\Support\TicketService::PRIORITIES[$ticket->priority] ?? ucfirst($ticket->priority) }} priority</span>
            @if ($ticket->service)<span>· <a href="{{ route('dashboard.services.show', $ticket->service) }}" class="font-semibold text-cobalt hover:underline">{{ $ticket->service->name() }}</a></span>@endif
        </p>
    </div>
    @if ($ticket->status !== 'closed')
        <form method="POST" action="{{ route('dashboard.tickets.close', $ticket) }}" data-confirm="Close this ticket? You can reopen it by replying.">
            @csrf
            <button class="btn-outline py-2 text-sm"><x-lucide name="circle-check" class="size-4" />Mark as solved</button>
        </form>
    @endif
</div>

<ol class="mt-8 space-y-4" aria-label="Conversation">
    @foreach ($ticket->messages as $message)
        <li class="rounded-[var(--radius-panel)] border p-5 sm:p-6 {{ $message->is_staff ? 'border-line-sky bg-cobalt-tint sm:mr-10' : 'border-line-sky bg-paper sm:ml-10' }}">
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <p class="flex items-center gap-2 font-semibold text-ink">
                    <span class="grid size-7 place-items-center rounded-full {{ $message->is_staff ? 'bg-cobalt text-paper' : 'bg-line-sky text-cobalt' }}"><x-lucide :name="$message->is_staff ? 'headset' : 'user-round'" class="size-4" /></span>
                    {{ $message->author_name }}@if ($message->is_staff) <span class="font-normal text-ink-soft">· {{ config('ambition.brand') }} support</span>@endif
                </p>
                <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->timezone('Asia/Kolkata')->format('j M Y, g:i a') }} IST</time>
            </div>
            <div class="mt-3 whitespace-pre-line break-words text-ink-strong">{{ $message->body }}</div>
            <x-ticket.attachments :message="$message" />
        </li>
    @endforeach
</ol>

<form method="POST" action="{{ route('dashboard.tickets.reply', $ticket) }}" enctype="multipart/form-data" class="card mt-8 p-6" novalidate>
    @csrf
    <label for="f-reply" class="field-label">{{ $ticket->status === 'closed' ? 'Reply to reopen this ticket' : 'Your reply' }}</label>
    <textarea id="f-reply" name="body" rows="5" required class="field" @error('body') aria-invalid="true" aria-describedby="f-reply-error" @enderror>{{ old('body') }}</textarea>
    @error('body')<p id="f-reply-error" class="field-error">{{ $message }}</p>@enderror
    <x-ticket.attachments-input class="mt-4" />
    <button class="btn-primary mt-4">Send reply</button>
</form>
@endsection
