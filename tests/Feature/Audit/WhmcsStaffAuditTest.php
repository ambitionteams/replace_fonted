<?php

namespace Tests\Feature\Audit;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Admin\WhmcsSource;
use Tests\Feature\Billing\BillingTestCase;

class WhmcsStaffAuditTest extends BillingTestCase
{
    use WhmcsSource;

    #[DataProvider('statuses')]
    public function test_admin_with_the_same_email_as_a_whmcs_client(string $status): void
    {
        $this->bootWhmcs();
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'boss@example.in']);
        DB::connection('whmcs')->table('tblclients')->insert(['id' => 3, 'firstname' => 'X', 'lastname' => 'Y', 'email' => 'boss@example.in', 'country' => 'IN', 'status' => $status, 'currency' => 1]);
        $this->artisan('whmcs:import')->assertSuccessful();
        $this->actingAs($admin->fresh())->get(route('admin.dashboard'))->assertOk();
    }

    public static function statuses(): array { return ['active (control)' => ['Active'], 'closed' => ['Closed']]; }
}
