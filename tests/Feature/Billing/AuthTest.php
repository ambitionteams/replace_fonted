<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

class AuthTest extends BillingTestCase
{
    private function details(array $overrides = []): array
    {
        return $overrides + [
            'email' => 'Priya@Example.in', 'password' => 'monsoon2026', 'password_confirmation' => 'monsoon2026',
            'name' => 'Priya Shah', 'company' => 'Shah Textiles', 'phone' => '+91 98200 11111',
            'address_line1' => '22 Ring Road', 'city' => 'Surat', 'country' => 'IN', 'state' => '24', 'postcode' => '395002',
            'gstin' => '', 'terms' => '1',
        ];
    }

    public function test_auth_pages_render_light_and_noindex(): void
    {
        foreach (['register', 'password.request', 'login'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('hero-light', false)->assertSee('<meta name="robots" content="noindex">', false);
        }
        $this->get(route('register'))->assertSee('GSTIN (optional)')->assertSee('Gujarat');
    }

    public function test_registration_validates_indian_billing_details(): void
    {
        $this->post(route('register.store'), $this->details(['postcode' => '12345', 'gstin' => '24ABCDE1234F1Z9', 'terms' => null]))
            ->assertSessionHasErrors(['postcode', 'gstin', 'terms']);
        $this->post(route('register.store'), $this->details(['state' => '']))->assertSessionHasErrors('state');
        $this->assertGuest();
    }

    public function test_registration_creates_the_account_and_returns_to_checkout(): void
    {
        $this->post(route('cart.add'), ['type' => 'plan', 'slug' => 'shared-starter', 'cycle' => 'annually']);
        $this->get(route('checkout'))->assertRedirect(route('login'));

        $this->post(route('register.store'), $this->details(['gstin' => '24aapfu0939f1z1']))->assertRedirect(route('checkout'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['priya@example.in', '24', '24AAPFU0939F1Z1'], [$user->email, $user->state, $user->gstin]);
        $this->assertTrue($user->hasBillingAddress());
        $this->get(route('checkout'))->assertOk()->assertSee('IGST 18%'); // Gujarat buyer, Maharashtra seller
    }

    public function test_international_registration_uses_a_free_text_region(): void
    {
        $this->post(route('register.store'), $this->details(['country' => 'AE', 'state' => '', 'region' => 'Dubai', 'postcode' => '00000', 'gstin' => '27AAPFU0939F1ZV']))
            ->assertRedirect(route('dashboard'));

        $user = User::sole();
        $this->assertSame(['AE', 'Dubai', null], [$user->country, $user->state, $user->gstin]);
    }

    public function test_password_reset_by_email_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'reset@example.in']);

        $this->post(route('password.email'), ['email' => 'nobody@example.in'])->assertSessionHas('status');
        $this->post(route('password.email'), ['email' => 'reset@example.in'])->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user) {
            $this->get(route('password.reset', ['token' => $n->token, 'email' => $user->email]))->assertOk()->assertSee('Choose a new password');
            $this->post(route('password.update'), ['token' => $n->token, 'email' => $user->email, 'password' => 'newpass2026', 'password_confirmation' => 'newpass2026'])
                ->assertRedirect(route('login'));

            return true;
        });
        $this->assertTrue(Hash::check('newpass2026', $user->fresh()->password));
    }
}
