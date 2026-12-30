<?php

namespace Tests\Feature\Mcp;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\McpToken;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Mcp\ClientTools;
use App\Support\Mcp;
use Tests\Feature\Billing\BillingTestCase;

/**
 * MCP actions (owner 2026-12-18): changes for the client's own account only; Make payments / Change account details only
 * when ticked on connecting; auth codes, delete, cancel and passwords never; the admin can make every app read only.
 * Plus the public MCP pages (landing + one guide per AI app).
 */
class McpActionsTest extends BillingTestCase
{
    private function client(): User
    {
        return User::factory()->billedIn('29')->create(['city' => 'Mysuru', 'postcode' => '570001', 'role' => 'client']);
    }

    private function tokenFor(User $user, array $scopes = []): string
    {
        $plain = McpToken::newSecret();
        $user->mcpTokens()->create(['name' => 'Claude', 'token_hash' => McpToken::hash($plain), 'scopes' => $scopes]);

        return $plain;
    }

    private function rpc(string $token, string $method, array $params = [])
    {
        $this->flushHeaders();

        return $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        return $this->rpc($token, 'tools/call', ['name' => $name, 'arguments' => $args])->assertOk()->json('result');
    }

    private function names(string $token): array
    {
        return array_column($this->rpc($token, 'tools/list')->json('result.tools'), 'name');
    }

    private function domainFor(User $user, string $name): Domain
    {
        return Domain::create(['user_id' => $user->id, 'name' => $name, 'tld' => 'com', 'status' => 'active', 'currency' => 'INR',
            'recurring_amount' => 899, 'registered_at' => now()->subYear(), 'expires_at' => now()->addMonths(2)]);
    }

    public function test_tools_follow_the_ticked_rights_and_the_admin_actions_switch(): void
    {
        Mcp::set(true);
        $user = $this->client();
        $plain = $this->tokenFor($user);
        $full = $this->tokenFor($user, ['payments', 'details']);

        $names = $this->names($plain);
        $this->assertContains('update_nameservers', $names);
        $this->assertContains('add_dns_record', $names);
        $this->assertNotContains('pay_invoice_with_wallet', $names);
        $this->assertNotContains('update_billing_details', $names);
        $this->assertContains('pay_invoice_with_wallet', $this->names($full));
        $this->assertContains('update_billing_details', $this->names($full));

        // Never: auth codes, delete, cancel, passwords.
        foreach (ClientTools::definitions() as $tool) {
            $this->assertDoesNotMatchRegularExpression('/epp|auth_?code|delete|remove|cancel|password|terminate/i', $tool['name']);
            $this->assertArrayNotHasKey('level', $tool);
        }

        // The admin "Allow actions" switch off = read only, even for a connection with every right.
        Mcp::setActions(false);
        $names = $this->names($full);
        $this->assertContains('list_domains', $names);
        $this->assertNotContains('update_nameservers', $names);
        $this->assertNotContains('pay_invoice_with_wallet', $names);
        $this->assertTrue($this->tool($full, 'open_ticket', ['department' => 'support', 'subject' => 'Hi', 'message' => 'Hello'])['isError']);
        $this->assertSame(0, Ticket::count());
        $this->assertFalse($this->tool($full, 'get_account')['structuredContent']['this_connection_can']['make_changes']);
    }

    public function test_actions_never_reach_another_clients_records(): void
    {
        Mcp::set(true);
        $me = $this->client();
        $other = $this->client();
        $token = $this->tokenFor($me, ['payments', 'details']);
        $theirDomain = $this->domainFor($other, 'theirs.com');
        $theirTicket = Ticket::create(['user_id' => $other->id, 'number' => 'T-9', 'department' => 'support', 'subject' => 'Private', 'status' => 'open']);

        foreach ([
            ['update_nameservers', ['domain_id' => $theirDomain->id, 'nameservers' => ['ns1.evil.example', 'ns2.evil.example']]],
            ['add_dns_record', ['domain_id' => $theirDomain->id, 'type' => 'A', 'name' => 'www', 'content' => '203.0.113.9']],
            ['renew_domain', ['domain_id' => $theirDomain->id, 'years' => 1]],
            ['reply_ticket', ['ticket_id' => $theirTicket->id, 'message' => 'Injected']],
        ] as [$tool, $args]) {
            $result = $this->tool($token, $tool, $args);
            $this->assertTrue($result['isError'], $tool);
            $this->assertStringNotContainsString('theirs', json_encode($result));
        }
        $this->assertNull($theirDomain->fresh()->nameservers);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, $theirTicket->messages()->count());
    }

    public function test_renew_then_pay_from_the_wallet_only_with_the_payments_right_and_a_confirm(): void
    {
        Mcp::set(true);
        $user = $this->client();
        $user->forceFill(['wallet_balance' => 50000, 'wallet_currency' => 'INR'])->save();
        $domain = $this->domainFor($user, 'mine.com');
        $plain = $this->tokenFor($user);
        $payer = $this->tokenFor($user, ['payments']);

        $renew = $this->tool($plain, 'renew_domain', ['domain_id' => $domain->id, 'years' => 2]);
        $this->assertFalse($renew['isError'], json_encode($renew));
        $invoiceId = $renew['structuredContent']['invoice']['id'];
        $this->assertSame('unpaid', Invoice::find($invoiceId)->status);

        // No payments right: the tool is hidden and refused.
        $this->assertTrue($this->tool($plain, 'pay_invoice_with_wallet', ['invoice_id' => $invoiceId, 'confirm' => true])['isError']);
        // Payments right but no explicit confirm.
        $this->assertTrue($this->tool($payer, 'pay_invoice_with_wallet', ['invoice_id' => $invoiceId])['isError']);
        $this->assertSame('unpaid', Invoice::find($invoiceId)->status);

        $paid = $this->tool($payer, 'pay_invoice_with_wallet', ['invoice_id' => $invoiceId, 'confirm' => true]);
        $this->assertFalse($paid['isError'], json_encode($paid));
        $invoice = Invoice::find($invoiceId);
        $this->assertSame('paid', $invoice->status);
        $this->assertEqualsWithDelta(50000 - (float) $invoice->total, (float) $user->fresh()->wallet_balance, 0.01);
        $this->assertTrue($this->tool($payer, 'pay_invoice_with_wallet', ['invoice_id' => $invoiceId, 'confirm' => true])['isError']); // already paid

        $log = AuditLog::where('action', 'mcp.pay_invoice_with_wallet')->sole();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('Claude', $log->meta['app']);
        $this->assertTrue(AuditLog::where('action', 'mcp.renew_domain')->exists());
    }

    public function test_billing_details_change_only_with_the_details_right_and_never_the_email(): void
    {
        Mcp::set(true);
        $user = $this->client();
        $email = $user->email;
        $this->assertTrue($this->tool($this->tokenFor($user), 'update_billing_details', ['city' => 'Pune'])['isError']);

        $token = $this->tokenFor($user, ['details']);
        $this->assertTrue($this->tool($token, 'update_billing_details', ['postcode' => 'abc'])['isError']); // same rules as the account page
        $result = $this->tool($token, 'update_billing_details', ['city' => 'Hassan', 'email' => 'thief@example.com']);
        $this->assertFalse($result['isError'], json_encode($result));
        $this->assertSame('Hassan', $user->fresh()->city);
        $this->assertSame($email, $user->fresh()->email);
    }

    public function test_tickets_can_be_opened_and_answered(): void
    {
        Mcp::set(true);
        $user = $this->client();
        $token = $this->tokenFor($user);

        $open = $this->tool($token, 'open_ticket', ['department' => 'support', 'subject' => 'Email not sending', 'message' => 'Since this morning.']);
        $this->assertFalse($open['isError'], json_encode($open));
        $ticket = $user->tickets()->sole();
        $this->assertSame('Email not sending', $ticket->subject);
        $this->assertFalse($this->tool($token, 'reply_ticket', ['ticket_id' => $ticket->id, 'message' => 'Still broken.'])['isError']);
        $this->assertSame(2, $ticket->messages()->count());
        $this->assertTrue($this->tool($token, 'open_ticket', ['department' => 'nope', 'subject' => 'x', 'message' => 'y'])['isError']);
    }

    public function test_oauth_consent_offers_the_two_rights_and_keeps_what_was_ticked(): void
    {
        Mcp::set(true);
        $app = $this->postJson('/mcp/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => ['https://chatgpt.com/connector_platform_oauth_redirect']])->assertCreated()->json();
        $verifier = str_repeat('a', 60);
        $query = ['response_type' => 'code', 'client_id' => $app['client_id'], 'redirect_uri' => $app['redirect_uris'][0],
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'state' => 's'];
        $user = $this->client();

        $this->flushHeaders();
        $this->actingAs($user)->get('/mcp/oauth/authorize?'.http_build_query($query))->assertOk()
            ->assertSee('Make payments')->assertSee('Change account details')->assertSee('Never allowed for AI apps')->assertSee('Auth (EPP) code');
        $location = $this->post(route('mcp.oauth.decide'), ['decision' => 'allow', 'scopes' => ['payments', 'admin']])->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $back);
        $tokens = $this->post('/mcp/oauth/token', ['grant_type' => 'authorization_code', 'code' => $back['code'], 'client_id' => $app['client_id'],
            'redirect_uri' => $query['redirect_uri'], 'code_verifier' => $verifier])->assertOk()->json();

        $this->assertSame('account payments', $tokens['scope']);
        $this->assertSame(['payments'], $user->mcpTokens()->sole()->scopes);
        $names = $this->names($tokens['access_token']);
        $this->assertContains('pay_invoice_with_wallet', $names);
        $this->assertNotContains('update_billing_details', $names);
        $this->actingAs($user)->get(route('dashboard.mcp'))->assertOk()->assertSee('Make payments');
    }

    public function test_personal_token_rights_are_ticked_on_the_ai_assistants_page(): void
    {
        Mcp::set(true);
        $user = $this->client();
        $this->actingAs($user)->get(route('dashboard.mcp'))->assertOk()->assertSee('Also allow (optional)');
        $this->post(route('dashboard.mcp.store'), ['name' => 'Cursor', 'expires' => '30', 'scopes' => ['details']])->assertOk();
        $this->assertSame(['details'], $user->mcpTokens()->sole()->scopes);
        $this->post(route('dashboard.mcp.store'), ['name' => 'Bad', 'expires' => '30', 'scopes' => ['everything']])->assertSessionHasErrors('scopes.0');
    }

    public function test_admin_can_make_every_ai_app_read_only(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee('Allow actions (changes and payments)');
        $this->put(route('admin.settings.mcp'), ['mcp_enabled' => '1', 'mcp_actions' => '0'])->assertSessionHas('status');
        $this->assertTrue(Mcp::enabled());
        $this->assertFalse(Mcp::actionsEnabled());
        $this->put(route('admin.settings.mcp'), ['mcp_enabled' => '1'])->assertSessionHas('status'); // older form: actions untouched
        $this->assertFalse(Mcp::actionsEnabled());
        $this->put(route('admin.settings.mcp'), ['mcp_enabled' => '1', 'mcp_actions' => '1']);
        $this->assertTrue(Mcp::actionsEnabled());
    }

    public function test_public_mcp_pages_guides_and_seo(): void
    {
        $endpoint = url('/mcp');
        $this->get(route('mcp.page'))->assertOk()
            ->assertSee(config('ambition.brand').' MCP server')->assertSee($endpoint)->assertSee('Never allowed for AI apps')
            ->assertSee('"@type":"FAQPage"', false)->assertSee('<meta name="keywords"', false)
            ->assertDontSee('GST');
        foreach (array_keys(config('mcp_guides.guides')) as $slug) {
            $this->get(route('mcp.guide.'.$slug))->assertOk()->assertSee('"@type":"HowTo"', false)->assertSee($endpoint)
                ->assertDontSee(':brand')->assertDontSee(':endpoint')->assertDontSee('GST');
            $this->get(route('sitemap'))->assertSee(route('mcp.guide.'.$slug), false);
        }
        $this->get(route('mcp.guide.chatgpt'))->assertSee('Developer mode');
        $this->get(route('mcp.guide.claude'))->assertSee('Add custom connector');
        $this->get('/')->assertSee(route('mcp.page'), false);

        // Opening the server address in a browser shows the page; AI apps still get 405 on GET.
        $this->get('/mcp', ['Accept' => 'text/html,application/xhtml+xml'])->assertRedirect(route('mcp.page'));
        $this->get('/mcp', ['Accept' => 'text/event-stream'])->assertStatus(405);
    }

    /** QA 2026-12-30: without a registrar API the assistant is told "saved", not "updated", and staff get a task. */
    public function test_nameservers_are_not_called_updated_without_a_registrar_api(): void
    {
        Mcp::set(true);
        config(['registrars.clients_can_change_nameservers' => true]);
        $user = $this->client();
        $domain = $this->domainFor($user, 'mcp-names.com');
        $text = json_encode($this->tool($this->tokenFor($user), 'update_nameservers', ['domain_id' => $domain->id, 'nameservers' => ['ns1.one.example', 'ns2.one.example']]));
        $this->assertStringContainsString('Nameservers saved. They reach the registry within a few hours', $text);
        $this->assertStringNotContainsString('Nameservers updated', $text);
        $this->assertStringContainsString('ns1.one.example, ns2.one.example', $domain->fresh()->manual_task);
    }
}
