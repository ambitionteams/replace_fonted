@extends('layouts.admin', ['title' => 'Audit log'])

@section('admin')
<h1 class="text-3xl font-bold">Audit log</h1>
<p class="mt-1">Sign-ins, security changes, staff actions, provisioning and registrar calls. Secrets are never recorded.</p>
<form method="GET" class="mt-6 flex flex-wrap items-end gap-3">
    <div><label for="a-action" class="field-label">Action starts with</label><input id="a-action" name="action" value="{{ $action }}" class="field py-2.5" placeholder="login, service., pricing."></div>
    <button class="btn-outline">Filter</button>
</form>
<div class="card mt-6 p-4">@include('admin.partials.audit-table', ['logs' => $logs])</div>
{{ $logs->links('admin.partials.pager') }}
@endsection
