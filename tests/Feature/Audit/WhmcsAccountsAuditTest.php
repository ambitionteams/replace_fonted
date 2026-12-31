<?php

namespace Tests\Feature\Audit;

use App\Models\Service;
use App\Models\User;
use App\Support\WhmcsSync;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\WhmcsSource;
use Tests\Feature\Billing\BillingTestCase;

class WhmcsAccountsAuditTest extends BillingTestCase
{
    use WhmcsSource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWhmcs();
    }

    public function test_the_whmcs_password_works_on_an_account_that_was_never_confirmed(): void
    {
        User::factory()->create(['email' => 'priya@example.in', 'password' => 'Someone-else-1!', 'email_verified_at' => null]);
        $this->artisan('whmcs:import')->assertSuccessful();
        $this->assertTrue(Auth::validate(['email' => 'priya@example.in', 'password' => 'old-whmcs-pass']));
    }

    public function test_verify_shows_no_difference_after_a_domain_was_cancelled_in_whmcs(): void
    {
        $this->artisan('whmcs:import')->assertSuccessful();
        DB::connection('whmcs')->table('tbldomains')->update(['status' => 'Cancelled']);
        $this->artisan('whmcs:sync', ['--force' => true, '--full' => true])->assertSuccessful();
        Artisan::call('whmcs:verify');
        $line = collect(explode("\n", Artisan::output()))->first(fn ($l) => str_contains($l, 'Domains (live)'));
        $this->assertStringContainsString('OK', $line, $line);
    }
}
