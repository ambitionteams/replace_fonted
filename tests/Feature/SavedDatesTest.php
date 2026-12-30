<?php

namespace Tests\Feature;

use App\Models\CronRun;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** MariaDB moves the first plain timestamp of a table at every save, unless the column has its own default. SQLite never shows it, nor a value too long for its column. */
class SavedDatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_migration_adds_a_date_the_database_changes_by_itself(): void
    {
        $fixed = (require database_path('migrations/2026_12_30_000004_keep_the_dates_as_saved.php'))::COLUMNS;
        $found = [];
        foreach (glob(database_path('migrations/*.php')) as $file) {
            preg_match_all('/->timestamp\(\'(\w+)\'\)([^;]*);/', (string) file_get_contents($file), $m, PREG_SET_ORDER);
            foreach ($m as [, $column, $rest]) {
                if (! str_contains($rest, 'nullable') && ! str_contains($rest, 'useCurrent') && ! str_contains($rest, 'default(') && ! in_array($column, $fixed, true)) {
                    $found[] = basename($file).": {$column}";
                }
            }
        }

        $this->assertSame([], $found, 'Add ->useCurrent() or ->nullable(), or use dateTime().');
    }

    public function test_a_saved_date_stays_when_the_row_is_updated(): void
    {
        $run = CronRun::create(['command' => 'x', 'status' => 'running', 'started_at' => '2026-01-02 03:04:05']);
        $run->update(['status' => 'ok']);

        $this->assertSame('2026-01-02 03:04:05', $run->fresh()->started_at->toDateTimeString());
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->assertSame([], DB::select("select table_name, column_name from information_schema.columns where table_schema = database() and extra like '%on update%'"));
        }
    }

    /** Fails on MySQL / MariaDB only: run the suite there before a release. */
    public function test_long_values_fit_their_columns(): void
    {
        $user = User::factory()->create();
        $login = 'info@'.str_repeat('long-company-name-', 3).'group.co.in';
        $service = Service::create(['user_id' => $user->id, 'plan_slug' => 'shared-basic', 'group' => 'email', 'cycle' => 'monthly', 'currency' => 'INR', 'status' => 'pending', 'username' => $login, 'recurring_amount' => 1]);
        $invoice = Invoice::create(['user_id' => $user->id, 'status' => 'partially_refunded', 'currency' => 'INR', 'subtotal' => 1, 'total' => 1, 'tax_type' => 'none', 'billing' => [], 'due_at' => now()]);

        $this->assertSame($login, $service->fresh()->username);
        $this->assertSame('partially_refunded', $invoice->fresh()->status);
    }
}
