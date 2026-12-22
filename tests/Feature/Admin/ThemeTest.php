<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Brand\BrandService;
use Illuminate\Support\Facades\Route;
use App\Services\Brand\ThemeManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Feature\Billing\BillingTestCase;

class ThemeTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
        app(ThemeManager::class)->refresh();
    }

    protected function tearDown(): void
    {
        foreach (['acme-shop', 'acme-copy', 'custom-starter'] as $slug) {
            File::deleteDirectory(public_path("themes/{$slug}"));
        }
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function manifest(string $slug = 'acme-shop', array $extra = []): string
    {
        return json_encode(['slug' => $slug, 'name' => 'Acme Shop', 'version' => '2.1.0', 'author' => 'Acme'] + $extra);
    }

    public function test_gallery_lists_bundled_themes_for_admins_only(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.themes'))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'billing']))->get(route('admin.themes'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.themes'))->assertOk()
            ->assertSee('Daylight &amp; Cobalt', false)->assertSee('Cloud Pro')
            ->assertSee(route('home', ['preview_theme' => 'cloud-pro']))
            ->assertSee(route('admin.themes.activate', 'cloud-pro'));

        $shot = $this->get(route('admin.themes.screenshot', 'cloud-pro'))->assertOk();
        $this->assertSame('image/svg+xml', $shot->headers->get('Content-Type'));
        $this->assertSame('nosniff', $shot->headers->get('X-Content-Type-Options'));
    }

    public function test_activating_cloud_pro_switches_the_public_site_but_not_prices_cart_or_admin(): void
    {
        $default = $this->get('/')->assertOk();
        $default->assertDontSee('data-theme="cloud-pro"', false);
        $price = app(\App\Services\Pricing\PricingService::class)->cheapestPlan('shared');

        $this->actingAs($this->admin())->post(route('admin.themes.activate', 'cloud-pro'))->assertRedirect(route('admin.themes'));
        $this->assertSame('cloud-pro', app(BrandService::class)->saved()['theme']);
        $this->assertTrue(AuditLog::where('action', 'theme.activated')->exists());

        // A fresh request boots with the new theme.
        app(ThemeManager::class)->boot();
        auth()->logout();
        $this->get('/')->assertOk()->assertSee('data-theme="cloud-pro"', false)
            ->assertSee('hero-light', false)->assertSee(route('cart.add'), false)->assertSee('data-amounts', false);
        $this->get(route('hosting.shared'))->assertOk()->assertSee('data-theme="cloud-pro"', false)->assertSee(route('cart.add'), false);
        $this->assertNotNull($price);

        // Admin always renders with the default theme.
        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-theme="cloud-pro"', false);

        // Cart and checkout still price from PricingService.
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'shared-plus', 'cycle' => 'annually'])->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))->assertOk()->assertSee(app(\App\Services\Pricing\PricingService::class)->plan('shared-plus')['name']);
    }

    public function test_staff_can_preview_a_theme_and_visitors_cannot(): void
    {
        $this->get('/?preview_theme=cloud-pro')->assertOk()->assertDontSee('data-theme="cloud-pro"', false);
        $this->actingAs(User::factory()->create())->get('/?preview_theme=cloud-pro')->assertOk()->assertDontSee('data-theme="cloud-pro"', false);

        $admin = $this->admin();
        $this->actingAs($admin)->get('/?preview_theme=cloud-pro')->assertOk()
            ->assertSee('data-theme="cloud-pro"', false)
            ->assertSee('Previewing <strong>Cloud Pro</strong>', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        // The preview follows the admin around the site until they exit.
        $this->get(route('hosting.vps'))->assertSee('data-theme="cloud-pro"', false);
        $this->get('/?preview_theme=off')->assertDontSee('data-theme="cloud-pro"', false)->assertDontSee('Previewing');
        // Unknown themes are ignored.
        $this->get('/?preview_theme=nope')->assertOk()->assertDontSee('Previewing');
        $this->assertSame(ThemeManager::DEFAULT, app(ThemeManager::class)->active());
    }

    public function test_theme_zip_upload_is_removed_and_a_theme_left_in_storage_never_loads(): void
    {
        // Owner 2026-12-22: no theme upload (Blade is PHP, an uploaded theme could run code on the server).
        $this->assertFalse(Route::has('admin.themes.store'));
        $this->assertFalse(Route::has('admin.themes.starter-kit'));
        $this->assertFalse(Route::has('admin.themes.destroy'));
        $this->assertFileDoesNotExist(app_path('Services/Brand/ThemeInstaller.php'));

        $this->actingAs($this->admin())->get(route('admin.themes'))->assertOk()->assertDontSee('Upload a theme')->assertDontSee('Download starter theme');
        $this->post(route('admin.themes'), ['theme' => UploadedFile::fake()->create('theme.zip', 10, 'application/zip')])->assertStatus(405);

        // A theme folder an older version installed in storage/app/themes is ignored (not listed, previewed or activated).
        $dir = storage_path('app/themes/acme-shop');
        File::ensureDirectoryExists($dir.'/views/pages');
        File::put($dir.'/theme.json', $this->manifest());
        File::put($dir.'/views/pages/status.blade.php', 'ACME-UPLOADED-THEME');
        try {
            app(ThemeManager::class)->refresh();
            $this->assertArrayNotHasKey('acme-shop', app(ThemeManager::class)->all());
            $this->get('/status?preview_theme=acme-shop')->assertOk()->assertDontSee('ACME-UPLOADED-THEME');
            $this->post(route('admin.themes.activate', 'acme-shop'))->assertNotFound();
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_every_public_page_renders_with_cloud_pro(): void
    {
        app(BrandService::class)->set(['theme' => 'cloud-pro']);
        foreach (\App\Http\Controllers\SeoController::publicRoutes() as $name) {
            $response = $this->get(route($name));
            $this->assertSame(200, $response->status(), "{$name} failed under cloud-pro");
        }
        $this->get('/')->assertSee('data-theme="cloud-pro"', false);
    }

    public function test_cli_lists_and_activates_themes(): void
    {
        $this->artisan('theme:use')->expectsOutputToContain('cloud-pro')->assertSuccessful();
        $this->artisan('theme:use', ['slug' => 'missing'])->assertFailed();
        $this->artisan('theme:use', ['slug' => 'cloud-pro'])->assertSuccessful();
        $this->assertSame('cloud-pro', app(ThemeManager::class)->active());
        $this->artisan('theme:use', ['slug' => 'daylight'])->assertSuccessful(); // old name of the default theme
        $this->assertSame(ThemeManager::DEFAULT, app(ThemeManager::class)->active());
    }
}
