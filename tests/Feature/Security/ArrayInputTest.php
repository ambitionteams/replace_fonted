<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Security audit 2026-12-22: a field sent as a list (email[]=x, q[]=x) from DevTools must never give a 500 page.
 * Every page answers "check the form" (redirect / 422) instead.
 */
class ArrayInputTest extends BillingTestCase
{
    private const LIST = ['x', 'y'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.require_two_factor' => false]);
    }

    private function assertNo500($response, string $what): void
    {
        $this->assertLessThan(500, $response->status(), "{$what} gave {$response->status()}");
    }

    public function test_forms_with_list_values_never_give_a_server_error(): void
    {
        $forms = [
            'register.store' => ['name', 'email', 'phone', 'phone_country', 'tax_id', 'password', 'account_type', 'company'],
            'login.store' => ['email', 'password'],
            'password.email' => ['email'],
            'password.update' => ['email', 'code', 'password'],
            'contact.store' => ['name', 'email', 'subject', 'message', 'department'],
            'cart.add' => ['slug', 'cycle', 'domain', 'action', 'years'],
            'cart.promo' => ['code'],
        ];
        foreach ($forms as $route => $fields) {
            foreach ($fields as $field) {
                $data = ['type' => $route === 'cart.add' && in_array($field, ['domain', 'action', 'years'], true) ? 'domain' : 'plan',
                    'name' => 'A', 'email' => 'a@example.in', 'slug' => 'shared-starter', 'domain' => 'myshop.in'];
                $data[$field] = self::LIST;
                $this->assertNo500($this->post(route($route), $data), "{$route} {$field}[]");
            }
        }

        $client = User::factory()->billedIn()->create();
        $this->actingAs($client);
        $clientForms = [
            'checkout.address' => ['name', 'country', 'state', 'region', 'gstin', 'postcode', 'phone', 'city'],
            'dashboard.account.update' => ['name', 'country', 'state', 'gstin', 'postcode', 'phone'],
            'dashboard.account.password' => ['current_password', 'password'],
            'dashboard.transfers.lookup' => ['email'],
        ];
        foreach ($clientForms as $route => $fields) {
            if (! Router::has($route)) {
                continue;
            }
            $method = in_array('PUT', Router::getRoutes()->getByName($route)->methods(), true) ? 'put' : 'post';
            foreach ($fields as $field) {
                $this->assertNo500($this->{$method}(route($route), [$field => self::LIST, 'name' => 'A']), "{$route} {$field}[]");
            }
        }
    }

    public function test_list_pages_with_list_query_values_never_give_a_server_error(): void
    {
        $query = ['q' => self::LIST, 'search' => self::LIST, 'status' => self::LIST, 'sort' => self::LIST, 'filter' => self::LIST,
            'group' => self::LIST, 'type' => self::LIST, 'page' => self::LIST, 'tab' => self::LIST, 'from' => self::LIST, 'to' => self::LIST];
        $pages = fn (string $prefix) => collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('GET', $r->methods(), true) && $r->getName() && ! str_contains($r->uri(), '{')
                && str_starts_with((string) $r->getName(), $prefix) && ! str_contains((string) $r->getName(), 'export'))
            ->map(fn (Route $r) => $r->getName());

        $this->actingAs(User::factory()->billedIn()->create());
        foreach ($pages('dashboard') as $name) {
            $this->assertNo500($this->get(route($name, $query)), $name);
        }

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach ($pages('admin.') as $name) {
            $this->assertNo500($this->get(route($name, $query)), $name);
        }
    }
}
