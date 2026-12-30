<?php

namespace Tests\Feature\Mcp;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\McpToken;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Mcp;
use Tests\Feature\Billing\BillingTestCase;

/** Client MCP (owner 2026-12-18): switch, tokens, one client's data only, no secrets, OAuth with PKCE. */
class McpTest extends BillingTestCase
{
    private function client(): User
    {
        return User::factory()->billedIn('29')->create(['role' => 'client']);
    }

    private function tokenFor(User $user, array $extra = []): string
    {
        $plain = McpToken::newSecret();
        $user->mcpTokens()->create(['name' => 'Test', 'token_hash' => McpToken::hash($plain)] + $extra);

        return $plain;
    }

    private function rpc(?string $token, string $method, array $params = [], array $headers = [])
    {
        $this->flushHeaders();

        return $this->withHeaders(($token ? ['Authorization' => 'Bearer '.$token] : []) + $headers)
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
    }

    private function tool(string $token, string $name, array $args = [])
    {
        return $this->rpc($token, 'tools/call', ['name' => $name, 'arguments' => $args])->assertOk()->json('result');
    }

    public function test_switch_off_refuses_everything_and_tokens_are_needed(): void
    {
        $user = $this->client();
        $token = $this->tokenFor($user);

        $this->rpc($token, 'tools/list')->assertStatus(503); // default off
        Mcp::set(true);
        $this->rpc(null, 'tools/list')->assertStatus(401)->assertHeader('WWW-Authenticate');
        $this->rpc('ahmcp_wrong_token_value_123456789', 'tools/list')->assertStatus(401);
        $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/mcp')->assertStatus(405);
        $this->flushHeaders();
        $this->postJson('/mcp?token='.$token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertStatus(401); // never from the URL
        $this->rpc($token, 'tools/list', [], ['Origin' => 'https://evil.example'])->assertStatus(403);

        $this->rpc($token, 'initialize', ['protocolVersion' => '2025-06-18'])->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18');
        $names = array_column($this->rpc($token, 'tools/list')->json('result.tools'), 'name');
        $this->assertContains('list_domains', $names);
        $this->rpc($token, 'nope')->assertJsonPath('error.code', -32601);
        $this->call('POST', '/mcp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], '{bad json')->assertStatus(400);
    }

    public function test_a_client_sees_only_their_own_records_and_no_secrets(): void
    {
        Mcp::set(true);
        $me = $this->client();
        $other = $this->client();
        $token = $this->tokenFor($me);
        $mine = Service::create(['user_id' => $me->id, 'plan_slug' => 'shared-starter', 'group' => 'shared', 'cycle' => 'annually', 'domain' => 'mine.com',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999, 'password' => 'PanelSecret99']);
        $theirs = Service::create(['user_id' => $other->id, 'plan_slug' => 'shared-starter', 'group' => 'shared', 'cycle' => 'annually', 'domain' => 'theirs.com',
            'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 999]);
        $myDomain = Domain::create(['user_id' => $me->id, 'name' => 'mine.com', 'tld' => 'com', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 899, 'epp_code' => 'EPPSECRET1']);
        $theirDomain = Domain::create(['user_id' => $other->id, 'name' => 'theirs.com', 'tld' => 'com', 'status' => 'active', 'currency' => 'INR', 'recurring_amount' => 899]);
        $ticket = Ticket::create(['user_id' => $me->id, 'number' => 'T-1', 'department' => 'support', 'subject' => 'VPS login details', 'status' => 'answered']);
        $ticket->messages()->create(['user_id' => $me->id, 'is_staff' => true, 'author_name' => 'Team', 'body' => "Your server is ready.\nIP: 10.0.0.5\nRoot password: Sup3rS3cret!\nRegards"]);
        $theirTicket = Ticket::create(['user_id' => $other->id, 'number' => 'T-2', 'department' => 'support', 'subject' => 'Private', 'status' => 'open']);

        $services = $this->tool($token, 'list_services')['structuredContent']['services'];
        $this->assertSame([$mine->id], array_column($services, 'id'));
        $this->assertSame(['mine.com'], array_column($this->tool($token, 'list_domains')['structuredContent']['domains'], 'name'));

        foreach ([['get_service', $theirs->id], ['get_domain', $theirDomain->id], ['get_ticket', $theirTicket->id]] as [$tool, $id]) {
            $result = $this->tool($token, $tool, ['id' => $id]);
            $this->assertTrue($result['isError'], $tool);
            $this->assertStringNotContainsString('theirs', json_encode($result));
        }

        $all = json_encode([$this->tool($token, 'get_service', ['id' => $mine->id]), $this->tool($token, 'get_domain', ['id' => $myDomain->id]),
            $this->tool($token, 'get_account'), $this->tool($token, 'get_ticket', ['id' => $ticket->id])]);
        foreach (['PanelSecret99', 'EPPSECRET1', 'Sup3rS3cret!', (string) $me->support_pin, 'two_factor'] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
        $this->assertStringContainsString('10.0.0.5', $all);
        $this->assertTrue($this->tool($token, 'get_service', ['id' => 'abc'])['isError']);
    }

    public function test_staff_revoked_and_expired_tokens_are_refused(): void
    {
        Mcp::set(true);
        $staff = User::factory()->create(['role' => 'admin']);
        $this->rpc($this->tokenFor($staff), 'ping')->assertStatus(401);
        $user = $this->client();
        $this->rpc($this->tokenFor($user, ['expires_at' => now()->subMinute()]), 'ping')->assertStatus(401);
        $this->rpc($this->tokenFor($user, ['revoked_at' => now()]), 'ping')->assertStatus(401);
        $this->rpc($this->tokenFor($user, ['expires_at' => now()->addDay()]), 'ping')->assertOk();
    }

    public function test_personal_tokens_are_shown_once_and_only_the_owner_can_disconnect(): void
    {
        Mcp::set(true);
        $user = $this->client();
        $response = $this->actingAs($user)->post(route('dashboard.mcp.store'), ['name' => 'Laptop', 'expires' => '90'])->assertOk()->assertSee('shown only once');
        preg_match('/ahmcp_[A-Za-z0-9]{48}/', $response->getContent(), $m);
        $this->assertNotEmpty($m);
        $this->assertStringNotContainsString($m[0], json_encode(session()->all()));
        $token = $user->mcpTokens()->first();
        $this->assertSame(McpToken::hash($m[0]), $token->token_hash);
        $this->assertTrue(AuditLog::where('action', 'mcp.token_created')->exists());
        $this->assertStringNotContainsString($m[0], AuditLog::pluck('meta')->toJson());
        $this->get(route('dashboard.mcp'))->assertOk()->assertSee('Laptop')->assertDontSee($m[0]);

        $this->actingAs($this->client())->delete(route('dashboard.mcp.destroy', $token))->assertNotFound();
        $this->assertNull($token->fresh()->revoked_at);
        $this->actingAs($user)->delete(route('dashboard.mcp.destroy', $token))->assertRedirect(route('dashboard.mcp'));
        $this->rpc($m[0], 'ping')->assertStatus(401);
    }

    public function test_oauth_sign_in_with_pkce_and_rotating_refresh_tokens(): void
    {
        Mcp::set(true);
        $this->getJson('/.well-known/oauth-protected-resource')->assertOk()->assertJsonPath('resource', url('/mcp'));
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJsonPath('code_challenge_methods_supported', ['S256']);

        $this->postJson('/mcp/oauth/register', ['redirect_uris' => ['http://evil.example/cb']])->assertStatus(400);
        $this->postJson('/mcp/oauth/register', ['redirect_uris' => ['javascript:alert(1)']])->assertStatus(400);
        $app = $this->postJson('/mcp/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertCreated()->json();

        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $query = ['response_type' => 'code', 'client_id' => $app['client_id'], 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 'xyz', 'resource' => url('/mcp')];

        $this->flushHeaders();
        $this->get('/mcp/oauth/authorize?'.http_build_query($query))->assertRedirect(route('login'));
        $user = $this->client();
        $this->actingAs($user)->get('/mcp/oauth/authorize?'.http_build_query(['redirect_uri' => 'https://evil.example/cb'] + $query))->assertOk()->assertSee('not valid');
        $this->get('/mcp/oauth/authorize?'.http_build_query(['code_challenge_method' => 'plain'] + $query))->assertRedirectContains('error=invalid_request');

        $this->get('/mcp/oauth/authorize?'.http_build_query($query))->assertOk()->assertSee('Connect Claude?')->assertSee('claude.ai');
        // A forged redirect posted back is ignored: only the request saved in the session counts.
        $location = $this->post(route('mcp.oauth.decide'), ['decision' => 'allow', 'redirect_uri' => 'https://evil.example/cb'])->headers->get('Location');
        $this->assertStringStartsWith('https://claude.ai/api/mcp/auth_callback?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $back);
        $this->assertSame('xyz', $back['state']);

        $exchange = ['grant_type' => 'authorization_code', 'code' => $back['code'], 'client_id' => $app['client_id'], 'redirect_uri' => $query['redirect_uri']];
        $this->post('/mcp/oauth/token', $exchange + ['code_verifier' => str_repeat('w', 50)])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $tokens = $this->post('/mcp/oauth/token', $exchange + ['code_verifier' => $verifier])->assertOk()->json();
        $this->post('/mcp/oauth/token', $exchange + ['code_verifier' => $verifier])->assertStatus(400); // one use only

        $this->rpc($tokens['access_token'], 'ping')->assertOk();
        $new = $this->post('/mcp/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $app['client_id']])->assertOk()->json();
        $this->post('/mcp/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $app['client_id']])->assertStatus(400);
        $this->rpc($tokens['access_token'], 'ping')->assertStatus(401);
        $this->rpc($new['access_token'], 'ping')->assertOk();
        $this->actingAs($user)->get(route('dashboard.mcp'))->assertSee('Signed-in app');
    }

    public function test_admin_switch_and_disconnect_all(): void
    {
        config(['admin.require_two_factor' => false]);
        $admin = User::factory()->create(['role' => 'admin']);
        $user = $this->client();
        $token = $this->tokenFor($user);

        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee('AI assistants (MCP) for clients');
        $this->put(route('admin.settings.mcp'), ['mcp_enabled' => '1'])->assertSessionHas('status');
        $this->assertTrue(Mcp::enabled());
        $this->rpc($token, 'ping')->assertOk();
        $this->actingAs($admin)->put(route('admin.settings.mcp'), ['mcp_enabled' => '0']);
        $this->rpc($token, 'ping')->assertStatus(503);
        $this->actingAs($admin)->put(route('admin.settings.mcp'), ['mcp_enabled' => '1']);
        $this->actingAs($admin)->post(route('admin.settings.mcp.revoke'))->assertSessionHas('status');
        $this->rpc($token, 'ping')->assertStatus(401);

        $this->actingAs($this->client())->put(route('admin.settings.mcp'), ['mcp_enabled' => '0'])->assertNotFound();
    }

    /** QA 2026-12-30: a long code sample scrolls inside its box; without a minmax(0) column it made the page wider than a phone. */
    public function test_guide_steps_cannot_be_wider_than_the_page(): void
    {
        foreach (['cursor', 'vs-code'] as $slug) {
            $this->assertMatchesRegularExpression('~<ol class="[^"]*grid-cols-\[minmax\(0,1fr\)\][^"]*" role="list">\s*<li id="step-1"~', $this->get(route('mcp.guide.'.$slug))->assertOk()->getContent());
        }
    }
}
