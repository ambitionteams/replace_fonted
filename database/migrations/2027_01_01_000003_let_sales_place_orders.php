<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Owner 2027-01-01: the sales team places orders for any client. Adds only orders.create to the Sales system role. */
return new class extends Migration
{
    public function up(): void
    {
        $this->change(fn (array $p) => array_values(array_unique([...$p, 'orders.create'])));
    }

    public function down(): void
    {
        $this->change(fn (array $p) => array_values(array_diff($p, ['orders.create'])));
    }

    private function change(Closure $to): void
    {
        $role = Schema::hasTable('staff_roles') ? DB::table('staff_roles')->where('slug', 'sales')->where('is_system', true)->first() : null;
        if ($role) {
            DB::table('staff_roles')->where('id', $role->id)->update([
                'permissions' => json_encode($to(json_decode((string) $role->permissions, true) ?: [])), 'updated_at' => now(),
            ]);
        }
    }
};
