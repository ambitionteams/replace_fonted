@extends('layouts.client', ['title' => 'Open a ticket'])

@php
    $department = old('department', $usdt ? 'billing' : 'support');
    $departmentIcons = ['support' => 'wrench', 'billing' => 'receipt-indian-rupee', 'sales' => 'shopping-bag'];
    $serviceOptions = $services->mapWithKeys(fn ($s) => [$s->id => $s->name().($s->domain ? ' ('.$s->domain.')' : '')])->all();
    $priorityOptions = collect(\App\Services\Support\TicketService::PRIORITIES)->map(fn ($label, $key) => $key === 'high' ? 'High: something is down' : $label)->all();
@endphp

@section('client')
<x-ui.page-header icon="life-buoy" tone="rose" title="Open a ticket" :breadcrumb="[['Support tickets', route('dashboard.tickets')], ['New']]"
                  description="Tell us what you see and what you expected. Screenshots or error messages help us fix it faster." />

<div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_18rem]">
    <form method="POST" action="{{ route('dashboard.tickets.store') }}" enctype="multipart/form-data" class="min-w-0" novalidate>
        @csrf
        <x-ui.card>
            <x-ui.card.content class="space-y-6 pt-6">
                <fieldset>
                    <legend class="text-sm font-semibold text-ink">Department</legend>
                    <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-3">
                        @foreach (\App\Services\Support\TicketService::departments() as $key => $label)
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-line-strong bg-paper p-4 shadow-xs transition-colors hover:border-cobalt/50 has-checked:border-cobalt has-checked:bg-cobalt-tint/50 has-checked:ring-1 has-checked:ring-cobalt has-focus-visible:ring-[3px] has-focus-visible:ring-ring/25">
                                <input type="radio" name="department" value="{{ $key }}" class="ui-radio" @checked($department === $key)>
                                <x-lucide :name="$departmentIcons[$key] ?? 'life-buoy'" class="size-4 text-cobalt" />
                                <span class="text-sm font-semibold text-ink">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('department')<p class="mt-2 text-sm font-medium text-danger">{{ $message }}</p>@enderror
                </fieldset>

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <x-ui.field name="service_id" id="f-service" label="Related service (optional)" type="select" :options="$serviceOptions" placeholder="None" :value="old('service_id', $selected)" />
                    <x-ui.field name="priority" id="f-priority" label="Priority" type="select" :options="$priorityOptions" :value="old('priority', 'normal')" />
                </div>

                <x-ui.field name="subject" label="Subject" :value="old('subject', $usdt ? 'USDT payment not added: '.$usdt->amountText().' USDT' : null)" maxlength="150" placeholder="Example: Website shows a 500 error after a plugin update" required />

                <x-ui.field name="body" id="f-body" label="Message" type="textarea" rows="8" :value="old('body', $usdt ? 'Payment ID: USDT-'.$usdt->id.PHP_EOL.'Amount: '.$usdt->amountText().' USDT on '.$usdt->networkName().PHP_EOL.'Started: '.$usdt->created_at->timezone('Asia/Kolkata')->format('j M Y, H:i').' IST'.PHP_EOL.'Transaction ID: '.PHP_EOL.PHP_EOL.'I have attached a screenshot of the payment.' : null)" required hint="Never send passwords here. If we need access, we'll ask for a temporary login." />

                <x-ticket.attachments-input />
            </x-ui.card.content>
            <x-ui.card.footer class="justify-end">
                <x-ui.button variant="outline" type="button" :href="route('dashboard.tickets')">Cancel</x-ui.button>
                <x-ui.button variant="primary" icon="send">Open ticket</x-ui.button>
            </x-ui.card.footer>
        </x-ui.card>
    </form>

    <aside class="min-w-0 space-y-4">
        <x-ui.card title="Faster help">
            <ul class="space-y-3 text-sm">
                <li class="flex gap-2.5"><x-lucide name="circle-check" class="mt-0.5 size-4 shrink-0 text-emerald" />Pick the service so we see its server and plan.</li>
                <li class="flex gap-2.5"><x-lucide name="circle-check" class="mt-0.5 size-4 shrink-0 text-emerald" />Paste the exact error and the page address.</li>
                <li class="flex gap-2.5"><x-lucide name="circle-check" class="mt-0.5 size-4 shrink-0 text-emerald" />On call or WhatsApp, quote your support PIN.</li>
            </ul>
        </x-ui.card>
        <x-ui.card title="Support hours">
            <p class="text-sm">{{ config('ambition.contact.hours') }}</p>
        </x-ui.card>
    </aside>
</div>
@endsection
