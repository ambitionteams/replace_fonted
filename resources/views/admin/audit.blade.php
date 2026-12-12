@extends('layouts.admin', ['title' => 'Audit log'])

@section('admin')
<x-ui.page-header icon="scroll-text" tone="violet" title="Audit log" description="Sign-ins, security changes, staff actions, provisioning and registrar calls. Secrets are never recorded." />

<form method="GET" class="mb-4 rounded-xl border border-line-sky bg-paper p-3.5 shadow-xs" role="search">
    <div class="flex flex-wrap items-end gap-3">
        <div class="grid min-w-0 flex-1 basis-56 gap-1.5 sm:max-w-md">
            <x-ui.label for="a-action">Action starts with</x-ui.label>
            <x-ui.input id="a-action" name="action" icon="search" :value="$action" placeholder="login, service., pricing." />
        </div>
        <x-ui.button variant="outline" icon="list-filter">Filter</x-ui.button>
        @if (filled($action))<x-ui.button variant="ghost" :href="route('admin.audit')">Reset</x-ui.button>@endif
    </div>
</form>
@include('admin.partials.audit-table', ['logs' => $logs])
<div class="mt-4">{{ $logs->links('admin.partials.pager') }}</div>
@endsection
