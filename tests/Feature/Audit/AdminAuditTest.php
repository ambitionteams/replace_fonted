<?php

namespace Tests\Feature\Audit;

use App\Models\DomainTld;
use App\Models\HostingPlan;
use App\Models\PromoCode;
use App\Models\Quote;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Cart\Promotions;
use App\Services\Mail\EmailTemplateManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Billing\BillingTestCase;

/** Admin panel defects found in the night audit of 2026-12-31. */
class AdminAuditTest extends BillingTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        Http::fake(['*' => Http::response('', 503)]);
        $this->actingAs($this->admin = User::factory()->create(['role' => 'admin']));
    }

    public function test_a_code_works_for_the_whole_indian_day_and_keeps_its_days_when_saved_again(): void
    {
        $body = ['code' => 'DAY1', 'type' => 'percent', 'value' => 10, 'is_active' => 1, 'starts_at' => '2027-01-10', 'expires_at' => '2027-01-10'];
        $this->post(route('admin.coupons.store'), $body)->assertSessionHasNoErrors();
        $code = PromoCode::firstWhere('code', 'DAY1');
        $works = function (string $ist) use ($code) {
            Carbon::setTestNow(Carbon::parse($ist, 'Asia/Kolkata')->utc());

            return app(Promotions::class)->evaluate($code, [['amount' => 100, 'group' => 'shared', 'type' => 'plan']], 'INR')['error'] === null;
        };
        $this->assertSame([false, true, true, true, false], array_map($works, ['2027-01-09 23:50', '2027-01-10 00:10', '2027-01-10 12:00', '2027-01-10 23:50', '2027-01-11 00:10']));
        Carbon::setTestNow();

        $this->get(route('admin.coupons.edit', $code))->assertSee('value="2027-01-10"', false)->assertDontSee('value="2027-01-09"', false);
        $before = $code->expires_at->toDateTimeString();
        $this->put(route('admin.coupons.update', $code), $body)->assertSessionHasNoErrors();
        $this->assertSame($before, $code->fresh()->expires_at->toDateTimeString());
    }

    public function test_the_win_back_message_names_the_company(): void
    {
        User::factory()->create(['name' => 'Asha Rao']);
        $offer = PromoCode::create(['code' => 'COME1', 'type' => 'percent', 'value' => 20, 'is_active' => true, 'audience' => 'no_active_service', 'expires_at' => now()->addDays(5)]);
        $csv = $this->get(route('admin.clients.export', ['usage' => 'none', 'offer' => $offer->id]))->streamedContent();
        $this->assertStringContainsString('Dear Asha, we miss you at '.config('ambition.brand').'!', $csv);
    }

    public function test_every_row_of_the_longest_page_can_be_ticked(): void
    {
        $ids = User::factory()->count(120)->create()->pluck('id')->all();
        $this->post(route('admin.clients.bulk'), ['ids' => $ids, 'bulk_action' => 'deactivate'])->assertSessionHasNoErrors();
        $this->assertSame(120, User::where('status', 'inactive')->count());
    }

    public function test_domain_prices_are_never_lost_without_a_word_and_never_zero(): void
    {
        $com = DomainTld::firstWhere('tld', 'com');
        $save = fn (string $price, bool $active = true) => $this->from(route('admin.pricing.domains'))->post(route('admin.pricing.tlds'), ['tlds' => [$com->id => ($active ? ['is_active' => 1] : []) + ['prices' => ['INR' => ['register' => $price]]]]]);
        $stored = fn () => (float) $com->prices()->where('currency_code', 'INR')->value('register');
        $old = $stored();

        $save('1,299')->assertSessionHasErrors("tlds.{$com->id}.prices.INR.register");
        $this->followingRedirects();
        $save('1,299')->assertSee('value="1,299"', false)->assertSee('The .com INR register price must be a number without commas');
        $this->followRedirects = false;
        foreach (['0', ''] as $wrong) {
            $save($wrong)->assertSessionHasErrors("tlds.{$com->id}.prices.INR.register");
        }
        $this->assertSame($old, $stored());

        $save('1299')->assertSessionHasNoErrors();
        $this->assertSame(1299.0, $stored());
        $save('', false)->assertSessionHasNoErrors();
        $this->assertFalse((bool) $com->fresh()->is_active);
    }

    public function test_the_free_domain_keeps_its_dot(): void
    {
        HostingPlan::whereNotNull('free_domain')->get()->each(fn ($plan) => $plan->update(['free_domain' => ltrim($plan->free_domain, '.')]));
        $this->get(route('home'))->assertSee('free .in domain on')->assertDontSee('free in domain on');
    }

    public function test_a_quote_line_without_an_amount_is_refused_and_expired_quotes_are_found(): void
    {
        Mail::fake();
        $client = User::factory()->create(['country' => 'IN', 'state' => '27']);
        $body = ['user_id' => $client->id, 'subject' => 'Setup', 'valid_until' => now()->addDays(5)->toDateString(), 'currency' => 'INR', 'items' => [['description' => 'Website', 'amount' => '1000'], ['description' => 'Hosting 1 year', 'amount' => '']]];
        $this->post(route('admin.quotes.store'), $body)->assertSessionHasErrors('items.1.amount');
        $this->assertSame(0, Quote::count());

        $body['items'][1] = ['description' => '', 'amount' => ''];
        $this->post(route('admin.quotes.store'), $body)->assertSessionHasNoErrors();
        $quote = Quote::sole();
        $this->get(route('admin.quotes', ['status' => 'expired']))->assertDontSee(route('admin.quotes.show', $quote));
        $quote->update(['valid_until' => now()->subDays(3)]);
        $this->get(route('admin.quotes', ['status' => 'expired']))->assertSee(route('admin.quotes.show', $quote));
    }

    public function test_a_reply_to_a_guest_ticket_says_that_no_email_went_out(): void
    {
        Mail::fake();
        $ticket = (new Ticket)->forceFill(['user_id' => null, 'guest_name' => 'G', 'guest_email' => 'g@example.test', 'number' => '300001', 'department' => 'support', 'subject' => 's', 'priority' => 'normal', 'status' => 'open']);
        $ticket->save();
        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'hello', 'status' => 'answered'])->assertSessionHas('status', fn ($text) => str_contains($text, 'no email was sent'));
    }

    public function test_the_dashboard_counts_indian_months_and_what_is_left_to_pay(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-02-15 12:00', 'UTC'));
        $client = User::factory()->create();
        $invoice = fn (array $more) => tap((new \App\Models\Invoice)->forceFill($more + ['user_id' => $client->id, 'type' => 'tax', 'currency' => 'INR', 'tax_type' => 'none', 'subtotal' => 100, 'total' => 100, 'billing' => ['name' => 'Asha Rao']]))->save();
        $invoice(['status' => 'paid', 'paid_at' => Carbon::parse('2027-02-01 02:00', 'Asia/Kolkata')->utc(), 'due_at' => '2027-02-01']);
        $open = $invoice(['status' => 'unpaid', 'due_at' => '2027-02-10']);
        $open->payments()->create(['gateway' => 'whmcs', 'currency' => 'INR', 'amount' => 60, 'status' => 'captured']);

        $inr = $this->get(route('admin.dashboard'))->assertOk()->viewData('combined')['INR'];
        $this->assertEquals([100, 0, 40], [$inr['now'], $inr['before'], $inr['unpaid']]);
        $this->assertSame([100.0, 0.0], [end($inr['series'])['total'], $inr['series'][4]['total']]);
    }

    public function test_template_previews_fill_every_word_and_greet_with_dear(): void
    {
        foreach (EmailTemplateManager::DEFAULTS as $slug => $template) {
            $preview = $this->get(route('admin.email-templates.edit', $slug))->viewData('samplePreview');
            $this->assertStringNotContainsString('{{', $preview['subject'].$preview['body'], $slug);
            $this->assertStringStartsWith('Dear {{client_name}},', $template['body'], $slug);
        }
    }
}
