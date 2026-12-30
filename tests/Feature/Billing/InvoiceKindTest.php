<?php

namespace Tests\Feature\Billing;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\InvoicePdf;
use App\Support\InvoiceNumber;
use Illuminate\Support\Facades\DB;

/** Owner 2026-12-30: a client with a GSTIN gets a GST invoice from the registered company, everyone else a normal one in the brand's name. */
class InvoiceKindTest extends BillingTestCase
{
    private const CLIENT_GSTIN = '27AAPFU0939F1ZV';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ambition.legal_name' => 'Sample Seller Private Limited', 'ambition.address' => "Company Road\nPune", 'ambition.invoice_address' => "Brand Street\nNashik, India",
            'admin.require_two_factor' => false]);
    }

    private function invoice(User $user, float $price = 1000): Invoice
    {
        return app(BillingService::class)->staffInvoice($user, 'INR', [], [], [['description' => 'Website setup', 'amount' => $price]], now()->addDays(3));
    }

    private function pay(Invoice $invoice): Invoice
    {
        app(BillingService::class)->markPaid($invoice, 'manual', 'UTR-'.$invoice->id, (float) $invoice->total, $invoice->currency);

        return $invoice->fresh();
    }

    public function test_without_a_gstin_the_invoice_is_a_normal_one_from_the_brand(): void
    {
        $user = User::factory()->billedIn('27')->create();
        $invoice = $this->pay($this->invoice($user));

        $this->assertFalse($invoice->isGst());
        $this->assertSame('100001', $invoice->number);
        $this->assertSame([['18.00% GST', 180.0]], $invoice->taxLines());
        $page = $this->actingAs($user)->get(route('dashboard.invoices.show', $invoice))->assertOk()
            ->assertSee('Invoice #100001')->assertSee('Brand Street')->assertSee('18.00% GST')->assertSee('Transactions')->assertSee("UTR-{$invoice->id}")
            ->assertDontSee('Tax invoice')->assertDontSee('Sample Seller')->assertDontSee(self::SELLER_GSTIN)->assertDontSee('CGST');
        $this->assertStringContainsString('Nashik, India', $page->getContent());

        $pdf = app(InvoicePdf::class)->render($invoice);
        $this->assertStringContainsString('/Count 1 ', $pdf);
        $this->assertStringNotContainsString('Sample Seller', $pdf);
        $this->assertStringContainsString('(PAID) Tj', $pdf);
    }

    public function test_with_a_gstin_it_is_a_gst_invoice_only_after_payment(): void
    {
        $user = User::factory()->billedIn('27', self::CLIENT_GSTIN)->create();
        $invoice = $this->invoice($user);
        $this->actingAs($user)->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('Proforma invoice P-')->assertDontSee('Tax invoice');
        $this->assertNull($invoice->number);

        $invoice = $this->pay($invoice);
        $this->assertSame('100001', $invoice->number);
        $this->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('Invoice #'.$invoice->number)->assertSee('18.00% GST')
            ->assertSee('Sample Seller Private Limited')->assertSee('AmbitionHost, Company Road')->assertSee(self::SELLER_GSTIN)->assertDontSee('Brand Street');
        foreach (['CGST', 'SGST', 'IGST', 'Tax invoice', 'Taxable value', 'Place of supply', 'Reverse charge'] as $extra) { // not on the owner's sample
            $this->assertStringNotContainsString($extra, $this->get(route('dashboard.invoices.show', $invoice))->getContent());
            $this->assertStringNotContainsString($extra, app(InvoicePdf::class)->render($invoice));
        }
        $this->assertStringContainsString('/Count 1 ', app(InvoicePdf::class)->render($invoice));
    }

    public function test_a_gstin_added_before_the_payment_counts_and_the_amount_stays(): void
    {
        $user = User::factory()->billedIn('27')->create();
        $invoice = $this->invoice($user);
        $user->update(['gstin' => self::CLIENT_GSTIN]);
        $paid = $this->pay($invoice);

        $this->assertTrue($paid->isGst());
        $this->assertSame((float) $invoice->total, (float) $paid->total);

        $user->update(['gstin' => null]); // later changes never touch a paid invoice
        $this->assertTrue($paid->fresh()->isGst());
    }

    public function test_the_company_of_gst_invoices_is_not_on_public_pages(): void
    {
        foreach ([route('home'), route('contact'), route('legal.terms'), route('legal.privacy')] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Sample Seller')->assertDontSee(self::SELLER_GSTIN)->assertDontSee('Company Road')->assertDontSee('Brand Street');
        }
    }

    public function test_numbers_start_above_whmcs_and_staff_can_change_them(): void
    {
        $user = User::factory()->billedIn('27')->create();
        $old = $this->invoice($user);
        $old->forceFill(['legacy_whmcs_invoice_id' => 133818, 'number' => '133818', 'status' => 'paid'])->save();
        $this->assertSame('200001', InvoiceNumber::preview());

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee('value="200001"', false);
        $this->put(route('admin.settings.invoice-number'), ['invoice_number' => '133818'])->assertSessionHasErrors('invoice_number', null, 'invoiceNumber');
        $this->put(route('admin.settings.invoice-number'), ['invoice_number' => '500100'])->assertSessionHasNoErrors();
        $first = $this->pay($this->invoice($user));
        $this->assertSame('500100', $first->number);
        $user->update(['gstin' => self::CLIENT_GSTIN]);
        $this->assertSame('500101', $this->pay($this->invoice($user))->number);
        $this->assertSame('500102', InvoiceNumber::preview()); // one series for both kinds

        $this->put(route('admin.invoices.number', $first), ['number' => '500101'])->assertSessionHasErrors('number', null, 'number');
        $this->put(route('admin.invoices.number', $first), ['number' => '500050'])->assertSessionHasNoErrors();
        $this->assertSame('500050', $first->fresh()->number);
        $this->assertTrue(AuditLog::where('action', 'invoice.number_changed')->exists());
        $this->put(route('admin.invoices.number', $old), ['number' => '9'])->assertNotFound(); // a WHMCS invoice keeps its number
        $this->actingAs($user)->put(route('admin.invoices.number', $first), ['number' => '1'])->assertNotFound();
    }

    public function test_staff_make_an_invoice_mark_it_paid_and_print_it(): void
    {
        foreach ([null => 'AmbitionHost', self::CLIENT_GSTIN => 'Sample Seller Private Limited'] as $gstin => $seller) {
            $client = User::factory()->billedIn('27', $gstin ?: null)->create();
            $admin = User::factory()->create(['role' => 'admin']);
            $this->actingAs($admin)->post(route('admin.invoices.store'), ['user_id' => $client->id, 'currency' => 'INR', 'due_at' => now()->addDays(3)->format('Y-m-d'),
                'lines' => [['description' => 'Website setup', 'amount' => 2000]]])->assertSessionHasNoErrors()->assertRedirect();
            $invoice = Invoice::latest('id')->first();
            $unpaid = $this->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee('invoice-ribbon is-unpaid', false)->assertSee('Mark paid')
                ->assertSee('data-print', false)->assertSee('Download PDF')->assertSee($seller)->assertSee('₹2360.00 INR');
            $this->assertStringContainsString('(UNPAID) Tj', $this->get(route('admin.invoices.pdf', $invoice))->assertOk()->getContent());

            $this->post(route('admin.invoices.paid', $invoice), ['method' => 'upi', 'reference' => 'UTR-55'.$invoice->id])->assertSessionHasNoErrors();
            $paid = $this->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee('invoice-ribbon is-paid', false)->assertDontSee('Mark paid')
                ->assertSee('Invoice #'.$invoice->fresh()->number)->assertSee('UTR-55'.$invoice->id)->assertSee('data-print', false)->assertSee('18.00% GST');
            $pdf = $this->get(route('admin.invoices.pdf', $invoice))->assertOk()->getContent();
            $this->assertStringContainsString('(PAID) Tj', $pdf);
            $this->assertStringContainsString('UTR-55'.$invoice->id, $pdf);
            if ($dir = getenv('DUMP_DIR')) {
                file_put_contents($dir.'/adm-unpaid.html', $unpaid->getContent());
                file_put_contents($dir.'/adm-paid.html', $paid->getContent());
                file_put_contents($dir.'/adm-paid.pdf', $pdf);
            }
        }
    }

    public function test_the_setup_command_saves_the_seller_details(): void
    {
        $this->artisan('invoice:setup', ['--gstin' => 'WRONG'])->assertFailed();
        $this->artisan('invoice:setup', ['--gst-name' => 'Other Seller LLP', '--gst-address' => 'Line one | Line two', '--gstin' => '29AAPFU0939F1ZR', '--address' => 'Brand lane'])->assertSuccessful();
        $this->assertSame(['Other Seller LLP', "Line one\nLine two", '29', 'Brand lane'],
            [config('ambition.legal_name'), config('ambition.address'), config('billing.seller_state'), config('ambition.invoice_address')]);
    }

    /** On MariaDB "insert ignore" takes a shared lock first: two payments at once blocked each other and one got an error page. */
    public function test_taking_a_number_locks_its_row_for_writing_from_the_start(): void
    {
        DB::enableQueryLog();
        $number = DB::transaction(fn () => \App\Support\OrderNumber::take());
        $inserts = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_starts_with($q, 'insert') && str_contains($q, 'site_settings')));

        $this->assertNotSame('', $number);
        $this->assertCount(1, $inserts);
        $this->assertMatchesRegularExpression('/on (conflict|duplicate key)/', $inserts[0]);
        $this->assertStringNotContainsString('ignore', $inserts[0]);
    }

    /** Between midnight and 5:30 in India the page said "Paid 30 Dec" above an invoice dated 31 December. */
    public function test_the_page_and_the_invoice_show_the_same_indian_date_just_after_midnight(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-30 19:00:00', 'UTC')); // 31 December, 00:30 in India
        $user = User::factory()->billedIn()->create();
        $this->withPlanInCart($user);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $invoice = Invoice::where('user_id', $user->id)->sole();
        $this->post(route('invoices.test.complete', $invoice), ['outcome' => 'success']);

        $this->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertSee('December 31st, 2026')->assertSee('31 Dec 2026')->assertDontSee('30 Dec 2026');
        $this->get(route('dashboard'))->assertOk()->assertSee('Thursday, 31 December 2026');
    }
}
