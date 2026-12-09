<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Staff role defaults from the owner's blueprint §2 (config/permissions.php roles): existing system roles get the new
 *    default permissions added (Sales: sales report + wallet top-up; Support: domains.view; …). Boxes an administrator
 *    ticked or unticked on other permissions are kept: this only adds, so it is safe to run again. Missing system roles
 *    (the Administrator role included) are created.
 * 2. Servers: WHM sign-in by API token (default) or by root password (HTTP Basic), and the package list loaded from the
 *    panel ("Load packages") so /{admin}/pricing can offer it as a select.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('staff_roles')) {
            foreach (config('permissions.roles', []) as $slug => $role) {
                $row = DB::table('staff_roles')->where('slug', $slug)->first();
                if (! $row) {
                    DB::table('staff_roles')->insert([
                        'name' => $role['name'], 'slug' => $slug, 'description' => $role['description'] ?? null,
                        'permissions' => json_encode(array_values($role['permissions'])), 'is_system' => true,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);

                    continue;
                }
                if (! $row->is_system) {
                    continue;
                }
                $current = json_decode((string) $row->permissions, true) ?: [];
                $merged = array_values(array_unique([...$current, ...$role['permissions']]));
                DB::table('staff_roles')->where('id', $row->id)->update([
                    'permissions' => json_encode($merged),
                    'description' => $role['description'] ?? $row->description,
                    'updated_at' => now(),
                ]);
            }
        }

        Schema::table('servers', function (Blueprint $table) {
            if (! Schema::hasColumn('servers', 'auth_type')) {
                $table->string('auth_type', 16)->default('token')->after('username'); // token | password (WHM root login)
            }
            if (! Schema::hasColumn('servers', 'packages')) {
                $table->json('packages')->nullable()->after('max_accounts');        // package names from listpkgs / CMD_API_PACKAGES_USER
            }
            if (! Schema::hasColumn('servers', 'packages_loaded_at')) {
                $table->timestamp('packages_loaded_at')->nullable()->after('packages');
            }
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            foreach (['auth_type', 'packages', 'packages_loaded_at'] as $column) {
                if (Schema::hasColumn('servers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
