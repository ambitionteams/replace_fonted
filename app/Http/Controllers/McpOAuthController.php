<?php

namespace App\Http\Controllers;

use App\Models\McpAuthCode;
use App\Models\McpClient;
use App\Models\McpToken;
use App\Support\Audit;
use App\Support\Mcp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * OAuth 2.1 for the client MCP (owner 2026-12-18), so Claude, ChatGPT and other apps connect with "Sign in" instead of a
 * pasted token: metadata (RFC 9728 + RFC 8414), dynamic client registration (RFC 7591, public clients only), authorization
 * code with PKCE S256 only, rotating refresh tokens. The consent request is kept in the session, so nothing posted back
 * by the browser can change the app, redirect address or PKCE challenge.
 */
class McpOAuthController extends Controller
{
    private const SESSION = 'mcp_oauth_request';

    public function protectedResource(): JsonResponse
    {
        return $this->json([
            'resource' => Mcp::endpoint(),
            'authorization_servers' => [url('/')],
            'bearer_methods_supported' => ['header'],
            'resource_name' => config('ambition.brand').' client account',
            'resource_documentation' => route('mcp.page'),
            'scopes_supported' => ['account', ...array_keys(Mcp::SCOPES)],
        ]);
    }

    public function authorizationServer(): JsonResponse
    {
        return $this->json([
            'issuer' => url('/'),
            'authorization_endpoint' => route('mcp.oauth.authorize'),
            'token_endpoint' => route('mcp.oauth.token'),
            'registration_endpoint' => route('mcp.oauth.register'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => ['account', ...array_keys(Mcp::SCOPES)],
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        if (! Mcp::enabled()) {
            return $this->oauthError('temporarily_unavailable', 'AI assistant access is switched off for now.', 503);
        }
        $uris = $request->input('redirect_uris');
        if (! is_array($uris) || $uris === [] || count($uris) > 5) {
            return $this->oauthError('invalid_redirect_uri', 'Give 1 to 5 redirect_uris.');
        }
        foreach ($uris as $uri) {
            if (! is_string($uri) || ! self::safeRedirect($uri)) {
                return $this->oauthError('invalid_redirect_uri', 'Redirect URIs must be https (or http on localhost) without a fragment.');
            }
        }
        if ($request->filled('token_endpoint_auth_method') && $request->input('token_endpoint_auth_method') !== 'none') {
            return $this->oauthError('invalid_client_metadata', 'Only public clients (token_endpoint_auth_method none) are supported.');
        }
        $name = trim(strip_tags((string) $request->input('client_name', 'AI assistant')));
        $client = McpClient::create([
            'client_id' => 'ahc_'.Str::random(32),
            'name' => mb_substr($name !== '' ? $name : 'AI assistant', 0, 120),
            'redirect_uris' => array_values(array_unique($uris)),
            'created_ip' => $request->ip(),
        ]);

        return $this->json([
            'client_id' => $client->client_id, 'client_name' => $client->name, 'redirect_uris' => $client->redirect_uris,
            'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none', 'client_id_issued_at' => $client->created_at->timestamp,
        ], 201);
    }

    /** GET: check the request, then show the consent screen to the signed-in client. */
    public function authorize(Request $request): View|RedirectResponse
    {
        $request->session()->forget(self::SESSION);
        if (! Mcp::enabled()) {
            return $this->problem('AI assistant access is switched off for now. Please try again later.');
        }
        $client = McpClient::where('client_id', (string) $request->query('client_id'))->first();
        $redirect = (string) $request->query('redirect_uri');
        if (! $client || ! $client->allowsRedirect($redirect)) {
            return $this->problem('This connection request is not valid (unknown app or redirect address). Start again from your AI app.');
        }
        $state = $request->query('state');
        $back = fn (string $error, string $text) => redirect()->away(self::withQuery($redirect, array_filter([
            'error' => $error, 'error_description' => $text, 'state' => is_string($state) ? $state : null, 'iss' => url('/'),
        ])));
        if ($request->query('response_type') !== 'code') {
            return $back('unsupported_response_type', 'Only response_type=code is supported.');
        }
        $challenge = (string) $request->query('code_challenge');
        if ($request->query('code_challenge_method') !== 'S256' || ! preg_match('/^[A-Za-z0-9_-]{43,128}$/', $challenge)) {
            return $back('invalid_request', 'PKCE with code_challenge_method S256 is required.');
        }
        $resource = $request->query('resource');
        if ($resource !== null && rtrim((string) $resource, '/') !== rtrim(Mcp::endpoint(), '/')) {
            return $back('invalid_target', 'Unknown resource.');
        }
        $user = $request->user();
        if ($user->isStaff()) {
            return $this->problem('Staff accounts cannot connect AI assistants here. Sign in with a client account.');
        }

        $request->session()->put(self::SESSION, [
            'client' => $client->id, 'redirect' => $redirect, 'challenge' => $challenge,
            'state' => is_string($state) ? mb_substr($state, 0, 500) : null, 'user' => $user->id, 'at' => now()->timestamp,
        ]);

        return view('mcp.authorize', [
            'client' => $client, 'host' => parse_url($redirect, PHP_URL_HOST) ?: $redirect,
            'scopes' => Mcp::SCOPES, 'never' => Mcp::NEVER, 'actions' => Mcp::actionsEnabled(),
        ]);
    }

    /** POST: Allow / Deny. Uses only the request saved in the session by authorize(). */
    public function decide(Request $request): View|RedirectResponse
    {
        $saved = $request->session()->pull(self::SESSION);
        $user = $request->user();
        if (! is_array($saved) || $saved['user'] !== $user->id || now()->timestamp - $saved['at'] > 600 || ! Mcp::enabled()) {
            return $this->problem('This connection request timed out. Start again from your AI app.');
        }
        $client = McpClient::find($saved['client']);
        if (! $client || ! $client->allowsRedirect($saved['redirect'])) {
            return $this->problem('This connection request is not valid. Start again from your AI app.');
        }
        $query = ['state' => $saved['state'], 'iss' => url('/')];
        if ($request->input('decision') !== 'allow') {
            return redirect()->away(self::withQuery($saved['redirect'], array_filter($query + ['error' => 'access_denied'])));
        }

        // The two optional rights are ticked here, once, by the client (owner 2026-12-18); unticked = not allowed.
        $scopes = Mcp::cleanScopes($request->input('scopes'));
        $code = Str::random(64);
        McpAuthCode::create([
            'code_hash' => hash('sha256', $code), 'mcp_client_id' => $client->id, 'user_id' => $user->id, 'scopes' => $scopes,
            'redirect_uri' => $saved['redirect'], 'code_challenge' => $saved['challenge'], 'expires_at' => now()->addMinutes(McpAuthCode::TTL_MINUTES),
        ]);
        Audit::log('mcp.app_authorized', $user, ['app' => $client->name, 'client_id' => $client->client_id, 'redirect_host' => parse_url($saved['redirect'], PHP_URL_HOST), 'rights' => $scopes]);

        return redirect()->away(self::withQuery($saved['redirect'], array_filter(['code' => $code] + $query)));
    }

    public function token(Request $request): JsonResponse
    {
        if (! Mcp::enabled()) {
            return $this->oauthError('temporarily_unavailable', 'AI assistant access is switched off for now.', 503);
        }

        return match ($request->input('grant_type')) {
            'authorization_code' => $this->exchangeCode($request),
            'refresh_token' => $this->refresh($request),
            default => $this->oauthError('unsupported_grant_type', 'Use authorization_code or refresh_token.'),
        };
    }

    private function exchangeCode(Request $request): JsonResponse
    {
        $verifier = (string) $request->input('code_verifier');
        if (! preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)) {
            return $this->oauthError('invalid_request', 'A valid code_verifier is required.');
        }
        $code = McpAuthCode::with('client', 'user')->where('code_hash', hash('sha256', (string) $request->input('code')))->first();
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if (! $code || $code->used_at || $code->expires_at->isPast()
            || $code->client?->client_id !== (string) $request->input('client_id')
            || ! hash_equals($code->redirect_uri, (string) $request->input('redirect_uri'))
            || ! hash_equals($code->code_challenge, $challenge)) {
            return $this->oauthError('invalid_grant', 'The code is not valid.');
        }
        // One use only, even under a race.
        if (McpAuthCode::whereKey($code->id)->whereNull('used_at')->update(['used_at' => now()]) !== 1) {
            return $this->oauthError('invalid_grant', 'The code is not valid.');
        }
        if (! $code->user || $code->user->isStaff() || $code->user->isClosed()) {
            return $this->oauthError('invalid_grant', 'The account is not available.');
        }

        $token = new McpToken(['user_id' => $code->user_id, 'mcp_client_id' => $code->mcp_client_id, 'name' => $code->client->name, 'scopes' => Mcp::cleanScopes($code->scopes)]);

        return $this->issue($token);
    }

    private function refresh(Request $request): JsonResponse
    {
        $plain = (string) $request->input('refresh_token');
        $token = strlen($plain) >= 20 && strlen($plain) <= 120
            ? McpToken::with('client', 'user')->whereNull('revoked_at')->where('refresh_hash', McpToken::hash($plain))->where('refresh_expires_at', '>', now())->first()
            : null;
        if (! $token || $token->client?->client_id !== (string) $request->input('client_id')
            || ! $token->user || $token->user->isStaff() || $token->user->isClosed()) {
            return $this->oauthError('invalid_grant', 'The refresh token is not valid.');
        }

        return $this->issue($token);
    }

    /** New access + refresh token (the old refresh token stops working: rotation). */
    private function issue(McpToken $token): JsonResponse
    {
        $access = McpToken::newSecret();
        $refresh = McpToken::newSecret('ahmcpr_');
        DB::transaction(fn () => $token->forceFill([
            'token_hash' => McpToken::hash($access), 'refresh_hash' => McpToken::hash($refresh),
            'expires_at' => now()->addMinutes(McpToken::OAUTH_ACCESS_MINUTES), 'refresh_expires_at' => now()->addDays(McpToken::OAUTH_REFRESH_DAYS),
        ])->save());

        return $this->json([
            'access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => McpToken::OAUTH_ACCESS_MINUTES * 60,
            'refresh_token' => $refresh, 'scope' => Mcp::scopeString((array) $token->scopes),
        ]);
    }

    /** https anywhere, http only on this machine (desktop apps), or an app's own scheme; never a fragment or script scheme. */
    public static function safeRedirect(string $uri): bool
    {
        if (strlen($uri) > 500 || str_contains($uri, '#') || preg_match('/[\s<>"\'\\\\]/', $uri)) {
            return false;
        }
        $parts = parse_url($uri);
        $scheme = strtolower($parts['scheme'] ?? '');
        if ($scheme === 'https') {
            return ! empty($parts['host']);
        }
        if ($scheme === 'http') {
            return in_array(strtolower($parts['host'] ?? ''), ['localhost', '127.0.0.1', '[::1]', '::1'], true);
        }

        return (bool) preg_match('/^[a-z][a-z0-9+.-]*\.[a-z0-9+.-]+$|^(cursor|vscode|vscode-insiders|claude|windsurf)$/', $scheme)
            && ! in_array($scheme, ['javascript', 'data', 'file', 'vbscript', 'blob', 'about'], true);
    }

    private static function withQuery(string $uri, array $query): string
    {
        return $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query($query);
    }

    private function problem(string $message): View
    {
        return view('mcp.problem', ['message' => $message]);
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'], JSON_UNESCAPED_SLASHES);
    }

    private function oauthError(string $error, string $description, int $status = 400): JsonResponse
    {
        return $this->json(['error' => $error, 'error_description' => $description], $status);
    }
}
