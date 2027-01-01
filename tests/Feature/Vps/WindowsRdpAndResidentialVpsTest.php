<?php

namespace Tests\Feature\Vps;

use App\Mail\InquiryReceived;
use App\Mail\VpsLoginReady;
use App\Models\HostingPlan;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Service;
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
                ->assertDontSee('Instant setup')->assertDontSee('wa.me/917688855600?text=Hi', false);
            $this->assertCount(3, $pricing->plans($group));
            foreach (self::SIZES as $size => [$cpu, $ram, $price]) {
                $plan = $pricing->plan("{$group}-{$size}");
                $this->assertSame([$cpu, $ram, $os, 'India'], [$plan['specs']['cpu'], $plan['specs']['ram'], $plan['specs']['os'], $plan['specs']['location']]);
                $this->assertEquals($price, $pricing->quote("{$group}-{$size}", 'monthly', 'INR')['price']);
                $page->assertSee('₹'.number_format($price))->assertSee('value="'.$group.'-'.$size.'"', false);
            }
            $this->get('/')->assertSee($path, false);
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
        $client = $this->withPlanInCart(User::factory()->billedIn('27')->create(), $plan, 'monthly');
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1'])->assertSessionHasNoErrors();
        $this->post(route('invoices.test.complete', Invoice::latest('id')->first()), ['outcome' => 'success']);
        $service = Service::where('user_id', $client->id)->sole();
        $this->assertSame('pending', $service->status); // paid, but never active before staff hand it over
        $admin = User::factory()->create(['role' => 'admin']);

        return [$client, $service, $admin];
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
