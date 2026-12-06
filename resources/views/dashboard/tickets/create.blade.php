@extends('layouts.dashboard', ['title' => 'Open a ticket'])

@php $department = old('department', 'support'); @endphp

@section('dashboard')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('dashboard.tickets') }}" class="font-semibold text-cobalt hover:underline">Support tickets</a> <span aria-hidden="true">/</span> New</nav>
<h1 class="mt-3 text-3xl font-bold">Open a ticket</h1>
<p class="mt-1">Tell us what you see and what you expected. Screenshots or error messages help us fix it faster.</p>

<form method="POST" action="{{ route('dashboard.tickets.store') }}" enctype="multipart/form-data" class="card mt-8 space-y-6 p-6 sm:p-8" novalidate>
    @csrf
    <fieldset>
        <legend class="field-label">Department</legend>
        <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-3">
            @foreach (\App\Services\Support\TicketService::departments() as $key => $label)
                <label class="flex cursor-pointer items-center gap-3 rounded-[var(--radius-control)] border border-line-strong px-4 py-3 has-[:checked]:border-cobalt has-[:checked]:bg-cobalt-tint">
                    <input type="radio" name="department" value="{{ $key }}" class="size-4 accent-cobalt" @checked($department === $key)>
                    <span class="font-semibold text-ink">{{ $label }}</span>
                </label>
            @endforeach
        </div>
        @error('department')<p class="field-error">{{ $message }}</p>@enderror
    </fieldset>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
        <div>
            <label for="f-service" class="field-label">Related service (optional)</label>
            <select id="f-service" name="service_id" class="field">
                <option value="">None</option>
                @foreach ($services as $service)
                    <option value="{{ $service->id }}" @selected((int) old('service_id', $selected) === $service->id)>{{ $service->name() }}{{ $service->domain ? ' ('.$service->domain.')' : '' }}</option>
                @endforeach
            </select>
            @error('service_id')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="f-priority" class="field-label">Priority</label>
            <select id="f-priority" name="priority" class="field">
                @foreach (\App\Services\Support\TicketService::PRIORITIES as $key => $label)
                    <option value="{{ $key }}" @selected(old('priority', 'normal') === $key)>{{ $key === 'high' ? 'High: something is down' : $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <x-form.field name="subject" label="Subject" maxlength="150" placeholder="Example: Website shows a 500 error after a plugin update" required />

    <div>
        <label for="f-body" class="field-label">Message</label>
        <textarea id="f-body" name="body" rows="8" required class="field" @error('body') aria-invalid="true" aria-describedby="f-body-error" @enderror>{{ old('body') }}</textarea>
        @error('body')<p id="f-body-error" class="field-error">{{ $message }}</p>@enderror
        <p class="field-hint">Never send passwords here. If we need access, we'll ask for a temporary login.</p>
    </div>

    <x-ticket.attachments-input />

    <button class="btn-primary">Open ticket</button>
</form>
@endsection
