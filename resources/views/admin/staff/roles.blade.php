@extends('layouts.admin', ['title' => 'Roles & permissions'])

@section('admin')
<x-ui.page-header icon="shield-check" tone="violet" title="Roles & permissions" :breadcrumb="[['Staff', route('admin.staff')], ['Roles']]"
    description="Each role is a checklist of what its staff can open and change. Built-in roles can be adjusted but not deleted; the Administrator role always has full access.">
    <x-slot:actions><x-ui.button variant="primary" icon="plus" :href="route('admin.staff.roles.create')">New role</x-ui.button></x-slot:actions>
</x-ui.page-header>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-2 2xl:grid-cols-3">
    @foreach ($roles as $role)
        @php $grants = $role->grants(); $total = count(\App\Support\Permissions::all()); $n = $role->isAdministrator() ? $total : count($grants); @endphp
        <x-ui.card as="article" class="min-w-0" aria-labelledby="role-{{ $role->id }}" :padding="false">
            <div class="flex flex-1 flex-col p-6">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt"><x-lucide :name="$role->isAdministrator() ? 'shield-check' : 'shield'" class="size-5" /></span>
                        <h2 id="role-{{ $role->id }}" class="font-display text-lg font-semibold text-ink">{{ $role->name }}</h2>
                    </div>
                    @if ($role->is_system)<x-ui.badge variant="info" dot>Built in</x-ui.badge>@else<x-ui.badge variant="muted" dot>Custom</x-ui.badge>@endif
                </div>
                @if ($role->description)<p class="mt-3 text-sm">{{ $role->description }}</p>@endif
                <x-ui.progress class="mt-4" :value="$n" :max="$total" :auto="false" label="Permissions" :show-value="($role->isAdministrator() ? 'All' : $n).' of '.$total" />
                <p class="mt-2 text-sm"><span class="font-semibold text-ink">{{ $role->users_count }}</span> {{ str('member')->plural($role->users_count) }}</p>
                <ul class="mt-3 flex flex-wrap gap-1.5" aria-label="Areas">
                    @foreach (\App\Support\Permissions::groups() as $group => $items)
                        @php $g = count(array_intersect(array_keys($items), $grants)); @endphp
                        @if ($g)<li><x-ui.badge variant="outline">{{ $group }} {{ $g }}/{{ count($items) }}</x-ui.badge></li>@endif
                    @endforeach
                </ul>
            </div>
            <x-ui.card.footer>
                @unless ($role->isAdministrator())
                    <x-ui.button variant="outline" size="sm" icon="pencil" :href="route('admin.staff.roles.edit', $role)">Edit<span class="sr-only"> {{ $role->name }}</span></x-ui.button>
                @endunless
                <x-ui.button variant="outline" size="sm" icon="copy" :href="route('admin.staff.roles.create', ['from' => $role->id])">Duplicate<span class="sr-only"> {{ $role->name }}</span></x-ui.button>
                @unless ($role->is_system)
                    <x-ui.button type="button" variant="destructive-outline" size="sm" icon="trash-2" data-dialog-open="del-role-{{ $role->id }}">Delete<span class="sr-only"> {{ $role->name }}</span></x-ui.button>
                    <x-ui.dialog.confirm id="del-role-{{ $role->id }}" :title="'Delete the role '.$role->name.'?'" :action="route('admin.staff.roles.destroy', $role)" method="DELETE" confirm="Delete role">
                        This cannot be undone.
                    </x-ui.dialog.confirm>
                @endunless
            </x-ui.card.footer>
        </x-ui.card>
    @endforeach
</div>
@endsection
