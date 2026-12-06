<?php

namespace Tests\Feature\Billing;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Pricing\PricingService;

/** The client portal shell, dashboard KPIs, global search, the order page and "Pay all". */
class ClientPortalTest extends BillingTestCase
{
    private function service(User $user, string $slug = 'shared-starter', array $attrs = []): Service
    {
        $pricing = app(PricingService::class);

        return Service::create($attrs + [
            'user_id' => $user->id, 'plan_slug' => $slug, 'group' => $pricing->plan($slug)['group'], 'cycle' => 'annually',
            'domain' => 'myshop.in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => $pricing->quote($slug, 'annually', 'INR')['renewal'],
            'activated_at' => now()->subMonths(6), 'next_due_at' => now()->addMonths(6),
        ]);
    }

    private function domain(User $user, array $attrs = []): Domain
    {
        return Domain::create($attrs + [
            'user_id' => $user->id, 'name' => 'myshop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => 799, 'auto_renew' => false, 'registered_at' => now()->subYear(), 'expires_at' => now()->addDays(20),
        ]);
    }

    public function test_dashboard_shows_kpis_quick_actions_and_the_portal_shell(): void
    {
        $user = User::factory()->billedIn()->create(['name' => 'Asha Rao']);
        $service = $this->service($user);
        $this->domain($user);
        $this->domain($user, ['name' => 'later.in', 'expires_at' => now()->addMonths(10)]);
        app(BillingService::class)->renewService($service);
        Ticket::create(['user_id' => $user->id, 'number' => '100200', 'department' => 'support', 'subject' => 'Slow site', 'status' => 'answered']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('Active services')->assertSee('Active domains')->assertSee('1 expiring soon')
            ->assertSee('Unpaid invoices')->assertSee('Pay now')->assertSee('Open tickets')
            ->assertSee('Slow site')->assertSee('myshop.in')
            // Shell: sidebar sections, global search, cart, notifications, order CTA
            ->assertSee('VPS &amp; cloud servers', false)->assertSee('Security &amp; 2FA', false)
            ->assertSee('Search services, domains, invoices, tickets')->assertSee('Order new service')
            ->assertSee('popovertarget="client-notifications"', false)->assertSee('AR')
            ->assertSee('noindex', false);
    }

    public function test_global_search_finds_only_the_users_own_records(): void
    {
        $user = User::factory()->billedIn()->create();
        $this->domain($user, ['name' => 'findme.in']);
        $this->domain(User::factory()->billedIn()->create(), ['name' => 'findother.in']);

        $this->actingAs($user)->get(route('dashboard.search', ['q' => 'find']))->assertOk()
            ->assertSee('findme.in')->assertDontSee('findother.in');
        $this->get(route('dashboard.search'))->assertOk();
        $this->get(route('dashboard.order'))->assertOk()->assertSee('Order new service');
        $this->get(route('dashboard.vps'))->assertOk();
    }

    public function test_pay_all_combines_unpaid_invoices_and_pays_each_original_once(): void
    {
        $user = User::factory()->billedIn()->create();
        $billing = app(BillingService::class);
        $a = $billing->renewService($this->service($user));
        $b = $billing->renewService($this->service($user, 'shared-business', ['domain' => 'second.in']));
        $this->assertNull($a->number);

        $this->actingAs($user)->post(route('dashboard.invoices.pay-all'))->assertRedirect();
        $mass = Invoice::where('type', 'mass_pay')->sole();
        $this->assertEqualsWithDelta((float) $a->total + (float) $b->total, (float) $mass->total, 0.001);
        $this->assertSame(2, $mass->items()->count());

        $this->get(route('dashboard.invoices.show', $mass))->assertOk()->assertSee('Combined payment')->assertSee("isn't a tax invoice", false);
        // The combined payment is not a billable invoice: not counted in the list badge or revenue.
        $this->assertSame(2, Invoice::billable()->where('user_id', $user->id)->where('status', 'unpaid')->count());

        $this->post(route('invoices.test.complete', $mass), ['outcome' => 'success'])->assertRedirect();

        $this->assertSame('paid', $mass->fresh()->status);
        $this->assertNull($mass->fresh()->number, 'a combined payment never takes a tax invoice number');
        foreach ([$a, $b] as $invoice) {
            $invoice->refresh();
            $this->assertSame('paid', $invoice->status);
            $this->assertNotNull($invoice->number);
            $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->where('status', 'captured')->count());
        }
        $this->assertNotSame($a->number, $b->number);
        $this->assertSame('active', Service::where('domain', 'second.in')->value('status'));
    }

    public function test_paying_one_invoice_cancels_a_stale_combined_payment(): void
    {
        $user = User::factory()->billedIn()->create();
        $billing = app(BillingService::class);
        $a = $billing->renewService($this->service($user));
        $billing->renewService($this->service($user, 'shared-business', ['domain' => 'second.in']));
        $mass = $billing->massPay($user, 'INR');

        $billing->markPaid($a, 'test', 'pay_direct', (float) $a->total, 'INR');

        $this->assertSame('cancelled', $mass->fresh()->status);
        // With one invoice left, "Pay all" just opens that invoice.
        $this->actingAs($user)->post(route('dashboard.invoices.pay-all'))
            ->assertRedirect(route('dashboard.invoices.show', Invoice::billable()->where('status', 'unpaid')->sole()));
        $this->assertSame(1, Invoice::where('type', 'mass_pay')->count());
    }

    public function test_pay_all_with_nothing_due_says_so(): void
    {
        $this->actingAs(User::factory()->billedIn()->create())->post(route('dashboard.invoices.pay-all'))
            ->assertRedirect(route('dashboard.invoices'))->assertSessionHas('status');
    }

    public function test_someone_elses_combined_payment_is_404(): void
    {
        $owner = User::factory()->billedIn()->create();
        $billing = app(BillingService::class);
        $billing->renewService($this->service($owner));
        $billing->renewService($this->service($owner, 'shared-business', ['domain' => 'second.in']));
        $mass = $billing->massPay($owner, 'INR');

        $this->actingAs(User::factory()->billedIn()->create())->get(route('dashboard.invoices.show', $mass))->assertNotFound();
    }
}
