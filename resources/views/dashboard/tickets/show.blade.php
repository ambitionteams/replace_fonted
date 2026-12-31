@extends('layouts.client', ['title' => 'Ticket #'.$ticket->number])

@section('client')
<x-ui.page-header icon="life-buoy" tone="rose" :title="$ticket->subject" :breadcrumb="[['Support tickets', route('dashboard.tickets')], ['#'.$ticket->number]]" class="[&_h1]:break-words">
    <p class="mt-2 flex flex-wrap items-center gap-2 text-sm">
        <x-status :status="$ticket->status" />
        <span>#{{ $ticket->number }} · {{ $ticket->departmentName() }} · {{ \App\Services\Support\TicketService::PRIORITIES[$ticket->priority] ?? ucfirst($ticket->priority) }} priority</span>
        @if ($ticket->service && $ticket->service->user_id === $ticket->user_id)<span>· <a href="{{ route('dashboard.services.show', $ticket->service) }}" class="font-semibold text-cobalt hover:underline">{{ $ticket->service->name() }}</a></span>@endif
    </p>
    @if ($ticket->status !== 'closed')
        <x-slot:actions>
            <x-ui.button type="button" variant="outline" icon="circle-check" data-dialog-open="close-ticket">Mark as solved</x-ui.button>
        </x-slot:actions>
    @endif
</x-ui.page-header>

@if ($ticket->status !== 'closed')
    <x-ui.dialog.confirm id="close-ticket" title="Close this ticket?" :action="route('dashboard.tickets.close', $ticket)" variant="primary" icon="circle-check" confirm="Mark as solved">
        You can reopen it any time by replying.
    </x-ui.dialog.confirm>
@endif

<ol class="space-y-5" aria-label="Conversation">
    @foreach ($ticket->messages as $message)
        @php $staff = $message->is_staff; @endphp
        <li @class(['flex items-start gap-3', 'flex-row-reverse' => ! $staff])>
            @if ($staff)
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-linear-to-br from-cobalt to-indigo text-paper max-sm:hidden" aria-hidden="true"><x-lucide name="headset" class="size-4.5" /></span>
            @else
                <x-ui.avatar :name="$message->author_name" variant="soft" class="max-sm:hidden" />
            @endif
            <article @class([
                'min-w-0 flex-1 rounded-2xl border p-4 shadow-xs sm:max-w-[85%] sm:p-5',
                'rounded-tl-md border-line-sky bg-paper' => $staff,
                'rounded-tr-md border-cobalt/20 bg-cobalt-tint' => ! $staff,
            ])>
                <header class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm">
                    <p class="flex flex-wrap items-center gap-2 font-semibold text-ink">
                        {{ $message->author_name }}
                        @if ($staff)<x-ui.badge variant="solid">{{ config('ambition.brand') }} support</x-ui.badge>@else<x-ui.badge variant="outline">You</x-ui.badge>@endif
                    </p>
                    <time class="text-xs" datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->timezone('Asia/Kolkata')->format('j M Y, g:i a') }} IST</time>
                </header>
                <div class="mt-3 whitespace-pre-line break-words text-ink-strong">{{ $message->body }}</div>
                <x-ticket.attachments :message="$message" />
            </article>
        </li>
    @endforeach
</ol>

<form method="POST" action="{{ route('dashboard.tickets.reply', $ticket) }}" enctype="multipart/form-data" class="mt-8" novalidate>
    @csrf
    <x-ui.card>
        <x-ui.card.content class="space-y-4 pt-6">
            <x-ui.field name="body" id="f-reply" :label="$ticket->status === 'closed' ? 'Reply to reopen this ticket' : 'Your reply'" type="textarea" rows="5" required />
            <x-ticket.attachments-input />
        </x-ui.card.content>
        <x-ui.card.footer class="justify-end">
            <x-ui.button variant="primary" icon="send">Send reply</x-ui.button>
        </x-ui.card.footer>
    </x-ui.card>
</form>
@endsection
