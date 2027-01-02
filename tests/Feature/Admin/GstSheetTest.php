<?php

namespace Tests\Feature\Admin;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\Reports\GstSheet;
use App\Services\Reports\GstSheetFile;
use App\Support\WhmcsSync;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\BillingTestCase;

/** Owner 2027-01-02: the monthly GST sheet for the accountant. Nothing missing, nothing that does not belong in it. */
class GstSheetTest extends BillingTestCase
{
    use WhmcsSource;

    private Carbon $december;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-02 06:00:00', 'UTC'));
        config(['admin.require_two_factor' => false, 'billing.seller_state' => '10', 'ambition.legal_name' => 'Example Private Limited', 'ambition.gstin' => '10AAPFU0939F1ZU']);
        $this->bootWhmcs();
        DB::connection('whmcs')->table('tblinvoices')->delete();
        $this->december = GstSheet::month('2026-12');
    }

    private function staff(string $slug): User
    {
        $role = StaffRole::where('slug', $slug)->firstOrFail();

        return User::factory()->create(['role' => $role->legacyRole(), 'staff_role_id' => $role->id]);
    }

    /** A paid invoice here; with $whmcs it came from WHMCS and is put there too. $at is the stored time. */
    private function paid(float $value, string $at, ?int $whmcs = null, ?string $id = 'pay_1', array $set = [], array $billing = []): Invoice
    {
        $user = User::factory()->billedIn()->create();
        $tax = array_key_exists('igst', $set) ? $set['igst'] : round($value * 0.18, 2);
        $invoice = new Invoice;
        $invoice->forceFill($set + [
            'user_id' => $user->id, 'number' => (string) ($whmcs ?? 200000 + Invoice::count()), 'status' => 'paid', 'type' => 'tax', 'currency' => 'INR', 'tax_type' => $tax > 0 ? 'inter' : 'none',
            'tax_rate' => $tax > 0 ? 18 : 0, 'subtotal' => $value, 'cgst' => 0, 'sgst' => 0, 'igst' => $tax, 'total' => round($value + $tax, 2),
            'billing' => $billing + ['state' => '27', 'country' => 'IN', 'name' => 'Asha Rao'] + $user->billingSnapshot(), 'due_at' => $at, 'paid_at' => $at, 'legacy_whmcs_invoice_id' => $whmcs,
        ])->save();
        if ($id !== null) {
            $payment = new Payment(['invoice_id' => $invoice->id, 'gateway' => $whmcs ? 'whmcs' : 'razorpay', 'gateway_payment_id' => $whmcs ? "whmcs-{$whmcs}" : $id.$invoice->id,
                'currency' => $invoice->currency, 'amount' => $invoice->total, 'status' => 'captured', 'payload' => $whmcs ? ['whmcs_gateway' => 'razorpay', 'transaction_id' => $id] : []]);
            $payment->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        }
        if ($whmcs) {
            DB::connection('whmcs')->table('tblinvoices')->insert(['id' => $whmcs, 'userid' => 1, 'invoicenum' => '', 'status' => 'Paid', 'date' => $at, 'duedate' => $at, 'datepaid' => $at,
                'subtotal' => $value, 'tax' => $tax, 'tax2' => 0, 'total' => $value + $tax, 'taxrate' => 18, 'taxrate2' => 0]);
        }

        return $invoice;
    }

    public function test_the_sheet_has_exactly_the_gst_payments_of_the_month(): void
    {
        $this->paid(59, '2026-12-01 00:10:00', 133502);                                         // WHMCS clock: 1 December
        $this->paid(749, '2026-12-31 23:50:00', 133900, 'pay_2', [], ['state' => '10', 'name' => 'Bihar Client']); // stays 31 December
        $this->paid(100, '2026-12-31 18:31:00');                                               // ours: 1 January 00:01 in India
        $this->paid(200, '2026-11-30 18:31:00');                                               // ours: 1 December 00:01 in India
        $this->paid(300, '2026-11-30 23:59:00', 133400);                                       // WHMCS: November
        $this->paid(400, '2026-12-05 10:00:00', 133600, 'pay_3', ['igst' => 0]);                // no GST
        $this->paid(500, '2026-12-06 10:00:00', 133601, '');                                    // GST, no transaction ID
        $this->paid(600, '2026-12-07 10:00:00', null, 'pay_4', ['type' => 'mass_pay']);
        $this->paid(700, '2026-12-08 10:00:00', null, 'pay_5', ['status' => 'unpaid', 'paid_at' => null]);

        $gst = app(GstSheet::class);
        $this->assertSame(['200003', '133502', '133601', '133900'], array_column($gst->build($this->december)['rows'], 'bill')); // the owner's sheet has bills without an ID too
        $sheet = $gst->build($this->december, true);
        $this->assertSame(['200003', '133502', '133900'], array_column($sheet['rows'], 'bill'));
        $this->assertSame([1, 2, 3], array_column($sheet['rows'], 'no'));
        $this->assertSame(['2026-12-01', '2026-12-01', '2026-12-31'], array_column($sheet['rows'], 'date'));

        $central = $sheet['rows'][1];
        $this->assertSame(['Central', 'Maharashtra', 59.0, 10.62, 0.0, 0.0, 69.62], [$central['sale'], $central['state'], $central['taxable'], $central['igst'], $central['cgst'], $central['sgst'], $central['total']]);
        $local = $sheet['rows'][2];
        $this->assertSame(['Local', 'Bihar', 0.0, 67.41, 67.41, 883.82], [$local['sale'], $local['state'], $local['igst'], $local['cgst'], $local['sgst'], $local['total']]);
        $this->assertSame(['count' => 3, 'taxable' => 1008.0, 'igst' => 46.62, 'cgst' => 67.41, 'sgst' => 67.41, 'total' => 1189.44], $sheet['totals']['INR']);

        $this->assertSame(['133600' => 'No GST on this invoice', '133601' => 'GST on the invoice, but no transaction ID'], array_column($sheet['out'], 'reason', 'bill'));

        [$rows, $payments, $whmcs] = $gst->checks($this->december, $sheet);
        $this->assertTrue($rows['ok'], implode("\n", $rows['lines']));
        $this->assertCount(1, $payments['lines']); // the open one: money came, the invoice is not paid
        $this->assertStringContainsString('is not fully paid yet', $payments['lines'][0]);
        $this->assertTrue($whmcs['ok'], implode("\n", $whmcs['lines']));
    }

    public function test_the_checks_find_what_is_wrong(): void
    {
        $this->paid(100, '2026-12-10 10:00:00', 133700, 'p', ['igst' => 15]);           // not 18%
        $this->paid(100, '2026-12-11 10:00:00', 133701, 'p', ['total' => 68]);           // 50 by credit, payment equals what was left
        $this->paid(100, '2026-12-12 10:00:00', 133702, 'p', [], ['state' => null, 'country' => 'IN']);
        $this->paid(100, '2026-12-13 10:00:00', 133703, 'p', ['currency' => 'USD']);
        $this->paid(100, '2026-12-14 10:00:00', 133704);
        $w = DB::connection('whmcs')->table('tblinvoices');
        $this->paid(100, '2026-12-21 10:00:00', 133706);
        (clone $w)->where('id', 133706)->update(['status' => 'Cancelled']);
        (clone $w)->where('id', 133704)->update(['tax' => 20]);
        (clone $w)->insert(['id' => 133705, 'userid' => 1, 'status' => 'Paid', 'datepaid' => '2026-12-20 10:00:00', 'subtotal' => 10, 'tax' => 1.8, 'total' => 11.8]);
        User::query()->update(['state' => null]);

        $gst = app(GstSheet::class);
        $sheet = $gst->build($this->december);
        [$rows, , $whmcs] = $gst->checks($this->december, $sheet);
        $text = implode("\n", $rows['lines']);
        $this->assertFalse($rows['ok']);
        $this->assertStringContainsString('Bill 133700: GST 15.00 is not 18% of 100.00.', $text);
        $this->assertStringContainsString('Bill 133701: 50.00 of it was paid with WHMCS credit.', $text);
        $this->assertStringContainsString('Bill 133702: no Indian state', $text);
        $this->assertStringContainsString('Bill 133703: paid in USD', $text);
        $this->assertSame(118.0, $sheet['rows'][1]['total']); // the bill, not what was left to pay
        $this->assertSame(['USD', 'INR'], array_reverse(array_keys($sheet['totals'])));
        $this->assertFalse($whmcs['ok']);
        $this->assertCount(3, $whmcs['lines']);
        $this->assertStringContainsString('133706: paid here on 21 Dec 2026, but in WHMCS it is now cancelled', $whmcs['lines'][2]);
        $this->assertStringContainsString('133704: WHMCS says value 100.00 + GST 20.00', $whmcs['lines'][0]);
        $this->assertStringContainsString('133705: paid in WHMCS on 20 Dec 2026, but not imported here', $whmcs['lines'][1]);

        DB::connection('whmcs')->getSchemaBuilder()->drop('tblinvoices');
        $this->assertNull($gst->checks($this->december, $sheet)[2]['ok']); // unreadable is never "all right"
        WhmcsSync::close(true);
        $this->assertNull($gst->checks($this->december, $sheet)[2]['ok']);
    }

    public function test_page_download_client_code_and_who_may_see_them(): void
    {
        $this->paid(59, '2026-12-01 09:00:00', 133502, 'p', [], ['name' => '=cmd|<b>"Ünï" & Co'."\x0B", 'gstin' => '27AAPFU0939F1ZV']);
        $this->paid(749, '2026-12-02 09:00:00', 133503, 'p', [], ['state' => '10']);
        foreach (['sales', 'support'] as $role) {
            $this->actingAs($this->staff($role))->get(route('admin.reports.gst'))->assertForbidden();
            $this->get(route('admin.reports.gst.download', ['month' => '2026-12']))->assertForbidden();
        }
        $this->actingAs(User::factory()->create())->get(route('admin.reports.gst'))->assertNotFound();

        $this->actingAs($this->staff('billing'));
        $this->put(route('admin.reports.gst.code'), ['client_code' => '<x>'])->assertSessionHasErrors('client_code');
        $this->put(route('admin.reports.gst.code'), ['client_code' => '12345'])->assertSessionHasNoErrors();
        $this->get(route('admin.reports.gst'))->assertOk() // last month by itself
            ->assertSee('GST COMPUTATION Dec 2026 [EXAMPLE PVT. LTD.]')->assertSee('133502')->assertSee('69.62 INR')->assertSee('value="12345"', false);
        $this->get(route('admin.reports.gst', ['month' => '2027-02']))->assertOk()->assertSee('Dec 2026');
        $this->get(route('admin.reports.gst.download', ['month' => '2027-02']))->assertNotFound();
        $this->get(route('admin.reports.gst.download', ['month' => ['x']]))->assertNotFound();

        $response = $this->get(route('admin.reports.gst.download', ['month' => '2026-12']))->assertOk();
        $this->assertStringContainsString('GST COMPUTATION Dec 2026 [EXAMPLE PVT. LTD.].xlsx', (string) $response->headers->get('Content-Disposition'));
        $path = tempnam(sys_get_temp_dir(), 'gst');
        file_put_contents($path, $response->streamedContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path, \ZipArchive::CHECKCONS));
        foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml'] as $part) {
            $this->assertNotFalse(simplexml_load_string((string) $zip->getFromName($part)), $part);
        }
        $xml = simplexml_load_string((string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($path);
        $cells = [];
        foreach ($xml->sheetData->row as $row) {
            foreach ($row->c as $c) {
                $cells[(string) $c['r']] = isset($c->is) ? (string) $c->is->t : (string) $c->v;
            }
        }
        $this->assertSame(['EXAMPLE PRIVATE LIMITED', '10AAPFU0939F1ZU', 'FY- 2026-27', '12345', 'SALE-Dec-2026'], [$cells['B2'], $cells['B3'], $cells['A4'], $cells['B5'], $cells['E5']]);
        $this->assertSame(GstSheetFile::HEADS, array_map(fn ($c) => $cells[$c.'7'], range('A', 'N')));
        $this->assertSame(['1', 'Sale', '46357', '133502', 'Maharashtra', '=cmd|<b>"Ünï" & Co', '27AAPFU0939F1ZV', '0.18', 'Central', '59', '10.62', '0', '0', '69.62'], array_map(fn ($c) => $cells[$c.'8'], range('A', 'N')));
        $this->assertSame('Local', $cells['I9']);
        $this->assertArrayNotHasKey('A10', $cells);

        $this->artisan('gst:check', ['month' => '2026-12', '--list' => true])->expectsOutputToContain('2 bills, INR')->assertSuccessful();
        $this->artisan('gst:check', ['month' => '2026-13'])->assertFailed();
    }

    public function test_financial_year(): void
    {
        $this->assertSame(['2026-27', '2026-27', '2027-28'], array_map(fn ($m) => GstSheetFile::year(Carbon::parse($m)), ['2026-04-01', '2027-03-01', '2027-04-01']));
    }
}
