@extends('layouts.dashboard', ['title' => 'My domains'])

@section('dashboard')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">My domains</h1>
        <p class="mt-1">Nameservers, transfer codes, auto-renew and renewals.</p>
    </div>
    <div class="flex flex-wrap gap-3">
        <a href="{{ route('domains.index') }}" class="btn-outline"><x-lucide name="search" class="size-4" />Register a domain</a>
        <a href="{{ route('domains.transfer') }}" class="btn-outline"><x-lucide name="arrow-right-left" class="size-4" />Transfer in</a>
    </div>
</div>

@if ($domains->isEmpty())
    <div class="card mt-8 p-8 text-center">
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="globe" class="size-6" /></span>
        <p class="mt-4 text-lg font-semibold text-ink">No domains yet</p>
        <p class="mt-1">Search for your name, or bring a domain you already own.</p>
        <a href="{{ route('domains.index') }}" class="btn-primary mt-6">Find a domain</a>
    </div>
@else
    <div class="card mt-8 overflow-x-auto p-0">
        <table class="data-table min-w-[36rem]">
            <caption class="sr-only">Your domains</caption>
            <thead><tr><th scope="col">Domain</th><th scope="col">Status</th><th scope="col">Expires</th><th scope="col">Auto-renew</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
                @foreach ($domains as $domain)
                    <tr>
                        <td class="font-semibold text-ink"><a href="{{ route('dashboard.domains.show', $domain) }}" class="hover:text-cobalt">{{ $domain->name }}</a></td>
                        <td><x-status :status="$domain->status" /></td>
                        <td>{{ $domain->expires_at?->format('j M Y') ?? '—' }}</td>
                        <td>{{ $domain->auto_renew ? 'On' : 'Off' }}</td>
                        <td class="text-right"><a href="{{ route('dashboard.domains.show', $domain) }}" class="font-semibold text-cobalt hover:underline">Manage</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
