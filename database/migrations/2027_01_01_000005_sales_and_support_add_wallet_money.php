<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2027-01-01 (later the same day): sales and support staff add money to a client's wallet, with its transaction ID.
 * Takes back what 2027_01_01_000004 removed from Sales. Changes only the Sales and Support system roles.
 */
return new class extends Migration
{
    private const ADD = ['sales' => ['wallet.view', 'wallet.topup'], 'support' => ['wallet.view', 'wallet.topup']];

    public function up(): void
    {
        $this->change(fn (array $now, array $add) => array_unique([...$now, ...$add]));
    }

    public function down(): void
    {
        $this->change(fn (array $now, array $add) => array_diff($now, ['wallet.topup']));
    }

    private function change(Closure $permissions): void
    {
        foreach (Schema::hasTable('staff_roles') ? self::ADD : [] as $slug => $add) {
            if ($role = DB::table('staff_roles')->where('slug', $slug)->where('is_system', true)->first()) {
                DB::table('staff_roles')->where('id', $role->id)->update([
                    'permissions' => json_encode(array_values($permissions(json_decode((string) $role->permissions, true) ?: [], $add))), 'updated_at' => now(),
                ]);
            }
        }
    }
};
