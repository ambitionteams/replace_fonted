<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One refund rule (owner 2026-12-29): new customers, issue reported within 30 days and not resolved in 72 hours, on Shared and Cloud hosting. */
class RefundPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_tells_the_same_refund_rules(): void
    {
        foreach (['legal.refund', 'legal.terms'] as $page) {
            $this->get(route($page))->assertOk()->assertSeeInOrder(['ew customer', 'within 30 days of your first purchase', 'within 72 hours of receiving your report', 'If there is no issue from our end, a refund request is not accepted', 'only to yearly plans', 'Once the free domain is taken, the hosting plan is not refundable']);
        }
        foreach (['home', 'hosting.shared', 'hosting.unlimited', 'hosting.cloud', 'hosting.wordpress', 'hosting.vps', 'hosting.agency', 'legal.refund', 'legal.terms', 'contact', 'about', 'offers'] as $page) {
            $html = $this->get(route($page))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/money.?back|30.day guarantee|cost less per month|existing customers|7.day refund|new customers: 7/i', $html, $page);
        }
        $this->get(route('legal.refund'))->assertSee('30-Day Refund Policy for New Customers')->assertSee('This policy applies only to new customers and covers issues reported within the initial 30-day period.')->assertSee('strictly non-refundable once active')->assertSee('Once a domain is active');
        foreach (['ambition.home_faq', 'docs'] as $copy) {
            $this->assertStringContainsString('If you have taken the free domain of your yearly plan, the hosting is not refundable.', json_encode(config($copy)), $copy);
        }
        // The refund line stands only under plans that can be refunded.
        $this->get(route('hosting.cloud'))->assertSee('30-day refund for new customers');
        $this->get(route('hosting.vps'))->assertDontSee('30-day refund for new customers');
        $this->get(route('hosting.agency'))->assertDontSee('30-day refund for new customers');
    }
}
