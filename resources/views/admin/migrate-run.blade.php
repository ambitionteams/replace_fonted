@extends('layouts.admin', ['title' => 'Import run #'.$run->id])

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.migrate') }}" class="font-semibold text-cobalt hover:underline">WHMCS import</a> <span aria-hidden="true">/</span> Run #{{ $run->id }}</nav>
<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="text-3xl font-bold">Run #{{ $run->id }}</h1>
    <x-status :status="$run->status" />
</div>
<p class="mt-1">Started {{ $run->started_at->format('j M Y, H:i') }} by {{ $run->user?->name ?? 'the command line' }}{{ $run->finished_at ? ', finished '.$run->finished_at->format('H:i') : '' }}.
    Steps: {{ implode(', ', $run->options['steps'] ?? []) }}; {{ $run->options['chunk'] ?? '' }} rows per batch.</p>

<div class="card mt-6 overflow-x-auto p-2">
    <table class="data-table w-full min-w-[28rem]">
        <caption class="sr-only">Counts per step</caption>
        <thead><tr><th scope="col">Step</th><th scope="col">Created</th><th scope="col">Updated</th><th scope="col">Skipped</th><th scope="col">Errors</th></tr></thead>
        <tbody>
            @forelse ($run->counts ?? [] as $step => $c)
                <tr><td class="font-semibold text-ink">{{ ucfirst($step) }}</td><td class="price">{{ number_format($c['created'] ?? 0) }}</td><td class="price">{{ number_format($c['updated'] ?? 0) }}</td><td class="price">{{ number_format($c['skipped'] ?? 0) }}</td><td @class(['price', 'font-semibold text-danger' => ($c['errors'] ?? 0) > 0])>{{ number_format($c['errors'] ?? 0) }}</td></tr>
            @empty
                <tr><td colspan="5">{{ $run->status === 'running' ? 'Still running.' : 'Nothing was processed.' }}</td></tr>
            @endforelse
        </tbody>
        @if ($run->counts)
            @php $t = $run->totals(); @endphp
            <tfoot><tr><th scope="row" class="text-left">Total</th><td class="price font-semibold text-ink">{{ number_format($t['created']) }}</td><td class="price font-semibold text-ink">{{ number_format($t['updated']) }}</td><td class="price font-semibold text-ink">{{ number_format($t['skipped']) }}</td><td class="price font-semibold text-ink">{{ number_format($t['errors']) }}</td></tr></tfoot>
        @endif
    </table>
</div>

@foreach (['error' => 'Errors (row not imported, the run went on)', 'skip' => 'Skipped, with the reason', 'warn' => 'Warnings: fix and run that step again'] as $level => $heading)
    @php $lines = $run->logLines($level); @endphp
    @if ($lines)
        <section class="card mt-6 p-6" aria-labelledby="h-{{ $level }}">
            <h2 id="h-{{ $level }}" class="text-xl font-bold">{{ $heading }} <span class="price text-base font-semibold text-ink-soft">({{ number_format(count($lines)) }})</span></h2>
            <ul class="mt-3 max-h-80 list-disc space-y-1 overflow-auto pl-5 text-sm text-ink-strong">
                @foreach (array_slice($lines, 0, 500) as $line)<li class="break-words">{{ $line }}</li>@endforeach
            </ul>
        </section>
    @endif
@endforeach

<section class="mt-8" aria-labelledby="h-log">
    <h2 id="h-log" class="text-xl font-bold">Log</h2>
    @if ($run->log)
        <pre class="mt-4 max-h-[32rem] overflow-auto whitespace-pre-wrap break-words rounded-[var(--radius-control)] border border-line-sky bg-ice p-4 font-mono text-sm text-ink-strong">{{ $run->log }}</pre>
    @else
        <p class="mt-2 text-sm">No warnings.</p>
    @endif
</section>
@endsection
