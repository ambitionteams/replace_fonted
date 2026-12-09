@extends('layouts.admin', ['title' => 'Staff'])

@section('admin')
<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">Staff</h1>
        <p class="mt-1 max-w-3xl">Everyone who can open the admin area. A role decides exactly which pages and actions each person can use.</p>
    </div>
    <a href="{{ route('admin.staff.roles') }}" class="btn-outline"><x-lucide name="shield-check" class="size-4" />Roles & permissions</a>
</div>

<div class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
    <div class="card relative min-w-0 overflow-x-auto p-2">
        <table class="data-table w-full min-w-[52rem]">
            <caption class="sr-only">Staff members</caption>
            <thead><tr><th scope="col">Name</th><th scope="col">Role</th><th scope="col">Two-factor</th><th scope="col">Access</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
                @forelse ($staff as $member)
                    @php $self = $member->is(auth()->user()); @endphp
                    <tr>
                        <td>
                            <span class="block font-semibold text-ink">{{ $member->name }}@if ($self) <span class="font-normal text-ink-soft">(you)</span>@endif</span>
                            <span class="block break-all text-sm">{{ $member->email }}</span>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="flex items-center gap-2">
                                @csrf @method('PUT')
                                <label for="role-{{ $member->id }}" class="sr-only">Role for {{ $member->name }}</label>
                                <select id="role-{{ $member->id }}" name="staff_role_id" class="field py-2 text-sm" @disabled($self)>
                                    @foreach ($roles as $role)<option value="{{ $role->id }}" @selected($member->effectiveStaffRole()?->id === $role->id)>{{ $role->name }}</option>@endforeach
                                </select>
                                @unless ($self)<button class="btn-soft px-3 py-2 text-sm">Save<span class="sr-only"> role for {{ $member->name }}</span></button>@endunless
                            </form>
                        </td>
                        <td>@if ($member->hasTwoFactor())<span class="pill-good"><span class="pill-dot" aria-hidden="true"></span>On</span>@else<span class="pill-warn"><span class="pill-dot" aria-hidden="true"></span>{{ config('admin.require_two_factor') ? 'Off: blocked until set up' : 'Off' }}</span>@endif</td>
                        <td>
                            @if ($member->staff_disabled_at)<span class="pill-muted"><span class="pill-dot" aria-hidden="true"></span>Disabled</span>
                            @elseif ($member->isClosed())<span class="pill-bad"><span class="pill-dot" aria-hidden="true"></span>Account closed</span>
                            @else<span class="pill-good"><span class="pill-dot" aria-hidden="true"></span>Active</span>@endif
                        </td>
                        <td>
                            @unless ($self)
                                <div class="flex justify-end gap-2">
                                    <form method="POST" action="{{ route('admin.staff.toggle', $member) }}">@csrf
                                        <button class="btn-outline px-3 py-1.5 text-sm"><x-lucide :name="$member->staff_disabled_at ? 'user-check' : 'user-x'" class="size-4" />{{ $member->staff_disabled_at ? 'Enable' : 'Disable' }}<span class="sr-only"> {{ $member->name }}</span></button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.staff.destroy', $member) }}" data-confirm="Remove staff access for {{ $member->email }}? Their account stays as a client account.">@csrf @method('DELETE')
                                        <button class="btn-outline px-3 py-1.5 text-sm"><x-lucide name="trash-2" class="size-4" />Remove<span class="sr-only"> {{ $member->name }}</span></button>
                                    </form>
                                </div>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No staff yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ route('admin.staff.store') }}" class="card h-fit p-6" novalidate>
        @csrf
        <div class="flex items-center gap-3">
            <span class="grid size-10 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide name="user-plus" class="size-5" /></span>
            <h2 class="text-xl font-bold">Add staff member</h2>
        </div>
        <p class="mt-2 text-sm">An existing client account with this email becomes staff and keeps its password.</p>
        <x-form.field name="name" label="Name" class="mt-4" autocomplete="off" required />
        <x-form.field name="email" label="Email" type="email" class="mt-4" autocomplete="off" required />
        <div class="mt-4">
            <label for="f-staff-role" class="field-label">Role</label>
            <select id="f-staff-role" name="staff_role_id" class="field py-2.5" @error('staff_role_id') aria-invalid="true" @enderror>
                @foreach ($roles as $role)<option value="{{ $role->id }}" @selected((int) old('staff_role_id') === $role->id)>{{ $role->name }}</option>@endforeach
            </select>
            @error('staff_role_id')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <x-form.field name="password" label="Password (optional)" type="password" class="mt-4" autocomplete="new-password" hint="Leave empty to email them a link to set their own." />
        <button class="btn-primary mt-5 w-full"><x-lucide name="user-plus" class="size-4" />Add to team</button>
        <p class="mt-3 text-sm">They sign in at the staff login{{ config('admin.require_two_factor') ? ' and must turn on two-factor sign-in first' : '' }}.</p>
    </form>
</div>
@endsection
