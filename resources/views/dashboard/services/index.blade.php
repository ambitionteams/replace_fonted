@extends('layouts.dashboard', ['title' => 'My services'])

@section('dashboard')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">My services</h1>
        <p class="mt-1">Shared, WordPress, VPS, cloud and AI hosting on your account.</p>
    </div>
    <a href="{{ route('hosting.shared') }}" class="btn-outline"><x-lucide name="plus" class="size-4" />Add a service</a>
</div>

@if ($services->isEmpty())
    <div class="card mt-8 p-8 text-center">
        <span class="mx-auto grid size-12 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="server" class="size-6" /></span>
        <p class="mt-4 text-lg font-semibold text-ink">No services yet</p>
        <p class="mt-1">Hosting you order appears here as soon as it's paid.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <a href="{{ route('hosting.shared') }}" class="btn-primary">Shared hosting</a>
            <a href="{{ route('hosting.vps') }}" class="btn-outline">VPS</a>
            <a href="{{ route('hosting.ai') }}" class="btn-outline">AI hosting</a>
        </div>
    </div>
@else
    <ul class="mt-8 grid grid-cols-1 gap-4">
        @foreach ($services as $service)
            @php $plan = $service->plan(); @endphp
            <li class="card flex flex-wrap items-center gap-x-6 gap-y-4 p-5 sm:p-6">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="config('billing.group_icons')[$service->group] ?? 'server'" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-bold"><a href="{{ route('dashboard.services.show', $service) }}" class="hover:text-cobalt">{{ $service->name() }}</a></h2>
                        <x-status :status="$service->status" />
                    </div>
                    <p class="mt-0.5 truncate text-sm">{{ $service->domain ?: 'No domain set' }} · billed every {{ $service->cycleLabel() }}</p>
                    @if ($plan && $plan['specs'])
                        <p class="mt-1 text-sm text-ink-soft">{{ implode(' · ', array_slice(array_values($plan['specs']), 0, 4)) }}</p>
                    @endif
                </div>
                <div class="text-sm sm:text-right">
                    @if ($service->next_due_at)
                        <p class="text-ink-soft">Renews</p>
                        <p class="font-semibold text-ink">{{ $service->next_due_at->format('j M Y') }}</p>
                    @else
                        <p class="text-ink-soft">Activates when paid</p>
                    @endif
                </div>
                <div class="flex w-full gap-2 sm:w-auto">
                    @if (in_array($service->status, ['active', 'suspended'], true))
                        <form method="POST" action="{{ route('dashboard.services.renew', $service) }}">@csrf<button class="btn-soft py-2 text-sm"><x-lucide name="refresh-cw" class="size-4" />Renew</button></form>
                    @endif
                    <a href="{{ route('dashboard.services.show', $service) }}" class="btn-outline py-2 text-sm">Manage</a>
                </div>
            </li>
        @endforeach
    </ul>
@endif
@endsection
