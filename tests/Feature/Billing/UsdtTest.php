<?php

namespace Tests\Feature\Billing;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\SiteSetting;
use App\Models\UsdtPayment;
use App\Models\UsdtTransfer;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Brand\BrandService;
use App\Services\Payments\GatewayManager;
use App\Services\Usdt\UsdtAddress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** USDT: the exact amount on the public chain credits the wallet or the invoice; a public transaction ID alone never does. */
class UsdtTest extends BillingTestCase
{
    private const TRON = 'TNaRAoLUyYEV2uF7GUrzSjRQTU8v5ZJ5VR';

    private const BSC = '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed';

    /** What the faked chains answer. */
    private array $tron = [];

    private array $logs = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['enabled' => '1', 'trc20' => self::TRON, 'bep20' => self::BSC, 'min' => '5'] as $k => $v) {
            SiteSetting::updateOrCreate(['key' => "pg_usdt_{$k}"], ['value' => $v]);
        }
        app(BrandService::class)->flush();
        config(['usdt.networks.bep20.rpc' => ['https://bsc.test'], 'admin.require_two_factor' => false]);
        Http::fake([
            'api.trongrid.io/*' => fn () => Http::response(['success' => true, 'data' => $this->tron, 'meta' => []]),
            'bsc.test*' => fn (Request $r) => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => match ($r['method']) {
                'eth_blockNumber' => '0x1000',
                'eth_getLogs' => $this->logs,
                'eth_getTransactionReceipt' => ($mine = array_values(array_filter($this->logs, fn ($l) => $l['transactionHash'] === $r['params'][0]))) ? ['status' => '0x1', 'blockNumber' => '0xf00', 'logs' => $mine] : null,
            }]),
        ]);
    }

    private function client(): User
    {
        return User::factory()->billedIn('27')->create();
    }

    private function sendTron(string $amount, string $hash, array $over = []): string
    {
        $hash = str_pad($hash, 64, '0');
        $this->tron[] = array_replace_recursive(['transaction_id' => $hash, 'type' => 'Transfer', 'from' => 'TJtEySoVuAkk3xwXghLgrUFVKSMq9JkE18', 'to' => self::TRON,
            'value' => str_replace('.', '', $amount), 'block_timestamp' => now()->addMinute()->getTimestampMs(),
            'token_info' => ['address' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t', 'decimals' => 6, 'symbol' => 'USDT']], $over);

        return $hash;
    }

    private function request(User $client, string $network = 'trc20', float $amount = 25): UsdtPayment
    {
        $this->actingAs($client)->post(route('dashboard.usdt.store'), ['network' => $network, 'amount' => $amount])->assertSessionHasNoErrors()->assertRedirect();

        return UsdtPayment::latest('id')->first();
    }

    public function test_the_exact_amount_on_tron_is_added_to_the_wallet_once(): void
    {
        $client = $this->client();
        $this->actingAs($client)->get(route('dashboard.wallet'))->assertOk()->assertSee('USDT TRC20')->assertSee('USDT BEP20')->assertSee('Message sales on WhatsApp');
        $this->post(route('dashboard.usdt.store'), ['network' => 'trc20', 'amount' => 2])->assertSessionHasErrors('amount');

        $payment = $this->request($client);
        $this->assertGreaterThan(25, (float) $payment->amount);
        $this->assertSame('INR', $payment->credit_currency);
        $this->get(route('dashboard.usdt.show', $payment))->assertOk()->assertSee($payment->amountText())->assertSee(self::TRON)->assertSee('<svg', false);
        $this->actingAs($this->client())->get(route('dashboard.usdt.show', $payment))->assertNotFound();

        // A fake token, another amount and an old transfer of the same amount credit nothing.
        $this->sendTron($payment->amount, 'a1', ['token_info' => ['address' => 'TFakeFakeFakeFakeFakeFakeFakeFake11']]);
        $this->sendTron('25.000000', 'a2');
        $this->sendTron($payment->amount, 'a3', ['block_timestamp' => now()->subHour()->getTimestampMs()]);
        $this->artisan('usdt:check')->assertSuccessful();
        $this->assertSame('waiting', $payment->refresh()->status);
        $this->assertSame(0.0, (float) $client->refresh()->wallet_balance);

        $hash = $this->sendTron($payment->amount, 'a4');
        Cache::flush();
        $this->actingAs($client)->getJson(route('dashboard.usdt.status', $payment))->assertExactJson(['status' => 'confirmed']);
        $this->artisan('usdt:check');
        $this->assertEquals((float) $payment->credit_amount, (float) $client->refresh()->wallet_balance);
        $line = WalletTransaction::sole();
        $this->assertSame(['topup', 'usdt', $hash, 'INR'], [$line->source, $line->method, $line->reference, $line->currency]);
        $this->get(route('dashboard.usdt.show', $payment))->assertOk()->assertSee('Payment confirmed')->assertSee($hash);
    }

    public function test_one_usdt_is_enough_unless_the_admin_says_otherwise(): void
    {
        SiteSetting::where('key', 'pg_usdt_min')->delete();
        app(\App\Services\Brand\BrandService::class)->flush();
        $this->actingAs($client = $this->client())->post(route('dashboard.usdt.store'), ['network' => 'bep20', 'amount' => '0.99'])->assertSessionHasErrors('amount');
        $this->post(route('dashboard.usdt.store'), ['network' => 'bep20', 'amount' => '1'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(1.0, (float) UsdtPayment::where('user_id', $client->id)->sole()->amount, 0.01);
    }

    public function test_the_payment_page_guides_the_client_and_offers_help(): void
    {
        config(['ambition.contact.whatsapp' => '910000000001']);
        $payment = $this->request($client = $this->client());
        $this->get(route('dashboard.usdt.show', $payment))->assertOk()->assertSee('data-usdt-left', false)->assertSee('I have sent the payment')
            ->assertSee('Waiting for your payment')->assertSee('Your payment is not finished')->assertSee('screenshot of the payment')
            ->assertSee('wa.me/910000000001', false)->assertSee(rawurlencode("USDT-{$payment->id}"), false);
        $this->get(route('dashboard.tickets.create', ['usdt' => $payment->id]))->assertOk()->assertSee('USDT payment not added')->assertSee("USDT-{$payment->id}");
        $this->actingAs($this->client())->get(route('dashboard.tickets.create', ['usdt' => $payment->id]))->assertOk()->assertDontSee('USDT payment not added');
        $payment->update(['status' => 'expired']);
        $this->actingAs($client)->get(route('dashboard.usdt.show', $payment))->assertOk()->assertDontSee('id="usdt-wait"', false)->assertSee('Money sent, but not added?');
    }

    /** Owner 2027-01-01: USDT only adds wallet funds; checkout and invoices never offer or accept it. */
    public function test_usdt_is_only_in_the_wallet(): void
    {
        $this->withPlanInCart($this->client());
        $this->get(route('checkout'))->assertOk()->assertDontSee('USDT');
        $order = ['terms' => '1', 'plan_domain' => $this->planDomains()];
        $this->post(route('checkout.store'), $order + ['gateway' => 'usdt'])->assertSessionHasErrors('gateway');
        $this->assertSame(0, Invoice::count());
        $this->post(route('checkout.store'), $order + ['gateway' => 'test']);
        $invoice = Invoice::sole();
        $this->assertSame('unpaid', $invoice->status);
        $this->get(route('dashboard.invoices.show', $invoice))->assertOk()->assertDontSee('USDT');
        $this->post(route('invoices.pay', $invoice), ['gateway' => 'usdt'])->assertSessionHasErrors('gateway');
        $this->get(route('dashboard.wallet'))->assertOk()->assertSee('USDT TRC20')->assertSee('USDT BEP20');
        $this->assertSame(0, UsdtPayment::count());
    }

    /** An open request for an invoice from before 2027-01-01: the money may still be on its way. */
    private function olderInvoiceRequest(User $client, string $network): array
    {
        $this->withPlanInCart($client);
        $this->post(route('checkout.store'), ['gateway' => 'test', 'terms' => '1', 'plan_domain' => $this->planDomains()]);
        $invoice = Invoice::sole();
        $payment = $this->request($client, $network);
        $payment->forceFill(['invoice_id' => $invoice->id, 'credit_amount' => $invoice->balance(), 'credit_currency' => $invoice->currency])->save();

        return [$invoice, $payment];
    }

    public function test_bep20_money_for_an_older_invoice_request_still_pays_it(): void
    {
        [$invoice, $payment] = $this->olderInvoiceRequest($client = $this->client(), 'bep20');

        $hash = '0x'.str_repeat('ab', 32);
        $wei = str_replace('.', '', $payment->amount).str_repeat('0', 12);
        $this->logs = [[
            'address' => '0x55d398326f99059ff775485246999027b3197955', 'transactionHash' => $hash, 'logIndex' => '0x5', 'blockNumber' => '0xf00',
            'blockTimestamp' => '0x'.dechex(now()->addMinute()->timestamp), 'data' => '0x'.str_pad((new \phpseclib3\Math\BigInteger($wei))->toHex(), 64, '0', STR_PAD_LEFT),
            'topics' => ['0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef', '0x'.str_repeat('0', 24).str_repeat('1', 40), '0x'.str_repeat('0', 24).strtolower(substr(self::BSC, 2))],
        ]];
        $this->artisan('usdt:check')->assertSuccessful();

        $invoice->refresh();
        $this->assertSame(['paid', 'confirmed'], [$invoice->status, $payment->refresh()->status]);
        $this->assertGreaterThan(0, $invoice->taxTotal());
        $this->assertSame(['USDT', $hash], [$invoice->payments()->where('status', 'captured')->sole()->methodLabel(), $invoice->payments()->where('status', 'captured')->sole()->reference()]);
        $this->assertSame(0.0, (float) $client->refresh()->wallet_balance);
    }

    public function test_another_amount_waits_for_staff_and_a_hash_is_used_once(): void
    {
        $client = $this->client();
        $payment = $this->request($client);
        $this->post(route('dashboard.usdt.claim', $payment), ['tx' => 'nonsense'])->assertSessionHasErrors('tx');
        $this->post(route('dashboard.usdt.claim', $payment), ['tx' => str_repeat('9', 64)])->assertSessionHasErrors('tx');

        $hash = $this->sendTron('24.000000', 'b1');
        $this->post(route('dashboard.usdt.claim', $payment), ['tx' => $hash])->assertSessionHasNoErrors();
        $this->assertSame('review', $payment->refresh()->status);
        $this->assertSame(0.0, (float) $client->refresh()->wallet_balance);

        $this->actingAs(User::factory()->create(['role' => 'staff', 'staff_role_id' => \App\Models\StaffRole::where('slug', 'managed')->value('id')]))->post(route('admin.wallet.usdt.approve', $payment))->assertForbidden();
        $this->actingAs($client)->get(route('admin.wallet.usdt'))->assertNotFound();
        $staff = User::factory()->create(['role' => 'billing']);
        $this->actingAs($staff)->get(route('admin.wallet.usdt'))->assertOk()->assertSee($hash)->assertSee('Add to wallet')->assertDontSee('Received without a request');
        $this->post(route('admin.wallet.usdt.approve', $payment))->assertSessionHas('status');
        $this->assertEqualsWithDelta((float) $payment->credit_amount * 24 / (float) $payment->amount, (float) $client->refresh()->wallet_balance, 0.02);
        $this->assertSame($staff->id, WalletTransaction::sole()->staff_id);

        // Someone else reads the hash on the public chain and claims it.
        $other = $this->client();
        $theirs = $this->request($other);
        $this->post(route('dashboard.usdt.claim', $theirs), ['tx' => $hash])->assertSessionHasErrors('tx');
        $this->assertSame('waiting', $theirs->refresh()->status);
        // Nor can staff add the same payment by hand.
        $this->actingAs($staff)->post(route('admin.clients.wallet', $other), ['action' => 'topup', 'amount' => 24, 'currency' => 'USD', 'method' => 'usdt', 'reference' => $hash])->assertSessionHasErrors('reference');
    }

    public function test_money_for_a_closed_invoice_goes_to_the_wallet_and_a_late_transfer_still_counts(): void
    {
        [$invoice, $payment] = $this->olderInvoiceRequest($client = $this->client(), 'trc20');
        $invoice->update(['status' => 'cancelled']);

        $this->travel(3)->hours();
        $this->sendTron($payment->amount, 'c1');
        $this->artisan('usdt:check');
        $this->assertSame('confirmed', $payment->refresh()->status);
        $this->assertEquals((float) $payment->credit_amount, (float) $client->refresh()->wallet_balance);

        $late = $this->request($client);
        $this->travel(2)->days();
        $this->artisan('usdt:check');
        $this->assertSame(['expired', null], [$late->refresh()->status, $late->open_key]);
        $this->assertSame(1, UsdtTransfer::count());
    }

    public function test_an_admin_saves_checked_addresses_only(): void
    {
        $this->assertTrue(UsdtAddress::valid('trc20', self::TRON) && UsdtAddress::valid('bep20', self::BSC));
        $this->assertFalse(UsdtAddress::valid('trc20', 'TNaRAoLUyYEV2uF7GUrzSjRQTU8v5ZJ5VS') || UsdtAddress::valid('bep20', '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1Beaed'));

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $save = fn (array $d) => $this->put(route('admin.gateways.update', 'usdt'), $d + ['enabled' => '1', 'min' => 10]);
        $save(['trc20' => 'TNaRAoLUyYEV2uF7GUrzSjRQTU8v5ZJ5VS'])->assertSessionHasErrorsIn('usdt', ['trc20']);
        $save(['trc20' => self::TRON, 'bep20' => ''])->assertSessionHasNoErrors();
        $this->assertTrue(AuditLog::where('action', 'settings.usdt_address_changed')->exists());
        $this->get(route('admin.gateways'))->assertOk()->assertSee('USDT (TRC20 / BEP20)');
        $this->post(route('admin.gateways.test', 'usdt'))->assertSessionHas('status');
    }

    public function test_the_setup_command_saves_checked_addresses_and_switches_usdt_on(): void
    {
        SiteSetting::where('key', 'like', 'pg_usdt_%')->delete();
        app(BrandService::class)->flush();
        $this->artisan('usdt:setup', ['addresses' => [self::TRON, '0x5aAeb6053F3E94C9b9A09f33669435E7Ef1Beaed']])->assertFailed();
        $this->assertFalse(app(\App\Services\Usdt\UsdtSettings::class)->enabled());
        $this->artisan('usdt:setup', ['addresses' => [self::TRON, self::BSC]])->assertSuccessful();
        $this->assertTrue(app(\App\Services\Usdt\UsdtSettings::class)->enabled());
        $this->assertSame(['trc20' => self::TRON, 'bep20' => self::BSC], app(\App\Services\Usdt\UsdtSettings::class)->addresses());
    }

    public function test_a_currency_without_a_card_gateway_offers_the_sales_team(): void
    {
        config(['billing.payments.test_mode' => false, 'ambition.contact.sales_whatsapp' => '910000000000']);
        SiteSetting::where('key', 'pg_usdt_enabled')->update(['value' => '0']);
        app(BrandService::class)->flush();
        $this->assertSame(['sales'], array_keys(app(GatewayManager::class)->forCurrency('EUR')));

        $this->withUnencryptedCookie('ah_currency', 'EUR');
        $this->withPlanInCart($this->client());
        $this->get(route('checkout'))->assertOk()->assertSee('Card, through our sales team')->assertDontSee('set up yet');
        // The client contacts the sales team: nothing is ordered and the cart stays.
        $this->get(route('checkout'))->assertSee('Contact sales on WhatsApp')->assertSee('wa.me/910000000000', false);
        $this->post(route('checkout.store'), ['billed_in' => 'EUR', 'gateway' => 'sales', 'terms' => '1', 'plan_domain' => $this->planDomains()])->assertSessionHasErrors('gateway');
        $this->assertSame(0, Invoice::count() + \App\Models\Order::count());
        $this->get(route('cart.index'))->assertOk()->assertSee('Checkout');
    }
}
