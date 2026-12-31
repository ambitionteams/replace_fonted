@extends('layouts.admin', ['title' => 'Mass mail'])

@section('admin')
<x-ui.page-header icon="send" tone="rose" title="Mass mail" description="Send announcements, maintenance notices, or renewal reminders to filtered clients. Every email is queued and logged in each client's Email tab.">
    <x-slot:actions>
        <x-ui.button variant="outline" icon="mail" :href="route('admin.email-templates')">Email templates</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-[24rem_minmax(0,1fr)]">
    {{-- Left column: Audience filter + Live match count --}}
    <div class="grid min-w-0 gap-6">
        <x-ui.card as="section" title="1. Choose recipients" description="Filter which client accounts receive this message.">
            <form method="GET" action="{{ route('admin.mass-mail') }}" class="grid gap-3">
                <x-ui.field name="status" id="mm-status" label="Account status" type="select"
                    :options="['' => 'All accounts', 'active' => 'Active clients', 'inactive' => 'Inactive', 'closed' => 'Closed']"
                    :value="$filters['status']" />

                <x-ui.field name="service_status" id="mm-svc-status" label="Has service with status" type="select"
                    :options="['' => 'Any', 'active' => 'Active service', 'pending' => 'Pending service', 'suspended' => 'Suspended service']"
                    :value="$filters['service_status']" />

                <x-ui.field name="group" id="mm-group" label="Product group" type="select"
                    :options="['' => 'All product groups'] + $groups"
                    :value="$filters['group']" />

                <x-ui.field name="currency" id="mm-currency" label="Billing currency" type="select"
                    :options="['' => 'All currencies'] + array_combine($currencies, $currencies)"
                    :value="$filters['currency']" />

                <div class="flex flex-wrap items-center gap-2 pt-2">
                    <x-ui.button type="submit" variant="outline" icon="list-filter">Update audience</x-ui.button>
                    <x-ui.button variant="ghost" :href="route('admin.mass-mail')">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card as="section" aria-label="Matched recipients summary">
            <div class="flex items-center justify-between gap-2">
                <span class="text-sm font-semibold text-ink">Matched recipients</span>
                <x-ui.badge :variant="$recipientCount > 0 ? 'info' : 'muted'" dot>{{ number_format($recipientCount) }} {{ str('client')->plural($recipientCount) }}</x-ui.badge>
            </div>
            @unless (\App\Support\WhmcsSync::closed())<p class="mt-2 text-xs text-ink-soft">Clients imported from WHMCS are left out until WHMCS is closed (WHMCS import page).</p>@endunless
            @if ($sampleRecipients->isNotEmpty())
                <ul class="mt-3 divide-y divide-line-sky text-xs">
                    @foreach ($sampleRecipients as $r)
                        <li class="flex items-center justify-between gap-2 py-1.5">
                            <span class="truncate font-semibold text-ink">{{ $r->name }}</span>
                            <span class="truncate text-ink-soft">{{ $r->email }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($recipientCount > $sampleRecipients->count())
                    <p class="mt-2 text-xs text-ink-soft">…and {{ number_format($recipientCount - $sampleRecipients->count()) }} more.</p>
                @endif
            @else
                <p class="mt-2 text-xs text-ink-soft">No clients match these filters.</p>
            @endif
        </x-ui.card>
    </div>

    {{-- Right column: Compose & send --}}
    <x-ui.card as="section" class="min-w-0" :padding="false" aria-labelledby="h-compose">
        <x-ui.card.header border>
            <x-ui.card.title id="h-compose" class="flex items-center gap-2"><x-lucide name="send" class="size-5 text-cobalt" />2. Compose message</x-ui.card.title>
            <x-ui.card.description>Personalize with <code class="font-mono">&#123;&#123;client_name&#125;&#125;</code>, <code class="font-mono">&#123;&#123;client_email&#125;&#125;</code>, <code class="font-mono">&#123;&#123;client_number&#125;&#125;</code>, and <code class="font-mono">&#123;&#123;brand&#125;&#125;</code>.</x-ui.card.description>
        </x-ui.card.header>

        <form method="POST" action="{{ route('admin.mass-mail.send') }}" class="grid gap-4 p-6" novalidate>
            @csrf
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
            <input type="hidden" name="service_status" value="{{ $filters['service_status'] }}">
            <input type="hidden" name="group" value="{{ $filters['group'] }}">
            <input type="hidden" name="currency" value="{{ $filters['currency'] }}">

            <x-ui.field name="subject" id="mm-subject" label="Subject"
                :value="old('subject', 'Important service update | '.config('ambition.brand'))" required />

            <x-ui.field name="body" id="mm-body" type="textarea" rows="11" label="Message body"
                :value="old('body', 'Dear {{client_name}},'.PHP_EOL.PHP_EOL.PHP_EOL.PHP_EOL.'Regards,'.PHP_EOL.'{{brand}}')" required />

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-sky pt-4">
                <p class="text-xs text-ink-soft">Sends to <strong>{{ number_format($recipientCount) }}</strong> matched {{ str('client')->plural($recipientCount) }} via queue.</p>
                <x-ui.button type="submit" variant="primary" icon="send" :disabled="$recipientCount === 0">Send mass mail</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</div>
@endsection
