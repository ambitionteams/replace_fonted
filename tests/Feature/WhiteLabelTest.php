<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Brand\BrandService;
use App\Services\Brand\ThemeManager;
use App\Services\Support\TicketService;
use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Brand settings in site_settings re-skin the whole site, invoices and mail; geo picks the first-visit currency. */
class WhiteLabelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PricingSeeder::class);
    }

    public function test_brand_settings_update_pages_invoices_and_mail(): void
    {
        app(BrandService::class)->set([
            'brand_name' => 'NimbusCloud',
            'tagline' => 'Hosting that never sleeps.',
            'legal_name' => 'Nimbus Cloud Private Limited',
            'address' => '12 MG Road, Bengaluru 560001',
            'gstin' => '29AAPFU0939F1ZS',
            'support_email' => 'help@nimbus.example',
        ]);

        $this->assertSame('29', config('billing.seller_state'));
        $this->assertSame('NimbusCloud', config('mail.from.name'));

        foreach (['/', route('about'), route('hosting.cloud'), route('domains.transfer')] as $url) {
            $this->get($url)->assertOk()->assertSee('NimbusCloud')->assertDontSee('AmbitionHost');
        }
        $this->get('/')->assertSee('Hosting that never sleeps.')->assertSee('help@nimbus.example');

        // GST invoice carries the new legal name, address and GSTIN.
        $user = User::factory()->billedIn('29', '29AAPFU0939F1ZS')->create();
        $invoice = app(BillingService::class)->placeOrder($user, $this->cartLines($user), 'INR');
        $this->actingAs($user)->get(route('dashboard.invoices.show', $invoice))->assertOk()
            ->assertSee('Nimbus Cloud Private Limited')->assertSee('12 MG Road, Bengaluru 560001')->assertSee('29AAPFU0939F1ZS');

        // Mail.
        config(['mail.default' => 'array']);
        app(TicketService::class)->open($user, 'support', 'Hello', 'Hi there');
        $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame('NimbusCloud', $sent->getFrom()[0]->getName());

        // Clearing a field returns to the default.
        app(BrandService::class)->set(['brand_name' => '']);
        $this->get('/')->assertSee('AmbitionHost');
        $this->assertSame(1, SiteSetting::where('key', 'brand_name')->count());
    }

    public function test_a_theme_folder_overrides_views_without_touching_the_backend(): void
    {
        $dir = resource_path('themes/testtheme');
        File::ensureDirectoryExists("$dir/views/pages");
        File::put("$dir/theme.json", json_encode(['name' => 'Test theme']));
        File::put("$dir/views/pages/status.blade.php", '<p>Themed status page for {{ config(\'ambition.brand\') }}</p>');

        try {
            app(ThemeManager::class)->refresh();
            $this->assertArrayHasKey('testtheme', app(ThemeManager::class)->available());
            app(BrandService::class)->set(['theme' => 'testtheme']);
            app(ThemeManager::class)->boot();
            $this->get(route('status'))->assertOk()->assertSee('Themed status page for AmbitionHost');
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_first_visit_currency_follows_the_visitor_country(): void
    {
        $this->withHeader('CF-IPCountry', 'US')->get('/')->assertOk();
        $this->assertSame('USD', session('currency'));

        $this->flushSession();
        $this->withHeader('CF-IPCountry', 'IN')->get('/')->assertOk();
        $this->assertSame('INR', session('currency'));

        // A manual choice (switcher cookie) always wins over geo.
        $this->flushSession();
        $this->withHeader('CF-IPCountry', 'US')->withUnencryptedCookie('ah_currency', 'INR')->get('/')->assertOk();
        $this->assertSame('INR', session('currency'));

        // Unknown country (Cloudflare XX) keeps the default.
        $this->flushSession();
        $this->withHeaders(['CF-IPCountry' => 'XX'])->get('/')->assertOk();
        $this->assertSame('INR', session('currency'));
    }

    private function cartLines(User $user): array
    {
        $this->actingAs($user)->post(route('cart.add'), ['type' => 'plan', 'slug' => 'shared-plus', 'cycle' => 'annually']);

        return app(\App\Services\Cart\Cart::class)->lines('INR');
    }
}
