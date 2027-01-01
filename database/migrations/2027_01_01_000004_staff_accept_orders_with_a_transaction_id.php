<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2027-01-01: sales and support staff place orders and accept them with the payment's transaction ID (orders.accept);
 * adding money to a client's wallet stays with administrators and billing. Changes only the Sales and Support system roles.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->change('sales', ['orders.accept'], ['wallet.topup']);
        $this->change('support', ['orders.view', 'orders.create', 'orders.accept'], []);
    }

    public function down(): void
    {
        $this->change('sales', ['wallet.topup'], ['orders.accept']);
        $this->change('support', [], ['orders.view', 'orders.create', 'orders.accept']);
    }

    private function change(string $slug, array $add, array $remove): void
    {
        $role = Schema::hasTable('staff_roles') ? DB::table('staff_roles')->where('slug', $slug)->where('is_system', true)->first() : null;
        if ($role) {
            $now = json_decode((string) $role->permissions, true) ?: [];
            DB::table('staff_roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_diff(array_unique([...$now, ...$add]), $remove))), 'updated_at' => now(),
            ]);
        }
    }
};
