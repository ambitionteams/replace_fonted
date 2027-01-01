<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Ticket;
use App\Services\Servers\ServerTools;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * /dashboard/servers/{service}: control panel for a VPS our team handed over with its root login (owner 2026-12-14):
 * live usage, reboot, password reset, web terminal and a force-restart request, all over SSH (ServerTools).
 * Passwords are shown only in the response to the POST that asked for them.
 */
class ServerController extends Controller
{
    use Concerns;

    public function __construct(private readonly ServerTools $tools) {}

    public function show(Request $request, Service $service, ?string $secret = null, ?string $secretLabel = null): View
    {
        $this->manageable($service);
        ['status' => $status, 'problem' => $problem] = $this->tools->status($service);

        return view('dashboard.servers.show', [
            'service' => $service,
            'status' => $status,
            'problem' => $problem,
            'active' => $service->status === 'active',
            'port' => (int) $service->providerData('vps.port', 22),
            'secret' => $secret,
            'secretLabel' => $secretLabel,
            'loginTicket' => Ticket::where('service_id', $service->id)->where('user_id', $service->user_id)->where('subject', 'like', 'VPS login details%')->latest()->first(),
            'restartTicket' => Ticket::where('service_id', $service->id)->where('user_id', $service->user_id)->where('subject', 'like', 'Force restart request%')
                ->whereNotIn('status', ['closed'])->where('created_at', '>=', now()->subDay())->latest()->first(),
        ]);
    }

    public function status(Service $service): JsonResponse
    {
        $this->manageable($service);
        ['status' => $status, 'problem' => $problem] = $this->tools->status($service);

        return response()->json($status->toArray() + ['problem' => $problem])->header('Cache-Control', 'no-store');
    }

    public function reveal(Request $request, Service $service): View
    {
        $this->manageable($service, active: true);
        abort_unless(filled($service->password), 404);
        Audit::log('service.server_password_viewed', $service);

        return $this->show($request, $service, (string) $service->password, 'Password for '.$service->username);
    }

    public function reboot(Service $service): RedirectResponse
    {
        $this->manageable($service, active: true);
        [$ok, $message] = $this->tools->reboot($service);

        return redirect()->route('dashboard.servers.show', $service)->with($ok ? 'status' : 'error', $message);
    }

    public function password(Request $request, Service $service): View|RedirectResponse
    {
        $this->manageable($service, active: true);
        [$ok, $message, $password] = $this->tools->resetPassword($service);
        if (! $ok) {
            return redirect()->route('dashboard.servers.show', $service)->with('error', $message);
        }
        session()->now('status', $message);

        return $this->show($request, $service, $password, 'New password for '.$service->username);
    }

    public function savePassword(Request $request, Service $service): RedirectResponse
    {
        $this->manageable($service, active: true);
        $data = $request->validateWithBag('savedPassword', ['password' => ['required', 'string', 'min:6', 'max:128']]);
        [$ok, $message] = $this->tools->savePassword($service, $data['password']);

        return redirect()->route('dashboard.servers.show', $service)->with($ok ? 'status' : 'error', $message);
    }

    public function terminal(Request $request, Service $service): JsonResponse
    {
        $this->manageable($service, active: true);
        $data = $request->validate([
            'command' => ['required', 'string', 'max:2000'],
            'cwd' => ['nullable', 'string', 'max:500'],
        ]);

        return response()->json($this->tools->terminal($service, $data['command'], (string) ($data['cwd'] ?? '~')))->header('Cache-Control', 'no-store');
    }

    public function forceRestart(Request $request, Service $service): RedirectResponse
    {
        $this->manageable($service, active: true);
        $note = (string) ($request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? '');
        $ticket = $this->tools->requestForceRestart($service, $request->user(), $note);

        return redirect()->route('dashboard.tickets.show', $ticket)
            ->with('status', 'Our team has your force restart request and will restart the server from the host.');
    }

    private function manageable(Service $service, bool $active = false): void
    {
        $this->own($service);
        abort_unless($service->hasShellControl(), 404);
        if ($active) {
            abort_unless($service->status === 'active', 403, 'This server is suspended. Pay any overdue invoice or contact support.');
        }
    }
}
