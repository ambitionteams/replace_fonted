<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Two refund cases only (owner 2026-12-28): new customers 7 days, existing customers 30 days, on Shared and Cloud hosting. */
class RefundPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_tells_the_same_refund_rules(): void
    {
        foreach (['legal.refund', 'legal.terms'] as $page) {
            $this->get(route($page))->assertOk()->assertSeeInOrder(['New customers', '7 days', 'Existing customers', '30 days', 'does not contact you', 'If there is no issue from our end, a refund request is not accepted', 'only to yearly plans']);
        }
        foreach (['home', 'hosting.shared', 'hosting.unlimited', 'hosting.cloud', 'hosting.wordpress', 'hosting.vps', 'hosting.agency', 'legal.refund', 'legal.terms', 'contact', 'about', 'offers'] as $page) {
            $html = $this->get(route($page))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/money.?back|30.day guarantee|cost less per month/i', $html, $page);
        }
        $this->get(route('legal.refund'))->assertSee('strictly non-refundable once active')->assertSee('Once a domain is active');
        // The refund line stands only under plans that can be refunded.
        $this->get(route('hosting.cloud'))->assertSee('7-day refund for new customers');
        $this->get(route('hosting.vps'))->assertDontSee('7-day refund for new customers');
        $this->get(route('hosting.agency'))->assertDontSee('7-day refund for new customers');
    }
}
