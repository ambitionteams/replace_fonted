<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\Virtualization\VpsManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Staff side of the VPS control panel at /{admin}/services/{service}: the same VpsManager calls as the client page
 * (each one audited with the staff member as actor). A new root password or VNC password is shown only in the
 * response to the POST that made it (rendered by ServiceController::show), never stored, flashed or logged.
 */
class VpsController extends Controller
{
    public function __construct(private readonly VpsManager $vps) {}

    public function status(Service $service): JsonResponse
    {
        $this->controllable($service);

        return response()->json($this->vps->status($service)->toArray())->header('Cache-Control', 'no-store');
    }

    public function power(Request $request, Service $service): RedirectResponse
    {
        $this->controllable($service, active: true);
        $data = $request->validate(['action' => ['required', Rule::in(array_keys(VpsManager::POWER))]]);
        [$ok, $message] = $this->vps->power($service, $data['action']);

        return redirect()->route('admin.services.show', $service)->with($ok ? 'status' : 'error', $ok ? VpsManager::POWER[$data['action']].': done. '.$message : $message);
    }

    public function password(Request $request, Service $service, ServiceController $page): View|RedirectResponse
    {
        $this->controllable($service, active: true);
        [$ok, $message, $password] = $this->vps->resetPassword($service);
        if (! $ok) {
            return redirect()->route('admin.services.show', $service)->with('error', $message);
        }
        session()->now('status', $message.' Give it to the client over a secure channel; it is not stored.');

        return $page->show($service, $password, 'New root password');
    }

    public function reinstall(Request $request, Service $service, ServiceController $page): View|RedirectResponse
    {
        $this->controllable($service, active: true);
        $data = $request->validate([
            'os' => ['required', Rule::in(array_keys($service->vpsNode->operatingSystems()))],
            'confirm' => ['accepted'],
            'ssh_keys' => ['array'],
            'ssh_keys.*' => ['integer'],
        ], ['confirm.accepted' => 'Tick the box to confirm that everything on the server will be erased.']);

        // Only the client's own keys can be installed.
        $keys = $service->user->sshKeys()->whereIn('id', $data['ssh_keys'] ?? [])->pluck('public_key')->all();
        [$ok, $message, $password] = $this->vps->reinstall($service, $data['os'], $keys);
        if (! $ok) {
            return redirect()->route('admin.services.show', $service)->with('error', $message);
        }
        session()->now('status', $message);

        return $page->show($service, $password, 'New root password');
    }

    public function console(Service $service, ServiceController $page): View|RedirectResponse
    {
        $this->controllable($service, active: true);
        [$console, $message] = $this->vps->console($service);
        if (! $console) {
            return redirect()->route('admin.services.show', $service)->with('error', $message);
        }
        if ($console->url) {
            return redirect()->away($console->url);
        }

        return $page->show($service, console: $console);
    }

    private function controllable(Service $service, bool $active = false): void
    {
        abort_unless($service->hasVpsControl() && $service->vpsNode?->is_active, 404);
        if ($active) {
            abort_unless($service->status === 'active', 403, 'This server is suspended. Unsuspend the service first.');
        }
    }
}
