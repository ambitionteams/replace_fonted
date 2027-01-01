<?php

namespace Tests\Feature\Vps;

use App\Mail\InquiryReceived;
use App\Mail\VpsLoginReady;
use App\Models\HostingPlan;
use App\Models\Inquiry;
use App\Models\Order;
use App\Models\Service;
use App\Models\StaffRole;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/** Owner 2027-01-01: Windows RDP (/windows-rdp) and Residential VPS (/residential-vps), his sizes and prices, built by hand. */
class WindowsRdpAndResidentialVpsTest extends BillingTestCase
{
    private const PASSWORD = 'Rt7#kqP2vLx9';

    private const SIZES = ['4-core' => ['4 Core', '8 GB', 699], '8-core' => ['8 Core', '16 GB', 1299], '16-core' => ['16 Core', '32 GB', 2599]];

    public function test_both_pages_sell_the_owners_sizes_at_his_prices(): void
    {
        $pricing = app(PricingService::class);
        foreach (['rdp' => ['/windows-rdp', 'Windows 10'], 'residential' => ['/residential-vps', 'Linux or Windows']] as $group => [$path, $os]) {
            $page = $this->get($path)->assertOk()->assertSee('What it does, and what it does not')->assertSee('"@type":"FAQPage"', false)
                ->assertDontSee('Instant setup')->assertSee('Order on WhatsApp')->assertSee('Order and pay through our team')->assertDontSee('name="slug"', false);
            $this->assertCount(3, $pricing->plans($group));
            foreach (self::SIZES as $size => [$cpu, $ram, $price]) {
                $plan = $pricing->plan("{$group}-{$size}");
                $this->assertSame([$cpu, $ram, $os, 'India'], [$plan['specs']['cpu'], $plan['specs']['ram'], $plan['specs']['os'], $plan['specs']['location']]);
                $this->assertEquals($price, $pricing->quote("{$group}-{$size}", 'monthly', 'INR')['price']);
                $page->assertSee('₹'.number_format($price))->assertSee(rawurlencode('I want to order '.$pricing->group($group)['name'].' '.$cpu.' for 1 month.'), false);
            }
            $this->assertSame(['monthly'], $pricing->cycles("{$group}-8-core"));
            $page->assertDontSee('data-cycle-option', false);
            $this->get('/')->assertSee($path, false)->assertSee('Upgrade your PC anytime.')->assertSee('The benefit of a residential IP');
            $this->get(route('sitemap'))->assertSee($path, false);
        }
    }

    public function test_the_migration_adds_missing_plans_and_keeps_staff_prices(): void
    {
        $migration = require database_path('migrations/2027_01_01_000002_add_windows_rdp_and_residential_vps_plans.php');
        HostingPlan::where('group', 'residential')->get()->each->delete();
        HostingPlan::where('slug', 'rdp-4-core')->first()->prices()->where('currency_code', 'INR')->where('billing_cycle', 'monthly')->update(['price' => 750, 'renewal_price' => 750]);
        $migration->up();
        $this->assertSame([3, 3], [HostingPlan::where('group', 'rdp')->count(), HostingPlan::where('group', 'residential')->count()]);
        $this->assertEquals(750, app(PricingService::class)->quote('rdp-4-core', 'monthly', 'INR')['price']);
        $this->assertEquals(1299, app(PricingService::class)->quote('residential-8-core', 'monthly', 'INR')['price']);
    }

    public function test_the_linux_form_on_the_rdp_page_goes_to_the_support_address(): void
    {
        Mail::fake();
        $form = route('hosting.rdp').'#linux';
        $this->get(route('hosting.rdp'))->assertOk()->assertSee('Need Linux instead?')->assertSee('action="'.route('rdp.linux').'"', false);

        $this->post(route('rdp.linux'), ['name' => 'Asha', 'email' => 'nope', 'message' => 'short'])->assertRedirect($form)->assertSessionHasErrors(['email', 'phone', 'message']);
        $this->post(route('rdp.linux'), ['name' => ['x'], 'email' => ['x'], 'phone' => ['x'], 'message' => ['x']])->assertRedirect($form)->assertSessionHasErrors('name');
        $this->post(route('rdp.linux'), ['website' => 'http://spam.example', 'name' => 'Bot'])->assertRedirect($form);
        $this->assertSame(0, Inquiry::count());

        $data = ['name' => 'Asha Rao', 'email' => 'asha@client.test', 'phone' => '+91 98765 43210', 'message' => 'Ubuntu desktop with 8 cores and 16 GB RAM.'];
        $this->post(route('rdp.linux'), $data + ['department' => 'billing', 'status' => 'closed'])->assertRedirect($form)->assertSessionHas('inquiry_sent', 'Asha');
        $inquiry = Inquiry::sole();
        $this->assertSame(['support', 'Linux RDP requirement', $data['phone'], $data['message']], [$inquiry->department, $inquiry->subject, $inquiry->phone, $inquiry->message]);
        Mail::assertSent(InquiryReceived::class, fn ($m) => $m->hasTo(config('ambition.contact.support_email')) && $m->hasReplyTo('asha@client.test') && str_contains($m->render(), $data['message']));
        $this->get(route('hosting.rdp'))->assertSee('Thanks, Asha.');
    }

    private function buy(string $plan): array
    {
        config(['admin.require_two_factor' => false]);
        Mail::fake();
        $client = User::factory()->billedIn('27')->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.orders.store'), ['user_id' => $client->id, 'products' => [['slug' => $plan, 'cycle' => 'monthly']],
            'payment' => 'paid', 'method' => 'upi', 'reference' => 'UTR-'.$plan, 'received' => 'price', 'run_automation' => '0'])->assertSessionHasNoErrors();
        $service = Service::where('user_id', $client->id)->sole();
        $this->assertSame('pending', $service->status); // paid, but never active before staff hand it over
        $this->actingAs($client);

        return [$client, $service, $admin];
    }

    public function test_nobody_orders_them_on_the_website_not_even_from_an_older_cart(): void
    {
        $client = User::factory()->billedIn('27')->create();
        foreach (['rdp-4-core' => 'hosting.rdp', 'residential-8-core' => 'hosting.residential'] as $slug => $page) {
            $this->actingAs($client)->post(route('cart.add'), ['type' => 'plan', 'slug' => $slug, 'cycle' => 'monthly'])->assertRedirect(route($page))->assertSessionHas('error');
            $this->postJson(route('cart.add'), ['type' => 'plan', 'slug' => $slug])->assertStatus(422);
        }
        $this->withSession(['cart.items' => ['old' => ['type' => 'plan', 'slug' => 'rdp-4-core', 'cycle' => 'monthly']]])
            ->get(route('cart.index'))->assertOk()->assertDontSee('Windows RDP — 4 Core');
        $this->withSession(['cart.items' => ['old' => ['type' => 'plan', 'slug' => 'rdp-4-core', 'cycle' => 'monthly']]])->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1']);
        $this->assertSame(0, Order::count());
    }

    /** Paid on WhatsApp: sales makes the account, places the order with the transaction ID and hands over the login; support does the same. */
    public function test_sales_and_support_staff_do_the_whole_order_and_the_renewal(): void
    {
        config(['admin.require_two_factor' => false]);
        Mail::fake();
        $role = StaffRole::where('slug', 'sales')->firstOrFail();
        $sales = User::factory()->create(['role' => $role->legacyRole(), 'staff_role_id' => $role->id]);
        $this->actingAs($sales)->get(route('admin.clients'))->assertOk()->assertSee('Add new client');
        $this->get(route('admin.clients.create'))->assertOk();

        $client = User::factory()->billedIn('27')->create();
        $this->post(route('admin.clients.wallet', $client), ['action' => 'topup', 'amount' => 1299, 'currency' => 'INR', 'method' => 'upi', 'reference' => 'UTR-WA-0'])->assertSessionHasNoErrors(); // staff add money to a wallet too
        $this->assertEquals(1299, (float) $client->fresh()->wallet_balance);
        $new = ['user_id' => $client->id, 'payment' => 'paid', 'method' => 'whatsapp', 'run_automation' => '1', 'products' => [['slug' => 'rdp-8-core', 'cycle' => 'monthly']]];
        $this->post(route('admin.orders.store'), $new + ['received' => 'price'])->assertSessionHasErrors('reference');
        $this->post(route('admin.orders.store'), $new + ['reference' => 'UTR-WA-1'])->assertSessionHasErrors('received');
        $this->assertSame(0, Order::count());
        $this->post(route('admin.orders.store'), $new + ['reference' => 'UTR-WA-1', 'received' => 'price'])->assertSessionHasNoErrors();
        $order = Order::sole();
        $service = $order->services()->sole();
        $this->assertSame(['active', 'pending'], [$order->status, $service->status]); // accepted; active only with its login
        $invoice = $order->invoices()->sole();
        $this->assertSame(['paid', 'none', '1299.00', false], [$invoice->status, $invoice->tax_type, (string) $invoice->total, $invoice->isGst()]);
        $this->assertSame(['WhatsApp payment', 'UTR-WA-1'], [$invoice->payments()->sole()->methodLabel(), $invoice->payments()->sole()->reference()]);
        $this->post(route('admin.orders.store'), $new + ['reference' => 'utr wa 1', 'received' => 'price'])->assertSessionHasErrors('reference'); // one payment, one order

        $login = ['ip_address' => '203.0.113.40', 'ssh_port' => 3389, 'username' => 'Administrator', 'password' => self::PASSWORD, 'activate' => '1', 'ticket' => '1'];
        $this->get(route('admin.services.show', $service))->assertOk()->assertSee('Save and activate')->assertDontSee('svc-terminate');
        $this->put(route('admin.services.login-details', $service), $login)->assertSessionHasNoErrors();
        $this->assertSame('active', $service->fresh()->status);

        // Renewal: the client asks the team; staff record the payment and the date moves on.
        $due = $service->fresh()->next_due_at->copy();
        $this->get(route('admin.services.show', $service))->assertSee('Record payment and renew');
        $this->post(route('admin.services.renew-paid', $service), ['method' => 'whatsapp', 'reference' => 'UTR-WA-1', 'received' => 'gst'])->assertSessionHas('error');
        $this->assertSame(1, $client->invoices()->where('type', 'tax')->count());
        $this->post(route('admin.services.renew-paid', $service), ['method' => 'whatsapp', 'reference' => 'UTR-WA-2', 'received' => 'gst'])->assertSessionHas('status');
        $this->assertSame($due->addMonthNoOverflow()->toDateString(), $service->fresh()->next_due_at->toDateString());
        $this->assertEquals(1532.82, (float) $client->invoices()->latest('id')->first()->total);
        $this->actingAs($client)->get(route('dashboard.services.show', $service))->assertOk()->assertSee('To renew, contact our team.')->assertDontSee('Raise renewal invoice');
        $this->get(route('dashboard.services'))->assertOk()->assertDontSee('Raise renewal invoice');
        $this->post(route('dashboard.services.renew', $service))->assertRedirect(route('dashboard.services.show', $service))->assertSessionHas('error');
        $this->assertSame(2, $client->invoices()->where('type', 'tax')->count());

        // Support staff work the same way.
        $support = StaffRole::where('slug', 'support')->firstOrFail();
        $support = User::factory()->create(['role' => $support->legacyRole(), 'staff_role_id' => $support->id]);
        $this->actingAs($support)->put(route('admin.services.login-details', $service), ['ip_address' => '203.0.113.41'] + $login)->assertSessionHasNoErrors();
        $this->assertSame('203.0.113.41', $service->fresh()->ip_address);

        // Unpaid: an order, but no Accept without the transaction ID and no login for the client.
        $this->post(route('admin.orders.store'), ['user_id' => $client->id, 'payment' => 'invoice', 'products' => [['slug' => 'residential-4-core', 'cycle' => 'monthly']]]);
        $unpaid = Order::latest('id')->first();
        $this->post(route('admin.orders.status', $unpaid), ['action' => 'accept'])->assertSessionHas('error');
        $this->put(route('admin.services.login-details', $unpaid->services()->sole()), ['protocol' => 'rdp'] + $login)->assertSessionHas('error');
        $this->assertSame('pending', $unpaid->services()->sole()->status);
        $this->post(route('admin.orders.status', $unpaid), ['action' => 'cancel'])->assertForbidden();
        $this->get(route('admin.orders.show', $unpaid))->assertOk()->assertSee('Record payment and accept')->assertSee('824.82');
        $pay = ['action' => 'accept', 'method' => 'upi', 'reference' => 'UTR-WA-3'];
        $this->post(route('admin.orders.status', $unpaid), $pay)->assertSessionHas('error'); // what was received is not said
        $this->post(route('admin.orders.status', $unpaid), ['reference' => 'UTR-WA-2', 'received' => 'gst'] + $pay)->assertSessionHas('error'); // used already
        $this->assertSame('pending', $unpaid->fresh()->orderStatus());
        $this->post(route('admin.orders.status', $unpaid), $pay + ['received' => 'gst'])->assertSessionHas('status');
        $this->assertSame('active', $unpaid->fresh()->status);
        $this->assertEquals(824.82, (float) $unpaid->invoices()->sole()->total);

        // Any other product is accepted the same way; its server login stays with the server team.
        $vps = collect(app(PricingService::class)->plans('vps'))->first()['slug'];
        $this->post(route('admin.orders.store'), ['user_id' => $client->id, 'payment' => 'invoice', 'products' => [['slug' => $vps, 'cycle' => 'monthly']]])->assertSessionHasNoErrors();
        $other = Order::latest('id')->first();
        $this->put(route('admin.services.login-details', $other->services()->sole()), $login)->assertForbidden();
    }

    /** Owner 2027-01-01: staff give a GST invoice to the client who needs one, a normal invoice to everyone else. */
    public function test_staff_type_the_gstin_of_a_client_who_needs_a_gst_invoice(): void
    {
        config(['admin.require_two_factor' => false, 'ambition.gstin' => '27AAPFU0939F1ZV']);
        Mail::fake();
        $role = StaffRole::where('slug', 'sales')->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => $role->legacyRole(), 'staff_role_id' => $role->id]));
        $client = User::factory()->billedIn('27')->create(['gstin' => null]);
        $order = ['user_id' => $client->id, 'products' => [['slug' => 'rdp-4-core', 'cycle' => 'monthly']], 'payment' => 'paid', 'method' => 'whatsapp', 'run_automation' => '1'];

        $this->get(route('admin.orders.create', ['client' => $client->id]))->assertOk()->assertSee('GSTIN (for a GST invoice)');
        foreach (['27AAPFU0939F1ZZ', '29AAPFU0939F1ZR'] as $wrong) { // check digit; another state
            $this->post(route('admin.orders.store'), $order + ['reference' => 'UTR-G-1', 'received' => 'gst', 'gstin' => $wrong])->assertSessionHasErrors('gstin');
        }
        $this->post(route('admin.orders.store'), $order + ['reference' => 'UTR-G-1', 'received' => 'gst', 'gstin' => ['x']])->assertSessionHasErrors('gstin');
        $this->assertSame(0, Order::count());

        // Price only: a normal invoice, and the GSTIN box does not count.
        $this->post(route('admin.orders.store'), $order + ['reference' => 'UTR-G-1', 'received' => 'price', 'gstin' => '27AAPFU0939F1ZV'])->assertSessionHasNoErrors();
        $this->assertNull($client->fresh()->gstin);
        $this->assertFalse($client->invoices()->sole()->isGst());

        // An unpaid order accepted later, with the GSTIN typed in the dialog.
        $this->post(route('admin.orders.store'), ['payment' => 'invoice'] + $order)->assertSessionHasNoErrors();
        $open = Order::latest('id')->first();
        $this->post(route('admin.orders.status', $open), ['action' => 'accept', 'method' => 'upi', 'reference' => 'UTR-G-2', 'received' => 'gst', 'gstin' => '27aapfu0939f1zv'])->assertSessionHas('status');
        $invoice = $open->invoices()->sole();
        $this->assertSame([true, '824.82', '27AAPFU0939F1ZV'], [$invoice->isGst(), (string) $invoice->total, $client->fresh()->gstin]);

        // A GSTIN on the account is never replaced from here.
        $this->get(route('admin.orders.create', ['client' => $client->id]))->assertSee('GST invoice for GSTIN')->assertDontSee('GSTIN (for a GST invoice)');
        $this->post(route('admin.orders.store'), $order + ['reference' => 'UTR-G-3', 'received' => 'gst', 'gstin' => '29AAPFU0939F1ZR'])->assertSessionHasNoErrors();
        $this->assertSame('27AAPFU0939F1ZV', $client->fresh()->gstin);
        $this->assertTrue($client->invoices()->latest('id')->first()->isGst());
    }

    public function test_a_paid_rdp_order_is_handed_over_with_a_windows_login(): void
    {
        [$client, $service, $admin] = $this->buy('rdp-8-core');
        $this->get(route('dashboard.services.show', $service))->assertOk()->assertSee('Our team is setting up your server')->assertDontSee('Tell us which operating system');

        $save = route('admin.services.login-details', $service);
        $login = ['ip_address' => '203.0.113.20', 'ssh_port' => 3389, 'username' => 'Administrator', 'password' => self::PASSWORD, 'os' => 'Windows 10', 'activate' => '1', 'ticket' => '1'];
        $this->actingAs($admin)->get(route('admin.services.show', $service))->assertOk()->assertSee('RDP login details')->assertSee('value="3389"', false)->assertSee('value="Administrator"', false);
        $this->put($save, $login)->assertSessionHas('error'); // not accepted yet
        $this->post(route('admin.orders.status', $service->order_id), ['action' => 'accept'])->assertSessionHas('status');
        $this->put($save, ['ssh_port' => 22] + $login)->assertSessionHasErrors('ssh_port');
        $this->put($save, ['protocol' => 'ssh'] + $login)->assertSessionHasNoErrors(); // an RDP plan is always Windows
        $this->assertSame(['active', 'rdp'], [$service->fresh()->status, $service->fresh()->providerData('vps.protocol')]);

        $ticket = Ticket::where('user_id', $client->id)->sole();
        $this->assertSame('RDP login details: 203.0.113.20', $ticket->subject);
        $body = $ticket->messages()->sole()->body;
        $this->assertStringContainsString('Remote Desktop Connection', $body);
        $this->assertStringContainsString('Username: Administrator', $body);
        $this->assertStringNotContainsString('PuTTY', $body);
        $this->assertStringNotContainsString('ssh ', $body);
        Mail::assertSent(VpsLoginReady::class, fn ($m) => str_contains($m->render(), 'Remote Desktop') && ! str_contains($m->render(), self::PASSWORD) && ! str_contains($m->render(), 'PuTTY'));

        // The client: Remote Desktop details, the password only on request, and no SSH control panel.
        $this->actingAs($client)->get(route('dashboard.services.show', $service))->assertOk()->assertSee('Remote Desktop login')->assertSee('203.0.113.20')
            ->assertSee('Ticket #'.$ticket->number)->assertDontSee('PuTTY')->assertDontSee(route('dashboard.servers.show', $service))->assertDontSee(self::PASSWORD);
        $this->post(route('dashboard.services.server-password', $service))->assertOk()->assertSee(self::PASSWORD);
        $this->get(route('dashboard.vps'))->assertOk()->assertSee('How to connect')->assertDontSee('Manage server');
        $this->get(route('dashboard.servers.show', $service))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('dashboard.services.show', $service))->assertNotFound();
    }

    public function test_a_residential_vps_is_handed_over_as_linux_or_windows(): void
    {
        [$client, $service, $admin] = $this->buy('residential-4-core');
        $this->get(route('dashboard.services.show', $service))->assertSee('Tell us which operating system you want');
        $this->actingAs($admin)->get(route('admin.services.show', $service))->assertOk()->assertSee('How does the client connect?');
        $this->post(route('admin.orders.status', $service->order_id), ['action' => 'accept']);

        $save = route('admin.services.login-details', $service);
        $login = ['protocol' => 'ssh', 'ip_address' => '203.0.113.30', 'ssh_port' => 22, 'username' => 'root', 'password' => self::PASSWORD, 'activate' => '1'];
        $this->put($save, ['username' => 'Administrator'] + $login)->assertSessionHasErrors('username');
        $this->put($save, $login)->assertSessionHasNoErrors();
        $this->actingAs($client)->get(route('dashboard.services.show', $service))->assertSee('Server login (SSH)')->assertSee(route('dashboard.servers.show', $service));

        // Reinstalled with Windows on another port.
        $this->actingAs($admin)->put($save, ['protocol' => 'rdp', 'ip_address' => '203.0.113.30', 'ssh_port' => 3390, 'username' => 'Administrator'])->assertSessionHasNoErrors();
        $this->actingAs($client)->get(route('dashboard.services.show', $service))->assertSee('Remote Desktop login')->assertSee('203.0.113.30:3390')->assertDontSee('Server login (SSH)');
    }

    public function test_the_plan_page_offers_no_automatic_set_up_and_a_management_plan_needs_a_real_vps(): void
    {
        config(['admin.require_two_factor' => false]);
        $plan = HostingPlan::where('slug', 'rdp-4-core')->sole();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.pricing.plan', $plan))->assertOk()->assertSee('Your team builds this server by hand');
        $this->assertNotContains('rdp', Service::VPS_GROUPS);
        $this->assertNotContains('residential', Service::VPS_GROUPS);
    }
}
