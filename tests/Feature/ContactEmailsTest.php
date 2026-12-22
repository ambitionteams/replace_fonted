<?php

namespace Tests\Feature;

use App\Models\EmailTemplate;
use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner 2026-12-22: only support@ambitionhost.com and sales@ambitionhost.com, and ambitionhost.in nowhere. */
class ContactEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_show_only_the_two_ambitionhost_com_addresses(): void
    {
        $this->assertSame('support@ambitionhost.com', config('ambition.contact.support_email'));
        $this->assertSame('sales@ambitionhost.com', config('ambition.contact.sales_email'));

        // Every public page (the sitemap list) plus the docs articles.
        $urls = array_map(fn ($name) => route($name), \App\Http\Controllers\SeoController::publicRoutes());
        foreach (array_keys((array) config('docs.articles')) as $slug) {
            $urls[] = url('/docs/'.$slug);
        }
        foreach ($urls as $route) {
            $html = $this->get($route)->assertOk()->getContent();
            $this->assertStringNotContainsStringIgnoringCase('ambitionhost.in', $html, $route);
            $this->assertStringNotContainsStringIgnoringCase('billing@', $html, $route);
        }
    }

    public function test_an_old_in_address_from_the_server_env_or_settings_never_shows(): void
    {
        app(\App\Services\Brand\BrandService::class)->set(['support_email' => 'support@ambitionhost.in', 'sales_email' => 'billing@ambitionhost.com']);

        $this->assertSame('support@ambitionhost.com', config('ambition.contact.support_email'));
        $this->assertSame('sales@ambitionhost.com', config('ambition.contact.sales_email'));
        $this->get(route('contact'))->assertOk()->assertSee('support@ambitionhost.com')->assertSee('sales@ambitionhost.com')->assertDontSee('ambitionhost.in');
    }

    public function test_old_in_addresses_saved_in_the_database_move_to_ambitionhost_com(): void
    {
        SiteSetting::create(['key' => 'support_email', 'value' => 'support@ambitionhost.in']);
        SiteSetting::create(['key' => 'sales_email', 'value' => 'billing@ambitionhost.com']);
        $template = EmailTemplate::create(['slug' => 'x-test', 'name' => 'X', 'category' => 'general', 'subject' => 'Hello from AmbitionHost.in',
            'body' => "Write to billing@ambitionhost.in or support@ambitionhost.in.\nsales@ambitionhost.in", 'is_active' => true]);

        (require database_path('migrations/2026_12_23_000004_move_contact_emails_to_ambitionhost_com.php'))->up();

        $this->assertSame(0, SiteSetting::whereIn('key', ['support_email', 'sales_email'])->count());
        $template->refresh();
        $this->assertSame('Hello from AmbitionHost.com', $template->subject);
        $this->assertSame("Write to support@ambitionhost.com or support@ambitionhost.com.\nsales@ambitionhost.com", $template->body);
    }
}
