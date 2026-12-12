@extends('layouts.admin', ['title' => $role->exists ? $role->name : 'New role'])

@php $granted = old('permissions', $role->exists ? $role->grants() : ($role->permissions ?? [])); @endphp

@section('admin')
<x-ui.page-header icon="shield-check" tone="violet" :title="$role->exists ? 'Edit '.$role->name : 'New role'" :breadcrumb="[['Roles', route('admin.staff.roles')], [$role->exists ? $role->name : 'New']]"
    description="Tick what staff on this role can open and change. Anything not ticked returns not allowed and is hidden from their menu.">
    <x-slot:actions>
        <x-ui.button type="button" variant="outline" size="sm" icon="check-check" data-perm-every="1">Select everything</x-ui.button>
        <x-ui.button type="button" variant="ghost" size="sm" data-perm-every="0">Clear all</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ $role->exists ? route('admin.staff.roles.update', $role) : route('admin.staff.roles.store') }}" novalidate>
    @csrf
    @if ($role->exists) @method('PUT') @endif
    <x-ui.card>
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <x-form.field name="name" label="Role name" :value="$role->name" maxlength="60" placeholder="Domain team" required />
            <x-form.field name="description" label="Description (optional)" :value="$role->description" maxlength="255" placeholder="What this team looks after" />
        </div>
    </x-ui.card>

    @error('permissions.*')<x-ui.alert variant="destructive" class="mt-4">{{ $message }}</x-ui.alert>@enderror
    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2 2xl:grid-cols-3">
        @foreach (\App\Support\Permissions::groups() as $group => $items)
            @php $gid = 'grp-'.\Illuminate\Support\Str::slug($group); @endphp
            <fieldset class="flex min-w-0 flex-col rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-card)]" data-perm-group>
                <legend class="sr-only">{{ $group }}</legend>
                <div class="flex items-center justify-between gap-3 border-b border-line-sky px-5 py-4">
                    <h2 class="font-display text-base font-semibold text-ink" aria-hidden="true">{{ $group }}</h2>
                    <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-cobalt">
                        <input type="checkbox" class="ui-checkbox" data-perm-all aria-controls="{{ $gid }}">Select all<span class="sr-only"> in {{ $group }}</span>
                        <span class="rounded-full bg-cobalt-tint px-1.5 text-xs font-bold" data-perm-count aria-hidden="true"></span>
                    </label>
                </div>
                <ul id="{{ $gid }}" class="grid gap-1 p-3">
                    @foreach ($items as $key => $label)
                        <li>
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg px-2 py-2 text-sm transition-colors hover:bg-ice has-checked:bg-cobalt-tint/40">
                                <input type="checkbox" name="permissions[]" value="{{ $key }}" class="ui-checkbox mt-0.5 shrink-0" @checked(in_array($key, $granted, true))>
                                <span class="min-w-0"><span class="block font-medium text-ink-strong">{{ $label }}</span><span class="block break-all font-mono text-xs">{{ $key }}</span></span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            </fieldset>
        @endforeach
    </div>

    <div class="sticky bottom-0 z-20 -mx-4 mt-6 flex flex-wrap gap-3 border-t border-line-sky bg-paper/90 px-4 py-3 backdrop-blur lg:-mx-8 lg:px-8">
        <x-ui.button variant="primary" icon="check">{{ $role->exists ? 'Save role' : 'Create role' }}</x-ui.button>
        <x-ui.button variant="outline" :href="route('admin.staff.roles')">Cancel</x-ui.button>
    </div>
</form>
@endsection

@push('scripts')
<script>
    // "Select all" per permission group, kept in step with the boxes it controls (checked / indeterminate + a count).
    const permGroups = [...document.querySelectorAll('[data-perm-group]')].map((group) => {
        const all = group.querySelector('[data-perm-all]');
        const count = group.querySelector('[data-perm-count]');
        const boxes = [...group.querySelectorAll('input[name="permissions[]"]')];
        const sync = () => {
            const on = boxes.filter((b) => b.checked).length;
            all.checked = on === boxes.length;
            all.indeterminate = on > 0 && on < boxes.length;
            count.textContent = `${on}/${boxes.length}`;
        };
        all.addEventListener('change', () => { boxes.forEach((b) => { b.checked = all.checked; }); sync(); });
        boxes.forEach((b) => b.addEventListener('change', sync));
        sync();
        return { boxes, sync };
    });
    document.querySelectorAll('[data-perm-every]').forEach((btn) => btn.addEventListener('click', () => {
        permGroups.forEach(({ boxes, sync }) => { boxes.forEach((b) => { b.checked = btn.dataset.permEvery === '1'; }); sync(); });
    }));
</script>
@endpush
