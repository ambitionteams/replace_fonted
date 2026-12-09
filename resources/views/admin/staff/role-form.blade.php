@extends('layouts.admin', ['title' => $role->exists ? $role->name : 'New role'])

@php $granted = old('permissions', $role->exists ? $role->grants() : ($role->permissions ?? [])); @endphp

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.staff.roles') }}" class="font-semibold text-cobalt hover:underline">Roles</a> <span aria-hidden="true">/</span> {{ $role->exists ? $role->name : 'New' }}</nav>
<h1 class="mt-3 text-3xl font-bold">{{ $role->exists ? 'Edit '.$role->name : 'New role' }}</h1>
<p class="mt-1 max-w-3xl">Tick what staff on this role can open and change. Anything not ticked returns "not allowed" and is hidden from their menu.</p>

<form method="POST" action="{{ $role->exists ? route('admin.staff.roles.update', $role) : route('admin.staff.roles.store') }}" class="mt-8" novalidate>
    @csrf
    @if ($role->exists) @method('PUT') @endif
    <div class="card grid grid-cols-1 gap-5 p-6 sm:p-8 md:grid-cols-2">
        <x-form.field name="name" label="Role name" :value="$role->name" maxlength="60" placeholder="Domain team" required />
        <x-form.field name="description" label="Description (optional)" :value="$role->description" maxlength="255" placeholder="What this team looks after" />
    </div>

    @error('permissions.*')<p class="field-error mt-4">{{ $message }}</p>@enderror
    <div class="mt-6 grid grid-cols-1 gap-5 lg:grid-cols-2 2xl:grid-cols-3">
        @foreach (\App\Support\Permissions::groups() as $group => $items)
            @php $gid = 'grp-'.\Illuminate\Support\Str::slug($group); @endphp
            <fieldset class="card p-6" data-perm-group>
                <legend class="sr-only">{{ $group }}</legend>
                <div class="flex items-center justify-between gap-3 border-b border-line-sky pb-3">
                    <h2 class="text-lg font-bold" aria-hidden="true">{{ $group }}</h2>
                    <label class="flex items-center gap-2 text-sm font-semibold text-cobalt"><input type="checkbox" class="size-4 accent-cobalt" data-perm-all aria-controls="{{ $gid }}">Select all<span class="sr-only"> in {{ $group }}</span></label>
                </div>
                <ul id="{{ $gid }}" class="mt-3 space-y-2.5">
                    @foreach ($items as $key => $label)
                        <li>
                            <label class="flex items-start gap-2.5 text-sm">
                                <input type="checkbox" name="permissions[]" value="{{ $key }}" class="mt-0.5 size-4 shrink-0 accent-cobalt" @checked(in_array($key, $granted, true))>
                                <span><span class="block text-ink-strong">{{ $label }}</span><span class="block font-mono text-xs">{{ $key }}</span></span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            </fieldset>
        @endforeach
    </div>

    <div class="mt-6 flex flex-wrap gap-3">
        <button class="btn-primary"><x-lucide name="check" class="size-4" />{{ $role->exists ? 'Save role' : 'Create role' }}</button>
        <a href="{{ route('admin.staff.roles') }}" class="btn-outline">Cancel</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
    // "Select all" per permission group, kept in step with the boxes it controls.
    document.querySelectorAll('[data-perm-group]').forEach((group) => {
        const all = group.querySelector('[data-perm-all]');
        const boxes = [...group.querySelectorAll('input[name="permissions[]"]')];
        const sync = () => {
            const on = boxes.filter((b) => b.checked).length;
            all.checked = on === boxes.length;
            all.indeterminate = on > 0 && on < boxes.length;
        };
        all.addEventListener('change', () => { boxes.forEach((b) => { b.checked = all.checked; }); sync(); });
        boxes.forEach((b) => b.addEventListener('change', sync));
        sync();
    });
</script>
@endpush
