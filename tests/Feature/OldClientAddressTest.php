<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Tests\Feature\Billing\BillingTestCase;

/** Bookmarks and links in old WHMCS mails (/user/...) lead to the matching page (QA 2026-12-30). */
class OldClientAddressTest extends BillingTestCase
{
    public function test_old_client_pages_redirect_for_good(): void
    {
        foreach (config('ambition.old_client_pages') as $page => $route) {
            $this->get('/user/'.$page)->assertStatus(301)->assertRedirect(route($route));
        }
        foreach (['index.php?rp=/login' => 'login', 'index.php/password/reset' => 'password.request', 'knowledgebase/12/my-site.html' => 'docs', 'index.php?rp=/announcements/3/News.html' => 'docs',
            'viewticket.php?tid=123456&c=abc' => 'dashboard.tickets', 'clientarea.php?action=other' => 'dashboard'] as $page => $route) {
            $this->get('/user/'.$page)->assertStatus(301)->assertRedirect(route($route));
        }
        foreach (['', 'index.php', 'affiliates.php', 'a/b/c', 'index.php?rp[]=x'] as $page) {
            $this->get('/user/'.$page)->assertStatus(302)->assertRedirect(route('login'));
        }
        $this->actingAs(User::factory()->create())->followingRedirects()->get('/user/affiliates.php')->assertOk()->assertViewIs('dashboard.index');
    }

    public function test_an_old_invoice_link_opens_only_the_own_invoice(): void
    {
        $me = User::factory()->billedIn()->create();
        $other = User::factory()->billedIn()->create();
        $invoice = fn (User $u, int $old) => Invoice::create(['user_id' => $u->id, 'status' => 'unpaid', 'type' => 'tax', 'currency' => 'INR', 'tax_type' => 'intra', 'tax_rate' => 18, 'subtotal' => 100, 'cgst' => 9, 'sgst' => 9, 'igst' => 0,
            'total' => 118, 'place_of_supply' => '27', 'billing' => $u->billingSnapshot(), 'due_at' => today()])->forceFill(['legacy_whmcs_invoice_id' => $old]);
        ($mine = $invoice($me, 5501))->save();
        ($theirs = $invoice($other, 5502))->save();

        $this->get('/user/viewinvoice.php?id=5501')->assertStatus(302)->assertRedirect(route('login'));
        $this->actingAs($me);
        $this->get('/user/viewinvoice.php?id=5501')->assertStatus(302)->assertRedirect(route('dashboard.invoices.show', $mine));
        foreach (['?id=5502', '?id=999999', '?id=x', '?id[]=5501', ''] as $query) { // somebody else's, unknown, rubbish: one answer
            $this->get('/user/viewinvoice.php'.$query)->assertStatus(302)->assertRedirect(route('dashboard.invoices'));
        }
    }
}
