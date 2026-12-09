@extends('layouts.admin', ['title' => 'Roles & permissions'])

@section('admin')
<nav aria-label="Breadcrumb" class="text-sm"><a href="{{ route('admin.staff') }}" class="font-semibold text-cobalt hover:underline">Staff</a> <span aria-hidden="true">/</span> Roles</nav>
<div class="mt-3 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-3xl font-bold">Roles & permissions</h1>
        <p class="mt-1 max-w-3xl">Each role is a checklist of what its staff can open and change. Built-in roles can be adjusted but not deleted; the Administrator role always has full access.</p>
    </div>
    <a href="{{ route('admin.staff.roles.create') }}" class="btn-primary"><x-lucide name="plus" class="size-4" />New role</a>
</div>

<div class="mt-8 grid grid-cols-1 gap-5 lg:grid-cols-2 2xl:grid-cols-3">
    @foreach ($roles as $role)
        @php $grants = $role->grants(); $total = count(\App\Support\Permissions::all()); @endphp
        <article class="card flex flex-col p-6" aria-labelledby="role-{{ $role->id }}">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-cobalt-tint text-cobalt"><x-lucide :name="$role->isAdministrator() ? 'shield-check' : 'shield'" class="size-5" /></span>
                    <h2 id="role-{{ $role->id }}" class="text-xl font-bold">{{ $role->name }}</h2>
                </div>
                @if ($role->is_system)<span class="pill-info"><span class="pill-dot" aria-hidden="true"></span>Built in</span>@else<span class="pill-muted"><span class="pill-dot" aria-hidden="true"></span>Custom</span>@endif
            </div>
            @if ($role->description)<p class="mt-3 text-sm">{{ $role->description }}</p>@endif
            <p class="mt-3 text-sm"><span class="font-semibold text-ink">{{ $role->isAdministrator() ? 'All' : count($grants) }}</span> of {{ $total }} permissions · <span class="font-semibold text-ink">{{ $role->users_count }}</span> {{ str('member')->plural($role->users_count) }}</p>
            <ul class="mt-3 flex flex-wrap gap-1.5" aria-label="Areas">
                @foreach (\App\Support\Permissions::groups() as $group => $items)
                    @php $n = count(array_intersect(array_keys($items), $grants)); @endphp
                    @if ($n)<li class="rounded-md border border-line-sky bg-ice px-2 py-0.5 text-xs font-semibold text-ink-strong">{{ $group }} {{ $n }}/{{ count($items) }}</li>@endif
                @endforeach
            </ul>
            <div class="mt-auto flex flex-wrap gap-2 pt-5">
                @unless ($role->isAdministrator())
                    <a href="{{ route('admin.staff.roles.edit', $role) }}" class="btn-outline px-3 py-1.5 text-sm"><x-lucide name="pencil" class="size-4" />Edit<span class="sr-only"> {{ $role->name }}</span></a>
                @endunless
                <a href="{{ route('admin.staff.roles.create', ['from' => $role->id]) }}" class="btn-outline px-3 py-1.5 text-sm"><x-lucide name="copy" class="size-4" />Duplicate<span class="sr-only"> {{ $role->name }}</span></a>
                @unless ($role->is_system)
                    <form method="POST" action="{{ route('admin.staff.roles.destroy', $role) }}" data-confirm="Delete the role {{ $role->name }}?">@csrf @method('DELETE')
                        <button class="btn-outline px-3 py-1.5 text-sm"><x-lucide name="trash-2" class="size-4" />Delete<span class="sr-only"> {{ $role->name }}</span></button>
                    </form>
                @endunless
            </div>
        </article>
    @endforeach
</div>
@endsection
