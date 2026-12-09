<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WHMCS-style administrator roles: named roles with a permission checklist (config/permissions.php), staff get one.
 * Seeds the system roles (only missing slugs, so edited roles are kept) and maps existing staff:
 * users.role admin / billing / support => the matching system role. users.role stays (client vs staff, back compat).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_roles')) {
            Schema::create('staff_roles', function (Blueprint $table) {
                $table->id();
                $table->string('name', 60);
                $table->string('slug', 60)->unique();
                $table->string('description', 255)->nullable();
                $table->json('permissions')->nullable();
                $table->boolean('is_system')->default(false);
                $table->timestamps();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'staff_role_id')) {
                $table->foreignId('staff_role_id')->nullable()->after('role')->constrained('staff_roles')->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'staff_disabled_at')) {
                $table->timestamp('staff_disabled_at')->nullable()->after('staff_role_id');
            }
        });

        foreach (config('permissions.roles', []) as $slug => $role) {
            if (DB::table('staff_roles')->where('slug', $slug)->exists()) {
                continue;
            }
            DB::table('staff_roles')->insert([
                'name' => $role['name'],
                'slug' => $slug,
                'description' => $role['description'] ?? null,
                'permissions' => json_encode(array_values($role['permissions'])),
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (['admin' => 'administrator', 'billing' => 'billing', 'support' => 'support'] as $legacy => $slug) {
            $id = DB::table('staff_roles')->where('slug', $slug)->value('id');
            DB::table('users')->where('role', $legacy)->whereNull('staff_role_id')->update(['staff_role_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'staff_role_id')) {
                $table->dropConstrainedForeignId('staff_role_id');
            }
            if (Schema::hasColumn('users', 'staff_disabled_at')) {
                $table->dropColumn('staff_disabled_at');
            }
        });
        Schema::dropIfExists('staff_roles');
    }
};
