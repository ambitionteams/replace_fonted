@extends('layouts.admin', ['title' => 'Open ticket'])

@section('admin')
<x-ui.page-header icon="life-buoy" tone="rose" title="Open ticket" :breadcrumb="[['Tickets', route('admin.tickets')], ['Open ticket']]"
    description="Open a ticket for a client, like WHMCS Open Ticket. The client sees it in their client area and gets an email with a link to reply." />

<section class="card p-6" aria-labelledby="h-client">
    <h2 id="h-client" class="flex items-center gap-3 font-display text-lg font-semibold text-ink"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-cobalt-tint text-sm font-bold text-cobalt" aria-hidden="true">1</span>Client</h2>
    @if ($client)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line-sky bg-cloud px-4 py-3">
            <p class="min-w-0"><span class="font-semibold text-ink">{{ $client->name }}</span> · Client #{{ $client->client_number ?? $client->id }} · <span class="break-all">{{ $client->email }}</span>{{ $client->company ? ' · '.$client->company : '' }}</p>
            <x-ui.button variant="outline" size="sm" icon="repeat" :href="route('admin.tickets.create')">Change client</x-ui.button>
        </div>
    @else
        <form method="GET" action="{{ route('admin.tickets.create') }}" class="mt-4 flex flex-wrap items-end gap-3" role="search">
            <div class="min-w-0 flex-1 sm:max-w-md">
                <x-ui.label for="find" class="mb-1.5">Find a client</x-ui.label>
                <x-ui.input id="find" name="find" type="search" icon="search" :value="$find" placeholder="Email, name, client ID, domain or support PIN" autofocus />
            </div>
            <x-ui.button variant="outline" icon="search">Search</x-ui.button>
        </form>
        @if ($find !== '')
            <ul class="mt-4 divide-y divide-line-sky rounded-lg border border-line-sky" aria-label="Matching clients">
                @forelse ($matches as $m)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <span class="min-w-0"><span class="font-semibold text-ink">{{ $m->name }}</span> · Client #{{ $m->client_number ?? $m->id }} · <span class="break-all">{{ $m->email }}</span>{{ $m->company ? ' · '.$m->company : '' }}</span>
                        <a href="{{ route('admin.tickets.create', ['client' => $m->id]) }}" class="btn-soft px-3 py-1.5 text-sm">Open ticket for this client</a>
                    </li>
                @empty
                    <li class="px-4 py-3">No client matches "{{ $find }}".</li>
                @endforelse
            </ul>
            @if ($matches->count() >= 20)<p class="mt-2 text-sm">Showing the first 20 matches. Type more of the email or the client ID to narrow it down.</p>@endif
        @endif
    @endif
</section>

@if ($client)
<x-ui.card as="section" class="mt-6" aria-labelledby="h-message" :padding="false">
    <x-ui.card.header border>
        <x-ui.card.title id="h-message"><span class="inline-flex items-center gap-3"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-cobalt-tint text-sm font-bold text-cobalt" aria-hidden="true">2</span>Message</span></x-ui.card.title>
    </x-ui.card.header>
    <form method="POST" action="{{ route('admin.tickets.store') }}" enctype="multipart/form-data" class="grid gap-4 p-6" novalidate>
        @csrf
        <input type="hidden" name="user_id" value="{{ $client->id }}">
        @error('user_id')<x-ui.alert variant="destructive">{{ $message }}</x-ui.alert>@enderror
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.field name="department" id="f-dept" label="Department" type="select" :options="\App\Services\Support\TicketService::departments()" value="support" required />
            <x-ui.field name="priority" id="f-prio" label="Priority" type="select" :options="\App\Services\Support\TicketService::PRIORITIES" value="normal" required />
            <x-ui.field name="service_id" id="f-service" label="Related service" type="select" class="sm:col-span-2"
                :options="['' => 'None'] + $services->mapWithKeys(fn ($s) => [$s->id => $s->name().($s->domain ? ' ('.$s->domain.')' : '')])->all()" />
        </div>
        <x-ui.field name="subject" id="f-subject" label="Subject" maxlength="150" required />
        <x-ui.field name="body" id="f-body" label="Message" type="textarea" rows="7" required />
        <x-ticket.attachments-input />
        <div class="flex flex-wrap items-end gap-4 border-t border-line-sky pt-4">
            <x-ui.field name="status" id="f-status" label="Then set status" type="select" :options="['answered' => 'Answered (waiting for the client)', 'open' => 'Open', 'closed' => 'Closed']" value="answered" />
            <x-ui.switch name="send_email" value="1" id="f-email" label="Email the client" description="Sends the message and a link to the ticket." :checked="$errors->any() ? (bool) old('send_email') : true" />
            <x-ui.button variant="primary" icon="send" class="ml-auto">Open ticket</x-ui.button>
        </div>
    </form>
</x-ui.card>
@endif
@endsection
