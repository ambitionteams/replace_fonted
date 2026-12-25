{{-- What happens to the live items when an order is cancelled or marked as fraud. $key keeps the ids apart. --}}
@if ($live->isNotEmpty())
    <p class="mt-2">Active services in it are cancelled too, so the client no longer sees them as active: <span class="font-semibold text-ink">{{ $live->map(fn ($s) => $s->name().($s->domain ? ' ('.$s->domain.')' : ''))->implode(', ') }}</span>.</p>
    <fieldset class="mt-3 grid gap-2">
        <legend class="mb-1 font-semibold text-ink">Account on the server</legend>
        <x-ui.radio name="server" value="suspend" id="{{ $key }}-suspend" label="Suspend it" description="The website stops, the files stay." checked />
        @if (auth()->user()->hasPermission('services.manage'))
            <x-ui.radio name="server" value="terminate" id="{{ $key }}-terminate" label="Delete it with all files" description="This cannot be undone." />
        @endif
        <x-ui.radio name="server" value="keep" id="{{ $key }}-keep" label="Leave it running" description="Only the status here changes." />
    </fieldset>
@endif
@if ($liveDomains->isNotEmpty())
    <div class="mt-3"><x-ui.checkbox name="cancel_domains" value="1" id="{{ $key }}-domains" :label="'Also cancel '.$liveDomains->pluck('name')->implode(', ').' here'" description="A registered domain stays registered at the registrar either way." /></div>
@endif
@if ($payment === 'paid')
    <p class="mt-3">The paid invoice stays paid. Refund it from the invoice page if the money goes back.</p>
@endif
