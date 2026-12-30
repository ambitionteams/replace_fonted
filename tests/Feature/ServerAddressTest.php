<?php

namespace Tests\Feature;

use App\Http\Controllers\SeoController;
use Tests\TestCase;

/** On the server the document root is the project folder: a folder there with the name of a page takes that page over (/docs, 2026-12-30). */
class ServerAddressTest extends TestCase
{
    public function test_no_project_folder_has_the_name_of_a_public_page(): void
    {
        foreach (SeoController::publicRoutes() as $name) {
            $first = explode('/', trim((string) parse_url(route($name), PHP_URL_PATH), '/'))[0];
            $this->assertFalse($first !== '' && is_dir(base_path($first)), "The folder {$first}/ hides the page {$name}");
        }
    }

    public function test_ai_sign_in_addresses_reach_the_app(): void
    {
        $rules = file_get_contents(base_path('.htaccess'));
        $this->assertStringContainsString('\.well-known/(acme-challenge|pki-validation|cpanel-dcv)/', $rules);
        $this->assertStringNotContainsString('!^/\.well-known/'."\n", $rules);
    }
}
