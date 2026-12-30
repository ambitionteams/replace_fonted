<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PromoCode;
use App\Models\Quote;
use App\Models\Server;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/**
 * MariaDB refuses a value that does not fit its column (SQLite keeps it): the longest value a form accepts must fit, and
 * a longer one gets a message on the form, never an error page (found on MariaDB, 2026-12-31).
 */
class LongestValuesTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Mail::fake();
        Http::fake(['*' => Http::response('', 404)]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_an_address_longer_than_its_column_is_refused_on_the_form(): void
    {
        $user = User::factory()->billedIn()->create();
        $form = ['name' => 'Test Person', 'phone' => '+91 98765 43210', 'country' => 'IN', 'state' => '27', 'city' => 'Pune', 'postcode' => '411001', 'address_line1' => str_repeat('a', 160), 'address_line2' => str_repeat('b', 160)];
        $this->actingAs($user)->put(route('dashboard.account.update'), $form)->assertSessionHasNoErrors();
        $this->put(route('dashboard.account.update'), ['address_line1' => str_repeat('a', 161), 'address_line2' => str_repeat('b', 161)] + $form)->assertSessionHasErrors(['address_line1', 'address_line2']);
        $this->post(route('checkout.address'), ['address_line1' => str_repeat('a', 161)] + $form)->assertSessionHasErrors('address_line1');
    }

    public function test_a_sign_up_phone_fits_with_its_dial_code(): void
    {
        $form = ['account_type' => 'personal', 'name' => 'Test Person', 'password' => 'Made-up#12345', 'password_confirmation' => 'Made-up#12345'];
        $try = fn (string $country, string $phone) => $this->post(route('register.store'), ['email' => uniqid().'@example.com', 'phone_country' => $country, 'phone' => $phone] + $form);
        $try('AE', '50 (123) 456-78-90')->assertSessionHasErrors('phone');           // +971 and 18 more
        $try('IN', '(098765) - (43210)')->assertSessionHasErrors('phone');
        $try('OTHER', '+4 '.str_repeat('1', 18))->assertSessionHasErrors('phone');
        $try('AE', '50 123 45-67')->assertSessionHasNoErrors();
        $this->assertLessThanOrEqual(20, mb_strlen(User::latest('id')->first()->phone));
    }

    public function test_admin_numbers_and_dates_stay_inside_their_columns(): void
    {
        $coupon = ['code' => 'LONGEST', 'type' => 'fixed', 'value' => 10, 'currency' => 'INR'];
        $this->actingAs($this->admin())->post(route('admin.coupons.store'), ['min_subtotal' => 99999999999, 'max_uses' => 99999999999, 'expires_at' => '2099-12-31'] + $coupon)
            ->assertSessionHasErrors(['min_subtotal', 'max_uses', 'expires_at']);
        $this->post(route('admin.coupons.store'), ['min_subtotal' => 9999999, 'max_uses' => 1000000, 'expires_at' => '2037-12-31'] + $coupon)->assertSessionHasNoErrors();
        $this->assertTrue(PromoCode::where('code', 'LONGEST')->exists());

        $server = ['name' => 'S1', 'module' => 'cpanel', 'hostname' => 's1.example.net', 'username' => 'root', 'credentials' => 'made-up'];
        $this->post(route('admin.servers.store'), ['max_accounts' => 99999999999] + $server)->assertSessionHasErrors('max_accounts');
        $this->assertSame(0, Server::count());

        $client = User::factory()->billedIn()->create();
        $domain = Domain::create(['user_id' => $client->id, 'name' => 'dates.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 700, 'expires_at' => now()->addYear()]);
        $this->put(route('admin.domains.update', $domain), ['name' => 'dates.in', 'registrar_id' => '', 'status' => 'active', 'recurring_amount' => 700, 'registered_at' => '1960-01-01', 'expires_at' => '2099-12-31'])->assertSessionHasErrors(['registered_at', 'expires_at']);
        $this->put(route('admin.domains.update', $domain), ['name' => 'x.'.str_repeat('a', 33), 'registrar_id' => '', 'status' => 'active', 'recurring_amount' => 700])->assertSessionHasErrors('name'); // the ending has 32 characters
        $this->post(route('admin.domains.action', $domain), ['action' => 'expiry', 'expires_at' => '2099-12-31'])->assertSessionHasErrors('expires_at');

        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $service = Service::where('user_id', $client->id)->sole();
        $this->actingAs($this->admin())->put(route('admin.services.billing', $service), ['recurring_amount' => 100, 'cycle' => 'monthly', 'next_due_at' => '2099-12-31'])->assertSessionHasErrors('next_due_at');
    }

    public function test_a_quote_line_and_a_role_name_fit_where_they_go_next(): void
    {
        $client = User::factory()->billedIn()->create();
        $quote = fn (string $sac) => $this->actingAs($this->admin())->post(route('admin.quotes.store'), ['user_id' => $client->id, 'subject' => 'Offer', 'valid_until' => now()->addWeek()->toDateString(), 'currency' => 'INR',
            'items' => [['description' => 'Work', 'sac' => $sac, 'amount' => 100]]]);
        $quote('998315998')->assertSessionHasErrors('items.0.sac'); // 9 characters; an invoice line keeps 8
        $quote('99831599')->assertSessionHasNoErrors();
        $this->post(route('admin.quotes.convert', Quote::sole()))->assertSessionHasNoErrors();
        $this->assertSame('99831599', InvoiceItem::where('invoice_id', Invoice::sole()->id)->value('sac'));

        $this->post(route('admin.staff.roles.store'), ['name' => str_repeat('ß', 60), 'permissions' => []])->assertSessionHasNoErrors(); // ß becomes ss
        $this->assertLessThanOrEqual(60, strlen(StaffRole::latest('id')->first()->slug));
    }

    public function test_texts_the_system_writes_itself_are_cut_to_fit(): void
    {
        $client = User::factory()->billedIn()->create();
        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $line = InvoiceItem::latest('id')->first();
        $line->update(['description' => str_repeat('ab ', 100)]);
        $this->assertSame(255, mb_strlen($line->fresh()->description));

        app(\App\Services\Support\TicketService::class)->open($client, 'billing', str_repeat('s', 300), 'Text');
        $this->assertSame(160, mb_strlen(Ticket::sole()->subject));
        $this->actingAs($this->admin())->post(route('admin.tickets.reply', Ticket::sole()), ['body' => str_repeat('b', 16001), 'status' => 'answered'])->assertSessionHasErrors('body');
    }
}
