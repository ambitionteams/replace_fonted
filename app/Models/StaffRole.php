<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A staff role (WHMCS "Administrator Roles"): a named permission checklist. System roles are seeded from
 * config('permissions.roles') and cannot be deleted; the Administrator role always holds every permission.
 */
class StaffRole extends Model
{
    public const ADMINISTRATOR = 'administrator';

    /** users.role value written when a staff member gets one of these system roles (back compat with `staff:billing`). */
    public const LEGACY = ['administrator' => 'admin', 'billing' => 'billing', 'support' => 'support'];

    protected $fillable = ['name', 'slug', 'description', 'permissions'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'is_system' => 'boolean'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isAdministrator(): bool
    {
        return $this->slug === self::ADMINISTRATOR;
    }

    /** @return list<string> */
    public function grants(): array
    {
        return $this->isAdministrator() ? Permissions::all() : Permissions::clean($this->permissions ?? []);
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->grants(), true);
    }

    /** users.role for members of this role: admin / billing / support for those system roles, else "staff". */
    public function legacyRole(): string
    {
        return self::LEGACY[$this->slug] ?? 'staff';
    }

    /** The system role an old users.role value maps to (admin => Administrator, …). */
    public static function forLegacy(?string $role): ?self
    {
        $slug = array_search($role, self::LEGACY, true);

        return $slug === false ? null : static::where('slug', $slug)->first();
    }
}
