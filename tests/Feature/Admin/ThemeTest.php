<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Brand\BrandService;
use App\Services\Brand\ThemeInstaller;
use App\Services\Brand\ThemeManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Feature\Billing\BillingTestCase;
use ZipArchive;

class ThemeTest extends BillingTestCase
{
    private string $installRoot;

    /** A valid 1x1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->installRoot = storage_path('framework/testing/themes-'.Str::random(8));
        config(['admin.themes_path' => $this->installRoot, 'admin.require_two_factor' => false]);
        app(ThemeManager::class)->refresh();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->installRoot);
        foreach (['acme-shop', 'acme-copy', 'custom-starter'] as $slug) {
            File::deleteDirectory(public_path("themes/{$slug}"));
        }
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    /** Builds a theme ZIP from path => contents and returns it as an upload. */
    private function zip(array $files, string $wrapper = ''): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'theme').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($wrapper.$name, $contents);
        }
        $zip->close();

        return new UploadedFile($path, 'theme.zip', 'application/zip', null, true);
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

    public function test_a_valid_zip_installs_inactive_previews_activates_and_deletes(): void
    {
        $admin = $this->admin();
        $upload = $this->zip([
            'theme.json' => $this->manifest(extra: ['screenshot' => 'shot.png', 'description' => 'Shop look']),
            'shot.png' => base64_decode(self::PNG),
            'README.md' => '# Acme',
            'views/pages/status.blade.php' => '@extends(\'layouts.app\', [\'title\' => \'Status\'])'."\n".'@section(\'content\')<p class="acme">Acme status for {{ config(\'ambition.brand\') }}</p>@endsection',
            'views/components/page-hero.blade.php' => "@props(['title', 'intro' => null, 'aside' => null])\n@php \$words = array_filter(explode(' ', \$title), fn (\$w) => \$w !== ''); @endphp\n<section class=\"hero-light\"><h1>{{ \$title }}</h1><p>{{ count(\$words) }} words · {{ \\Illuminate\\Support\\Str::upper(config('ambition.brand')) }}</p>{{ \$slot }}</section>",
            'assets/acme.css' => '.acme { color: #2563eb; }',
        ], 'acme-shop/');

        $this->actingAs($admin)->post(route('admin.themes.store'), ['theme' => $upload])
            ->assertRedirect(route('admin.themes'))->assertSessionHas('status');
        $this->assertFileExists($this->installRoot.'/acme-shop/views/pages/status.blade.php');
        $this->assertFileExists(public_path('themes/acme-shop/acme.css'));
        $this->assertSame(ThemeManager::DEFAULT, app(ThemeManager::class)->active(), 'installed themes start inactive');

        $this->get(route('admin.themes'))->assertSee('Acme Shop')->assertSee('Version 2.1.0');
        $this->get(route('admin.themes.screenshot', 'acme-shop'))->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->get(route('status').'?preview_theme=acme-shop')->assertOk()
            ->assertSee('Acme status for AmbitionHost')->assertSee('themes/acme-shop/acme.css', false);

        // Same slug again needs "Replace"; with it, the theme is upgraded.
        $again = fn () => $this->zip(['theme.json' => $this->manifest(), 'views/pages/status.blade.php' => '<p>v2</p>']);
        $this->post(route('admin.themes.store'), ['theme' => $again()])->assertSessionHas('theme_errors');
        $this->post(route('admin.themes.store'), ['theme' => $again(), 'replace' => '1'])->assertSessionHas('status');

        $this->post(route('admin.themes.activate', 'acme-shop'))->assertRedirect();
        $this->delete(route('admin.themes.destroy', 'acme-shop'))->assertStatus(422);
        $this->post(route('admin.themes.activate', 'default'));
        $this->delete(route('admin.themes.destroy', 'acme-shop'))->assertRedirect(route('admin.themes'))->assertSessionHasNoErrors();
        $this->assertDirectoryDoesNotExist($this->installRoot.'/acme-shop');
        $this->assertDirectoryDoesNotExist(public_path('themes/acme-shop'));
        $this->delete(route('admin.themes.destroy', 'cloud-pro'))->assertSessionHasErrors('theme');
        $this->assertDirectoryExists(resource_path('themes/cloud-pro'));
    }

    public function test_unsafe_zips_are_refused_and_nothing_is_installed(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // 25 uploads in a row
        $admin = $this->admin();
        $cases = [
            'php tag' => ['views/home.blade.php' => '<?php echo 1; ?>'],
            'shell in echo' => ['views/home.blade.php' => '{{ shell_exec("id") }}'],
            'system in directive' => ['views/home.blade.php' => '@if(system("id")) x @endif'],
            'exec in @php' => ['views/home.blade.php' => '@php exec("id"); @endphp'],
            'bound prop' => ['views/home.blade.php' => '<x-price :plan="file_get_contents(\'/etc/passwd\')" />'],
            'string callable' => ['views/home.blade.php' => '{{ collect(["id"])->map("sys"."tem") }}'],
            'array_map callable' => ['views/home.blade.php' => '{{ implode(",", array_map("sys"."tem", ["id"])) }}'],
            'variable call' => ['views/home.blade.php' => '{{ $f("id") }}'],
            'model' => ['views/home.blade.php' => '{{ \App\Models\User::first()->email }}'],
            'facade' => ['views/home.blade.php' => '{{ DB::table("users")->count() }}'],
            'env' => ['views/home.blade.php' => '{{ env("APP_KEY") }}'],
            'superglobal' => ['views/home.blade.php' => '{{ $_SERVER["HOME"] }}'],
            'inject' => ['views/home.blade.php' => '@inject("db", "db")'],
            'other service' => ['views/home.blade.php' => '{{ app("encrypter")->getKey() }}'],
            'admin override' => ['views/admin/dashboard.blade.php' => '<p>hi</p>'],
            'invoice override' => ['views/invoices/document.blade.php' => '<p>hi</p>'],
            'js file' => ['assets/app.js' => 'alert(1)'],
            'svg upload' => ['assets/logo.svg' => '<svg onload="alert(1)"/>'],
            'php file' => ['helpers.php' => '<?php'],
            'traversal' => ['../evil.blade.php' => 'x'],
            'css script' => ['assets/a.css' => 'a{background:url(javascript:alert(1))}'],
            'remote import' => ['assets/a.css' => '@import url("https://evil.test/x.css");'],
            'fake image' => ['shot.png' => '<?php system($_GET["c"]); ?>'],
            'syntax error' => ['views/home.blade.php' => '@if( ( @endif'],
        ];

        foreach ($cases as $case => $files) {
            $response = $this->actingAs($admin)->post(route('admin.themes.store'), ['theme' => $this->zip(['theme.json' => $this->manifest()] + $files)]);
            $this->assertNotEmpty(session('theme_errors'), "{$case} was accepted");
            $this->assertDirectoryDoesNotExist($this->installRoot.'/acme-shop', "{$case} was installed");
        }

        foreach ([
            'no manifest' => ['views/home.blade.php' => '<p>x</p>'],
            'bad slug' => ['theme.json' => $this->manifest('Bad Slug!')],
            'built-in slug' => ['theme.json' => $this->manifest('cloud-pro')],
        ] as $case => $files) {
            $this->post(route('admin.themes.store'), ['theme' => $this->zip($files)])->assertSessionHas('theme_errors');
        }

        $this->post(route('admin.themes.store'), ['theme' => UploadedFile::fake()->create('theme.zip', 6000, 'application/zip')])
            ->assertSessionHasErrors('theme');
        $this->assertTrue(AuditLog::where('action', 'theme.rejected')->exists());
    }

    public function test_bundled_themes_and_core_components_pass_the_upload_validator(): void
    {
        $installer = app(ThemeInstaller::class);
        $views = array_merge(
            File::allFiles(resource_path('themes/cloud-pro/views')),
            array_map(fn ($p) => new \SplFileInfo(resource_path("views/{$p}")), [
                'components/plan-card.blade.php', 'components/page-hero.blade.php', 'components/home/hero.blade.php',
                'components/domain-search.blade.php', 'home.blade.php',
            ]),
        );
        foreach ($views as $file) {
            $this->assertSame([], $installer->checkBlade(file_get_contents($file->getPathname())), $file->getPathname());
        }

        // A copy of Cloud Pro under a new slug installs as an upload.
        $files = ['theme.json' => $this->manifest('acme-copy')];
        foreach (File::allFiles(resource_path('themes/cloud-pro/views')) as $file) {
            $files['views/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }
        $this->actingAs($this->admin())->post(route('admin.themes.store'), ['theme' => $this->zip($files)])->assertSessionHas('status');
        $this->get('/?preview_theme=acme-copy')->assertOk()->assertSee('data-theme="cloud-pro"', false);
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

    public function test_admin_can_download_starter_theme_kit_and_it_passes_installer(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.themes.starter-kit'))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'billing']))->get(route('admin.themes.starter-kit'))->assertForbidden();

        $response = $this->actingAs($this->admin())->get(route('admin.themes.starter-kit'));
        $response->assertOk();
        $file = $response->getFile();
        $this->assertNotFalse($file);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file->getPathname()) === true);
        $this->assertNotFalse($zip->locateName('custom-starter/theme.json'));
        $this->assertNotFalse($zip->locateName('custom-starter/README.md'));
        $this->assertNotFalse($zip->locateName('custom-starter/views/components/home/hero.blade.php'));
        $zip->close();

        $slug = app(ThemeInstaller::class)->install($file->getPathname());
        $this->assertSame('custom-starter', $slug);
        $this->get('/?preview_theme=custom-starter')->assertOk()->assertSee('data-theme="cloud-pro"', false);
        @unlink($file->getPathname());
    }
}
