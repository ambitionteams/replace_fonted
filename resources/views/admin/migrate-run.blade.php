@extends('layouts.admin', ['title' => 'Import run #'.$run->id])

@section('admin')
<x-ui.page-header icon="database" tone="cyan" :title="'Run #'.$run->id" :breadcrumb="[['WHMCS import', route('admin.migrate')], ['Run #'.$run->id]]"
    :description="'Started '.$run->started_at->timezone('Asia/Kolkata')->format('j M Y, H:i').' by '.($run->user?->name ?? (($run->options['sync'] ?? false) ? 'the live sync' : 'the command line')).($run->finished_at ? ', finished '.$run->finished_at->timezone('Asia/Kolkata')->format('H:i') : '').'. Steps: '.implode(', ', $run->options['steps'] ?? []).'; '.($run->options['chunk'] ?? '').' rows per batch.'">
    <div class="mt-2"><x-status :status="$run->status" /></div>
</x-ui.page-header>

<p class="mb-4 max-w-3xl text-sm">Left out on purpose: services that are not active or suspended, domains that are cancelled, expired or transferred away, and cancelled or draft invoices (with their payments). One already here still follows WHMCS. Merged: a WHMCS client with the same email as another one (often only the letter case differs, one inbox) is joined to that account with all its services, domains and invoices, because one email logs in to one account here.</p>

<x-ui.table label="Counts per step" :empty="! $run->counts" :empty-title="$run->status === 'running' ? 'Still running.' : 'Nothing was processed.'" empty-icon="database">
    <x-slot:head><th scope="col">Step</th><th scope="col" class="num">Created</th><th scope="col" class="num">Updated</th><th scope="col" class="num">Merged</th><th scope="col" class="num">Skipped</th><th scope="col" class="num">Left out</th><th scope="col" class="num">Errors</th></x-slot:head>
    @foreach ($run->counts ?? [] as $step => $c)
        <tr><td class="font-semibold text-ink">{{ ucfirst($step) }}</td><td class="num">{{ number_format($c['created'] ?? 0) }}</td><td class="num">{{ number_format($c['updated'] ?? 0) }}</td><td class="num">{{ number_format($c['merged'] ?? 0) }}</td><td class="num">{{ number_format($c['skipped'] ?? 0) }}</td><td class="num">{{ number_format($c['left_out'] ?? 0) }}</td><td @class(['num', 'font-semibold text-danger' => ($c['errors'] ?? 0) > 0])>{{ number_format($c['errors'] ?? 0) }}</td></tr>
    @endforeach
    @if ($run->counts)
        @php $t = $run->totals(); @endphp
        <x-slot:foot><tr><th scope="row" class="bg-transparent px-4 py-3 text-left text-sm text-ink">Total</th><td class="num">{{ number_format($t['created']) }}</td><td class="num">{{ number_format($t['updated']) }}</td><td class="num">{{ number_format($t['merged']) }}</td><td class="num">{{ number_format($t['skipped']) }}</td><td class="num">{{ number_format($t['left_out']) }}</td><td class="num">{{ number_format($t['errors']) }}</td></tr></x-slot:foot>
    @endif
</x-ui.table>

@foreach (['error' => ['Errors (row not imported, the run went on)', 'danger'], 'skip' => ['Skipped, with the reason', 'muted'], 'warn' => ['Warnings: fix and run that step again', 'warning']] as $level => [$heading, $variant])
    @php $lines = $run->logLines($level); @endphp
    @if ($lines)
        <x-ui.card as="section" class="mt-6" aria-labelledby="h-{{ $level }}" :padding="false">
            <x-ui.card.header border>
                <x-ui.card.title id="h-{{ $level }}">{{ $heading }}</x-ui.card.title>
                <x-ui.card.action><x-ui.badge :variant="$variant">{{ number_format(count($lines)) }}</x-ui.badge></x-ui.card.action>
            </x-ui.card.header>
            <ul class="max-h-80 list-disc space-y-1 overflow-auto py-4 pl-10 pr-6 text-sm text-ink-strong">
                @foreach (array_slice($lines, 0, 500) as $line)<li class="break-words">{{ $line }}</li>@endforeach
            </ul>
        </x-ui.card>
    @endif
@endforeach

<section class="mt-8" aria-labelledby="h-log">
    <h2 id="h-log" class="font-display text-xl font-semibold text-ink">Log</h2>
    @if ($run->log)
        <pre class="mt-4 max-h-[32rem] overflow-auto whitespace-pre-wrap break-words rounded-xl border border-line-sky bg-ice p-4 font-mono text-sm text-ink-strong">{{ $run->log }}</pre>
    @else
        <p class="mt-2 text-sm">No warnings.</p>
    @endif
</section>
@endsection
