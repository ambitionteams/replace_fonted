<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\McpToken;
use App\Support\Audit;
use App\Support\Mcp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * /dashboard/ai-access (owner 2026-12-18): connect Claude, ChatGPT, Cursor... to the client's own account through MCP.
 * Lists connections (personal tokens + signed-in apps), makes a personal token (shown ONCE, in this POST response only,
 * never flashed or stored in plain text) and disconnects any of them.
 */
class McpAccessController extends Controller
{
    public const MAX_PERSONAL = 10;

    public const EXPIRY_DAYS = ['30' => '30 days', '90' => '90 days', '365' => '1 year'];

    public function index(Request $request): View
    {
        return $this->page($request);
    }

    public function store(Request $request): View|RedirectResponse
    {
        abort_unless(Mcp::enabled(), 403, 'AI assistant access is switched off for now.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'expires' => ['required', 'in:'.implode(',', array_keys(self::EXPIRY_DAYS))],
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['string', 'in:'.implode(',', array_keys(Mcp::SCOPES))],
        ]);
        $user = $request->user();
        if ($user->mcpTokens()->whereNull('mcp_client_id')->active()->count() >= self::MAX_PERSONAL) {
            return back()->with('error', 'You already have '.self::MAX_PERSONAL.' personal tokens. Remove one first.');
        }
        $plain = McpToken::newSecret();
        $token = $user->mcpTokens()->create([
            'name' => strip_tags($data['name']), 'token_hash' => McpToken::hash($plain), 'expires_at' => now()->addDays((int) $data['expires']),
            'scopes' => Mcp::cleanScopes($data['scopes'] ?? []),
        ]);
        Audit::log('mcp.token_created', $token, ['name' => $token->name, 'expires_at' => $token->expires_at->toDateString(), 'rights' => $token->scopes]);

        return $this->page($request, $plain);
    }

    public function destroy(Request $request, McpToken $token): RedirectResponse
    {
        abort_unless($token->user_id === $request->user()->id, 404);
        $token->revoke();
        Audit::log('mcp.token_revoked', $token, ['name' => $token->name]);

        return redirect()->route('dashboard.mcp')->with('status', $token->name.' is disconnected.');
    }

    private function page(Request $request, ?string $newToken = null): View
    {
        return view('dashboard.mcp', [
            'enabled' => Mcp::enabled(),
            'endpoint' => Mcp::endpoint(),
            'connections' => $request->user()->mcpTokens()->connected()->with('client')->latest('id')->get(),
            'newToken' => $newToken,
            'expiry' => self::EXPIRY_DAYS,
            'scopes' => Mcp::SCOPES,
            'never' => Mcp::NEVER,
            'actions' => Mcp::actionsEnabled(),
        ]);
    }
}
