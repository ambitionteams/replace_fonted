<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Client number ("Client #1234", WHMCS-style) and the 6-digit support PIN staff use to verify a caller. */
class ClientIdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    public function test_sign_up_gives_a_unique_six_digit_pin_and_the_next_client_number(): void
    {
        Mail::fake();
        User::factory()->create()->forceFill(['client_number' => 1041])->save(); // e.g. the last imported WHMCS client

        $this->post(route('register.store'), [
            'account_type' => 'personal', 'name' => 'Priya Shah', 'email' => 'priya@example.in', 'phone_country' => 'IN',
            'phone' => '98200 11111', 'password' => 'monsoon#26rain', 'password_confirmation' => 'monsoon#26rain',
        ])->assertRedirect(route('verify-email'));

        $user = User::where('email', 'priya@example.in')->sole();
        $this->assertSame(1042, $user->client_number);
        $this->assertSame('Client #1042', $user->clientLabel());
        $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $user->support_pin);

        $pins = collect(range(1, 40))->map(fn () => User::factory()->create()->support_pin);
        $this->assertCount(40, $pins->unique());
        $pins->each(fn ($pin) => $this->assertTrue((int) $pin >= 100000 && (int) $pin <= 999999));
        $this->assertSame(range(1043, 1082), User::where('id', '>', $user->id)->orderBy('id')->pluck('client_number')->all());

        // Staff created as staff get no client number or PIN; the PIN never shows in JSON.
        $staff = User::factory()->create(['role' => 'support']);
        $this->assertNull($staff->fresh()->client_number);
        $this->assertNull($staff->fresh()->support_pin);
        $this->assertArrayNotHasKey('support_pin', $user->fresh()->toArray());

        // A staff account turned into a client gets its own PIN and the next client number then.
        $staff->forceFill(['role' => 'client'])->save();
        $staff->refresh();
        $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $staff->support_pin);
        $this->assertNotContains($staff->support_pin, $pins->push($user->support_pin)->all());
        $this->assertSame(1083, $staff->client_number);
    }

    public function test_migration_backfills_numbers_and_pins_for_existing_clients(): void
    {
        // Undo the columns, add accounts the old way, then run the migration again.
        $migration = require database_path('migrations/2026_12_15_000011_add_client_number_and_support_pin.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'support_pin'));
        $row = fn (string $email, array $extra = []) => DB::table('users')->insertGetId($extra + [
            'name' => $email, 'email' => $email, 'password' => 'x', 'role' => 'client', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $new = $row('new@example.in');
        $imported = $row('imported@example.in', ['legacy_whmcs_client_id' => 700]);
        $staff = $row('staff@example.in', ['role' => 'admin']);
        $later = $row('later@example.in');

        $migration->up();

        $numbers = DB::table('users')->pluck('client_number', 'id');
        $this->assertSame([700, 701, 702, null], [$numbers[$imported], $numbers[$new], $numbers[$later], $numbers[$staff]]);
        $pins = DB::table('users')->whereIn('id', [$new, $imported, $later])->pluck('support_pin');
        $this->assertCount(3, $pins->unique());
        $pins->each(fn ($pin) => $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $pin));
        $this->assertNull(DB::table('users')->where('id', $staff)->value('support_pin'));
    }

    public function test_staff_find_clients_by_pin_client_number_and_domain(): void
    {
        $priya = User::factory()->create(['name' => 'Priya Shah']);
        $priya->forceFill(['client_number' => 1234, 'support_pin' => '482915'])->save();
        $other = User::factory()->create(['name' => 'Someone Else']);
        Domain::create(['user_id' => $priya->id, 'name' => 'priyatextiles.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699]);

        // The scope used by the client list, the header search and the order client picker.
        $this->assertSame([$priya->id], User::search('482915')->pluck('id')->all());
        $this->assertSame([$priya->id], User::search('#1234')->pluck('id')->all());
        $this->assertSame([$priya->id], User::search('1234')->pluck('id')->all());
        $this->assertSame([$priya->id], User::search('priyatextiles')->pluck('id')->all());
        $this->assertSame([], User::search('48291')->where('id', $priya->id)->pluck('id')->all()); // a PIN matches exactly only
        $this->assertCount(2, User::search('')->get());

        $support = User::factory()->create(['role' => 'support']);
        $this->actingAs($support)->get(route('admin.clients', ['q' => '482915']))
            ->assertOk()->assertSee('Priya Shah')->assertDontSee('Someone Else')->assertSee('#1234');
        $this->get(route('admin.clients', ['q' => 'Client #1234']))->assertSee('Priya Shah')->assertDontSee('Someone Else');

        // "Verify a caller": the PIN is posted, the redirect URL holds only the client id, the audit no PIN.
        $this->post(route('admin.clients.pin'), ['pin' => '482915'])
            ->assertRedirect(route('admin.clients.show', $priya))->assertSessionHas('status', fn ($s) => str_contains($s, 'Client #1234'));
        $this->post(route('admin.clients.pin'), ['pin' => '111111'])->assertSessionHasErrors('pin');
        $this->post(route('admin.clients.pin'), ['pin' => '12ab'])->assertSessionHasErrors('pin');
        $this->assertStringNotContainsString('482915', AuditLog::where('action', 'client.pin_lookup')->get()->toJson());

        // The detail page shows the client number and the PIN to staff with clients.view.
        $this->get(route('admin.clients.show', $priya))->assertOk()->assertSee('Client #1234')->assertSee('482915');
        $this->get(route('admin.clients.show', $other))->assertOk()->assertDontSee('482915');
    }

    public function test_client_sees_and_regenerates_their_pin(): void
    {
        $client = User::factory()->create();
        $pin = $client->support_pin;

        $this->actingAs($client)->get(route('dashboard'))->assertOk()->assertSee($pin)->assertSee($client->clientLabel());
        $this->get(route('dashboard.account'))->assertOk()->assertSee($pin)->assertSee('Tell this PIN to our team on call or WhatsApp')->assertSee('Regenerate PIN');

        $this->post(route('dashboard.account.pin'))->assertRedirect(route('dashboard.account').'#support-pin');
        $new = $client->fresh()->support_pin;
        $this->assertNotSame($pin, $new);
        $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $new);
        $log = AuditLog::where('action', 'client.support_pin_regenerated')->sole();
        $this->assertSame($client->id, $log->subject_id);
        $this->assertStringNotContainsString($new, (string) json_encode($log->meta));
        $this->assertStringNotContainsString($pin, (string) json_encode($log->meta));

        // Throttled: 3 per 10 minutes.
        $this->post(route('dashboard.account.pin'));
        $this->post(route('dashboard.account.pin'));
        $this->post(route('dashboard.account.pin'))->assertStatus(429);
    }

    public function test_other_clients_and_clients_in_admin_cannot_see_a_pin(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $this->actingAs($intruder)->get(route('dashboard.account'))->assertOk()->assertDontSee($owner->support_pin)->assertSee($intruder->support_pin);
        $this->get(route('admin.clients', ['q' => $owner->support_pin]))->assertNotFound();
        $this->get(route('admin.clients.show', $owner))->assertNotFound();
        $this->post(route('admin.clients.pin'), ['pin' => $owner->support_pin])->assertNotFound();
    }

    public function test_invoice_shows_the_client_number(): void
    {
        $client = User::factory()->billedIn()->create();
        $invoice = \App\Models\Invoice::create([
            'user_id' => $client->id, 'status' => 'unpaid', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18,
            'subtotal' => 100, 'cgst' => 9, 'sgst' => 9, 'igst' => 0, 'total' => 118, 'billing' => $client->billingSnapshot(), 'due_at' => now(),
        ]);

        $this->actingAs($client)->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('Client #'.$client->client_number);
    }
}
