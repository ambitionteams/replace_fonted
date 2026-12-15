<?php

namespace Tests\Feature\Automation;

use App\Models\CronRun;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\BillingTestCase;

/** billing:renewals-digest: today's renewals (invoices, domains, client emails) to the team Telegram chat. */
class RenewalDigestTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['notify.telegram.token' => '123:ABC', 'notify.telegram.chat_ids' => '-100200']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->travelTo(Carbon::parse('2026-12-15 04:00:00')); // 09:30 IST
    }

    private function sent(): string
    {
        return collect(Http::recorded())->map(fn ($pair) => (string) $pair[0]['text'])->implode("\n---\n");
    }

    public function test_the_digest_lists_todays_invoices_domains_and_client_emails(): void
    {
        $asha = User::factory()->create(['name' => 'Asha Rao', 'email' => 'asha@shop.test']);
        $ravi = User::factory()->create(['name' => 'Ravi Kumar', 'email' => 'ravi@else.test']);
        $domain = Domain::create(['user_id' => $asha->id, 'name' => 'ashashop.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699, 'expires_at' => '2026-12-15']);
        $invoice = Invoice::create(['user_id' => $asha->id, 'type' => 'tax', 'status' => 'unpaid', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18,
            'subtotal' => 699, 'cgst' => 62.91, 'sgst' => 62.91, 'igst' => 0, 'total' => 824.82, 'billing' => ['name' => 'Asha'], 'due_at' => '2026-12-15']);
        InvoiceItem::create(['invoice_id' => $invoice->id, 'kind' => 'renew_domain', 'domain_id' => $domain->id, 'description' => 'Domain renewal', 'amount' => 699]);
        Domain::create(['user_id' => $ravi->id, 'name' => 'ravi-blog.com', 'tld' => 'com', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999, 'expires_at' => '2026-12-15', 'auto_renew' => false]);
        Service::create(['user_id' => $ravi->id, 'plan_slug' => 'shared-plus', 'group' => 'shared', 'cycle' => 'annually', 'domain' => 'ravi-shop.in',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 1200, 'next_due_at' => '2026-12-15']);
        Domain::create(['user_id' => $ravi->id, 'name' => 'later.in', 'tld' => 'in', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 699, 'expires_at' => '2026-12-19']);
        Invoice::create(['user_id' => $ravi->id, 'type' => 'tax', 'status' => 'paid', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18,
            'subtotal' => 10, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => 10, 'billing' => ['name' => 'Ravi'], 'due_at' => '2026-12-15', 'number' => 'PAID-1']);

        $this->artisan('billing:renewals-digest')->expectsOutputToContain('2 clients: 1 invoices, 1 domains, 1 services due today')->assertSuccessful();

        $text = $this->sent();
        $this->assertStringContainsString('Renewals due today, 15 Dec 2026', $text);
        $this->assertStringContainsString('2 clients · 1 unpaid invoice', $text);
        $this->assertStringContainsString('asha@shop.test', $text);
        $this->assertStringContainsString('ashashop.in', $text);
        $this->assertStringContainsString('ravi-blog.com', $text);
        $this->assertStringContainsString('no renewal invoice', $text);
        $this->assertStringContainsString('ravi-shop.in', $text);
        $this->assertStringContainsString('Next 7 days: 0 invoices due, 1 domains expire.', $text);
        $this->assertStringNotContainsString('PAID-1', $text);
        $this->assertSame(1, substr_count($text, 'ashashop.in')); // on the invoice, not listed again under domains
        $this->assertTrue(CronRun::where('command', 'billing:renewals-digest')->where('status', 'ok')->exists());
    }

    public function test_a_quiet_day_still_says_so_and_long_lists_are_split(): void
    {
        $this->artisan('billing:renewals-digest')->assertSuccessful();
        $this->assertStringContainsString('Nothing is due today.', $this->sent());

        $user = User::factory()->create(['email' => 'bulk@shop.test']);
        foreach (range(1, 80) as $i) {
            Domain::create(['user_id' => $user->id, 'name' => "bulk-domain-number-{$i}.com", 'tld' => 'com', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999, 'expires_at' => '2026-12-15']);
        }
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $before = count(Http::recorded());
        $this->artisan('billing:renewals-digest')->assertSuccessful();
        $messages = Http::recorded()->slice($before)->values()->all();
        $this->assertGreaterThan(1, count($messages));
        foreach ($messages as [$request]) {
            $this->assertLessThanOrEqual(4096, mb_strlen((string) $request['text']));
        }
    }
}
