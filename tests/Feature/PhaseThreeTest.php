<?php

namespace Tests\Feature;

use App\Mail\InquiryReceived;
use App\Models\Inquiry;
use App\Services\Cart\Cart;
use Database\Seeders\PricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PhaseThreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PricingSeeder::class);
    }

    public function test_dedicated_product_pages_render_their_signature_sections(): void
    {
        $this->get('/hosting/shared')->assertOk()->assertSee('Built on the stack serious hosts use')->assertSee('Free migration in three steps');
        $this->get('/hosting/wordpress')->assertOk()->assertSee('LiteSpeed Cache, preconfigured')->assertSee('Staging with one-click push');
        $this->get('/hosting/vps')->assertOk()->assertSee('data-vps-picker', false)->assertSee('VPS specifications')->assertSee('data-server-filter', false)->assertSee('Fully Managed VPS')->assertSee('Titan (India)');
        $this->get('/hosting/reseller')->assertOk()->assertSee('data-reseller-calc', false)->assertSee('White-label everything');
        $this->get('/email')->assertOk()->assertSee('data-mail-calc', false)->assertSee('_dmarc');
        $this->get('/ssl')->assertOk()->assertSee('Which certificate do you need?')->assertSee('Extended Validation SSL');
    }

    public function test_old_urls_redirect_permanently(): void
    {
        $this->get('/shared-hosting')->assertStatus(301)->assertRedirect(route('hosting.shared'));
        $this->get('/cloud-hosting')->assertStatus(301)->assertRedirect(route('hosting.cloud'));
        $this->get('/business-email')->assertStatus(301)->assertRedirect(route('email'));
    }

    public function test_domain_transfer_requires_epp_and_stores_it_encrypted(): void
    {
        $this->get(route('domains.transfer'))->assertOk()->assertSee('EPP / authorisation code');

        $this->from(route('domains.transfer'))
            ->post(route('cart.add'), ['type' => 'domain', 'action' => 'transfer', 'domain' => 'mybrand.in'])
            ->assertRedirect(route('domains.transfer'))
            ->assertSessionHasErrors('epp_code');

        $this->post(route('cart.add'), ['type' => 'domain', 'action' => 'transfer', 'domain' => 'mybrand.in', 'epp_code' => 'Ab3#xYz9!'])
            ->assertRedirect(route('cart.index'));

        $raw = session('cart.items');
        $id = array_key_first($raw);
        $this->assertNotSame('Ab3#xYz9!', $raw[$id]['epp']);                 // encrypted at rest
        $this->assertSame('Ab3#xYz9!', app(Cart::class)->eppCode($id));

        $this->get(route('cart.index'))->assertSee('mybrand.in')->assertSee('Transfer, EPP code received')->assertSee('₹679')->assertDontSee('Ab3#xYz9!');
    }

    public function test_contact_form_validates_stores_and_notifies(): void
    {
        Mail::fake();

        $this->from(route('contact'))->post(route('contact.store'), ['department' => 'sales', 'email' => 'not-an-email', 'gstin' => 'BAD'])
            ->assertRedirect(route('contact'))
            ->assertSessionHasErrors(['name', 'email', 'subject', 'message', 'gstin']);

        $this->post(route('contact.store'), [
            'department' => 'sales', 'name' => 'Priya Sharma', 'email' => 'priya@example.in', 'phone' => '+91 98765 43210',
            'gstin' => '27abcde1234f1z5', 'subject' => 'Moving 12 sites', 'message' => 'We want to move 12 WordPress sites from another host.',
        ])->assertRedirect(route('contact'))->assertSessionHas('inquiry_sent', 'Priya');

        $inquiry = Inquiry::sole();
        $this->assertSame('27ABCDE1234F1Z5', $inquiry->gstin);
        Mail::assertSent(InquiryReceived::class, fn ($m) => $m->inquiry->is($inquiry) && $m->hasReplyTo('priya@example.in'));

        $this->get(route('contact'))->assertSee('Thanks, Priya.')->assertSee('#'.$inquiry->id);
    }

    public function test_contact_honeypot_drops_bots_silently(): void
    {
        Mail::fake();
        $this->post(route('contact.store'), ['website' => 'http://spam.example', 'name' => 'Bot'])->assertRedirect(route('contact'));
        $this->assertSame(0, Inquiry::count());
        Mail::assertNothingSent();
    }

    public function test_sitemap_lists_public_pages_only(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();

        foreach (['/', '/hosting/shared', '/hosting/vps', '/ai-hosting', '/email', '/ssl', '/domains', '/domains/transfer', '/contact', '/privacy'] as $path) {
            $this->assertStringContainsString('<loc>'.url($path).'</loc>', $xml, $path);
        }
        foreach (['/cart', '/login', '/dashboard', '/domains/check', '/shared-hosting'] as $path) {
            $this->assertStringNotContainsString('<loc>'.url($path).'</loc>', $xml, $path);
        }
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_robots_points_to_sitemap(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('sitemap'), false);
    }

    public function test_seo_meta_and_structured_data(): void
    {
        $html = $this->get('/hosting/shared')->assertOk()->getContent();

        $this->assertStringContainsString('<link rel="canonical" href="'.url('/hosting/shared').'">', $html);
        $this->assertStringContainsString('property="og:image" content="'.asset('images/og-default.png').'"', $html);
        $this->assertStringContainsString('name="twitter:card" content="summary_large_image"', $html);

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $types = array_map(fn ($j) => json_decode($j, true)['@type'] ?? null, $m[1]);
        $this->assertContains('Organization', $types);
        $this->assertContains('Product', $types);
        $this->assertContains('FAQPage', $types);

        $product = collect($m[1])->map(fn ($j) => json_decode($j, true))->firstWhere('@type', 'Product');
        $this->assertSame('INR', $product['offers']['priceCurrency']);
        $this->assertEquals(59, $product['offers']['lowPrice']);   // from PricingService, never hardcoded

        $this->get(route('cart.index'))->assertSee('<meta name="robots" content="noindex">', false);
    }
}
