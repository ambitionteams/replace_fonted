@extends('layouts.admin', ['title' => 'Renewals'])

@php
    use App\Models\ExpiryReminder;
    use App\Services\Billing\ExpiryReminders;
    $when = fn (int $left) => match (true) {
        $left === 0 => 'Today', $left === 1 => 'Tomorrow', $left > 1 => "In {$left} days", default => abs($left).' '.str('day')->plural(abs($left)).' ago',
    };
@endphp

@section('admin')
<x-ui.page-header icon="calendar-clock" tone="amber-strong" title="Renewals" description="Domains and services that expire, and the emails their clients got. Renewal invoices are never raised by themselves: only when the client presses Renew or you create one." />

@can('settings.notifications')
<x-ui.card as="section" class="mb-6" title="Expiry emails" description="Domains: 15, 7 and 1 day before, 1 day after (expired) and 5 days after (will be deleted soon). Hosting, VPS, email and other services: 5 and 1 day before, 1 day after. The texts are in Email templates.">
    <form method="POST" action="{{ route('admin.renewals.update') }}" class="space-y-4">
        @csrf @method('PUT')
        <x-ui.switch id="r-on" name="enabled" value="1" label="Send expiry emails" description="Every day at 10:00 am IST. {{ $dueOwn }} due now." :checked="$enabled" />
        @if ($whmcsClosed)
            <input type="hidden" name="whmcs" value="1">
        @else
            <x-ui.switch id="r-whmcs" name="whmcs" value="1" label="Also send to clients imported from WHMCS" :description="($dueAll - $dueOwn).' more due now. Keep this off while WHMCS sends its own reminders, or these clients get both.'" :checked="$whmcs" />
        @endif
        <x-ui.button variant="primary" icon="check">Save</x-ui.button>
    </form>
</x-ui.card>
@endcan

<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-0 flex-1 basis-64 gap-1.5 sm:max-w-lg">
            <x-ui.label for="r-q">Domain or client</x-ui.label>
            <x-ui.input id="r-q" name="q" type="search" icon="search" :value="$q" placeholder="Domain, client name, email or client number" />
        </div>
        <div class="grid min-w-[14rem] gap-1.5">
            <x-ui.label for="r-view">Show</x-ui.label>
            <x-ui.select id="r-view" name="view" :options="\App\Http\Controllers\Admin\RenewalController::VIEWS" :selected="$view" />
        </div>
        <div class="grid min-w-[7.5rem] gap-1.5">
            <x-ui.label for="r-per-page">Rows</x-ui.label>
            <x-ui.select id="r-per-page" name="per_page" :options="$perPageOptions" :selected="(string) $perPage" />
        </div>
        <x-ui.button variant="outline" icon="list-filter">Show</x-ui.button>
        @if ($q !== '')<x-ui.button variant="ghost" :href="route('admin.renewals', ['view' => $view])">Reset</x-ui.button>@endif
    </div>
</form>

@if ($view === 'sent')
    <x-ui.table label="Expiry emails sent" :empty="$page->isEmpty()" empty-title="No expiry emails yet" empty-icon="mail">
        <x-slot:head><th scope="col">Sent</th><th scope="col">Client</th><th scope="col">Domain or service</th><th scope="col">Expiry date</th><th scope="col">Email</th></x-slot:head>
        @foreach ($page as $r)
            <tr>
                <td class="whitespace-nowrap">{{ $r->sent_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</td>
                <td>@if ($r->user)<a href="{{ route('admin.clients.show', $r->user) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $r->user->name }}</a>@endif<span class="block text-xs">{{ $r->email }}</span></td>
                <td>{{ $r->item_name }}</td>
                <td class="whitespace-nowrap">{{ $r->expires_on->format('j M Y') }}</td>
                <td><x-ui.badge :variant="$r->stage > 0 ? 'info' : 'danger'">{{ ExpiryReminder::stageLabel($r->stage) }}</x-ui.badge></td>
            </tr>
        @endforeach
    </x-ui.table>
@else
    <x-ui.table label="Renewals" :empty="$page->isEmpty()" empty-title="Nothing here" empty-icon="calendar-clock">
        <x-slot:head><th scope="col">Domain or service</th><th scope="col">Client</th><th scope="col">Expiry date</th><th scope="col">Status</th><th scope="col">Last email</th>@if ($canInvoice)<th scope="col">Invoice</th>@endif</x-slot:head>
        @foreach ($page as $row)
            @php
                $item = $records[$row->type][$row->id];
                $isDomain = $row->type === 'domain';
                $date = $isDomain ? $item->expires_at : $item->next_due_at;
                $mail = $last->get($row->type.':'.$row->id);
                $mail = $mail && abs($mail->expires_on->diffInDays($date->copy()->startOfDay(), false)) <= 10 ? $mail : null;
                $imported = $isDomain ? $item->legacy_whmcs_domain_id : $item->legacy_whmcs_service_id;
            @endphp
            <tr>
                <td><a href="{{ $isDomain ? route('admin.domains.show', $item) : route('admin.services.show', $item) }}" class="font-semibold text-ink hover:text-cobalt hover:underline">{{ $isDomain ? $item->name : $item->name() }}</a>@if (! $isDomain && $item->domain)<span class="block text-xs">{{ $item->domain }}</span>@endif</td>
                <td>@if ($item->user)<a href="{{ route('admin.clients.show', $item->user) }}" class="font-medium text-cobalt hover:underline">{{ $item->user->name }}</a><span class="block text-xs">{{ $item->user->email }}</span>@endif</td>
                <td class="whitespace-nowrap">{{ $date->format('j M Y') }}<span class="block text-xs">{{ $when(ExpiryReminders::daysLeft($date)) }}</span></td>
                <td><x-status :status="$item->status" /></td>
                <td class="text-sm">
                    @if ($mail){{ ExpiryReminder::stageLabel($mail->stage) }}<span class="block text-xs">{{ $mail->sent_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }}</span>
                    @elseif ($imported && ! $whmcs)Not sent (WHMCS client)
                    @else Not sent yet @endif
                </td>
                @if ($canInvoice)<td>@if ($item->user)<x-ui.button size="sm" variant="outline" icon="plus" :href="route('admin.invoices.create', ['client' => $item->user_id, 'pick' => $row->type.':'.$row->id])">Create</x-ui.button>@endif</td>@endif
            </tr>
        @endforeach
    </x-ui.table>
@endif

<div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-ink-soft">Showing <span class="font-semibold text-ink">{{ $page->firstItem() ?? 0 }}–{{ $page->lastItem() ?? 0 }}</span> of <span class="font-semibold text-ink">{{ number_format($page->total()) }}</span></p>
    <div>{{ $page->links('admin.partials.pager') }}</div>
</div>
@endsection
