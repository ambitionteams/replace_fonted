@extends('layouts.admin', ['title' => 'Staff'])

@section('admin')
<x-ui.page-header title="Staff" description="Everyone who can open the admin area. A role decides exactly which pages and actions each person can use.">
    <x-slot:actions><x-ui.button variant="outline" icon="shield-check" :href="route('admin.staff.roles')">Roles & permissions</x-ui.button></x-slot:actions>
</x-ui.page-header>

<div class="grid grid-cols-[minmax(0,1fr)] gap-6 2xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="min-w-0">
        <x-ui.table label="Staff members" :empty="$staff->isEmpty()" empty-title="No staff yet" empty-icon="user-cog">
            <x-slot:head><th scope="col">Name</th><th scope="col">Role</th><th scope="col">Two-factor</th><th scope="col">Access</th><th scope="col"><span class="sr-only">Actions</span></th></x-slot:head>
            @foreach ($staff as $member)
                @php $self = $member->is(auth()->user()); @endphp
                <tr>
                    <td class="min-w-52 max-w-[16rem]">
                        <div class="flex items-center gap-3">
                            <x-ui.avatar :name="$member->name" size="sm" />
                            <span class="min-w-0">
                                <span class="block font-semibold text-ink">{{ $member->name }}@if ($self) <span class="font-normal text-ink-soft">(you)</span>@endif</span>
                                <span class="block truncate text-xs" title="{{ $member->email }}">{{ $member->email }}</span>
                            </span>
                        </div>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="flex items-center gap-2">
                            @csrf @method('PUT')
                            <label for="role-{{ $member->id }}" class="sr-only">Role for {{ $member->name }}</label>
                            <x-ui.select id="role-{{ $member->id }}" name="staff_role_id" size="sm" class="min-w-40" :disabled="$self">
                                @foreach ($roles as $role)<option value="{{ $role->id }}" @selected($member->effectiveStaffRole()?->id === $role->id)>{{ $role->name }}</option>@endforeach
                            </x-ui.select>
                            @unless ($self)<x-ui.button variant="secondary" size="sm">Save<span class="sr-only"> role for {{ $member->name }}</span></x-ui.button>@endunless
                        </form>
                    </td>
                    <td>@if ($member->hasTwoFactor())<x-ui.badge variant="success" dot>On</x-ui.badge>@else<x-ui.badge variant="warning" dot>{{ config('admin.require_two_factor') ? 'Off: blocked until set up' : 'Off' }}</x-ui.badge>@endif</td>
                    <td>
                        @if ($member->staff_disabled_at)<x-ui.badge variant="muted" dot>Disabled</x-ui.badge>
                        @elseif ($member->isClosed())<x-ui.badge variant="danger" dot>Account closed</x-ui.badge>
                        @else<x-ui.badge variant="success" dot>Active</x-ui.badge>@endif
                    </td>
                    <td class="text-right">
                        @unless ($self)
                            <form id="staff-toggle-{{ $member->id }}" method="POST" action="{{ route('admin.staff.toggle', $member) }}" class="hidden">@csrf</form>
                            <x-ui.dropdown id="staff-menu-{{ $member->id }}" :label="'Actions for '.$member->name">
                                <x-slot:trigger><x-lucide name="ellipsis" class="size-4" /></x-slot:trigger>
                                <x-ui.dropdown.item type="submit" :form="'staff-toggle-'.$member->id" :icon="$member->staff_disabled_at ? 'user-check' : 'user-x'">{{ $member->staff_disabled_at ? 'Enable' : 'Disable' }} {{ $member->name }}</x-ui.dropdown.item>
                                <x-ui.dropdown.separator />
                                <x-ui.dropdown.item icon="trash-2" variant="destructive" data-dialog-open="staff-remove-{{ $member->id }}">Remove staff access…</x-ui.dropdown.item>
                            </x-ui.dropdown>
                            <x-ui.dialog.confirm id="staff-remove-{{ $member->id }}" :title="'Remove staff access for '.$member->name.'?'" :action="route('admin.staff.destroy', $member)" method="DELETE" confirm="Remove access" class="text-left">
                                {{ $member->email }} can no longer open the admin area. Their account stays as a client account.
                            </x-ui.dialog.confirm>
                        @endunless
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    </div>

    <x-ui.card as="section" class="h-fit" aria-labelledby="h-add-staff" :padding="false">
        <x-ui.card.header border>
            <x-ui.card.title id="h-add-staff" class="flex items-center gap-2"><x-lucide name="user-plus" class="size-5 text-cobalt" />Add staff member</x-ui.card.title>
            <x-ui.card.description>An existing client account with this email becomes staff and keeps its password.</x-ui.card.description>
        </x-ui.card.header>
        <form method="POST" action="{{ route('admin.staff.store') }}" class="grid gap-4 p-6" novalidate>
            @csrf
            <x-form.field name="name" label="Name" autocomplete="off" required />
            <x-form.field name="email" label="Email" type="email" autocomplete="off" required />
            <x-ui.field name="staff_role_id" id="f-staff-role" label="Role" type="select" :options="$roles->pluck('name', 'id')->all()" />
            <x-form.field name="password" label="Password (optional)" type="password" autocomplete="new-password" hint="Leave empty to email them a link to set their own." />
            <x-ui.button variant="primary" icon="user-plus" class="w-full">Add to team</x-ui.button>
            <p class="text-xs">They sign in at the staff login{{ config('admin.require_two_factor') ? ' and must turn on two-factor sign-in first' : '' }}.</p>
        </form>
    </x-ui.card>
</div>
@endsection
