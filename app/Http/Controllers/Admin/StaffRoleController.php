<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffRole;
use App\Support\Audit;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff roles (WHMCS "Administrator Roles"): a name plus a permission checklist (config/permissions.php).
 * System roles cannot be deleted; the Administrator role always has every permission and cannot be edited.
 */
class StaffRoleController extends Controller
{
    public function index(): View
    {
        return view('admin.staff.roles', [
            'roles' => StaffRole::withCount('users')->orderByDesc('is_system')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $role = new StaffRole(['permissions' => []]);
        if ($from = StaffRole::find($request->integer('from'))) {
            $role->fill(['name' => $from->name.' (copy)', 'description' => $from->description, 'permissions' => $from->grants()]);
        }

        return view('admin.staff.role-form', ['role' => $role]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $role = new StaffRole($data);
        $role->slug = $this->uniqueSlug($data['name']);
        $role->save();
        Audit::log('staff_role.created', $role, ['name' => $role->name, 'permissions' => $role->permissions]);

        return redirect()->route('admin.staff.roles')->with('status', "Role \"{$role->name}\" created.");
    }

    public function edit(StaffRole $role): View|RedirectResponse
    {
        if ($role->isAdministrator()) {
            return redirect()->route('admin.staff.roles')->with('error', 'The Administrator role always has full access and cannot be edited.');
        }

        return view('admin.staff.role-form', ['role' => $role]);
    }

    public function update(Request $request, StaffRole $role): RedirectResponse
    {
        abort_if($role->isAdministrator(), 403, 'The Administrator role cannot be edited.');
        if ($request->user()->staff_role_id === $role->id && ! $request->user()->isAdministrator()) {
            return back()->with('error', 'You cannot change the permissions of your own role. Ask an Administrator.');
        }
        $before = $role->grants();
        $role->update($this->validated($request, $role));
        Audit::log('staff_role.updated', $role, [
            'name' => $role->name,
            'added' => array_values(array_diff($role->grants(), $before)),
            'removed' => array_values(array_diff($before, $role->grants())),
        ]);

        return redirect()->route('admin.staff.roles')->with('status', "Role \"{$role->name}\" saved.");
    }

    public function destroy(StaffRole $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', 'System roles cannot be deleted.');
        }
        if ($count = $role->users()->count()) {
            return back()->with('error', "Move the {$count} staff ".str('member')->plural($count).' on this role to another role first.');
        }
        $role->delete();
        Audit::log('staff_role.deleted', null, ['name' => $role->name, 'slug' => $role->slug]);

        return back()->with('status', "Role \"{$role->name}\" deleted.");
    }

    /** @return array{name:string, description:?string, permissions:list<string>} */
    private function validated(Request $request, ?StaffRole $role = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('staff_roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(Permissions::all())],
        ]);

        return [
            'name' => trim($data['name']),
            'description' => $data['description'] ?? null,
            'permissions' => Permissions::clean($data['permissions'] ?? []),
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = rtrim(substr(Str::slug($name), 0, 50), '-') ?: 'role'; // room for "-2" in 60 characters
        $slug = $base;
        for ($i = 2; StaffRole::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
