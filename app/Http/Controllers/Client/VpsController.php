<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\Virtualization\VncConsole;
use App\Services\Virtualization\VpsManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use App\Support\ClientSearch;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * /dashboard/vps: the client's VPS and cloud servers, and the control panel for one VM (power, reinstall, root
 * password, SSH keys, live usage, VNC console). One-time secrets (new root password, console password) are shown
 * only in the response to the POST that created them, never stored or flashed.
 */
class VpsController extends Controller
{
    use Concerns;

    public function __construct(private readonly VpsManager $vps) {}

    public function index(Request $request): View
    {
        $q = ClientSearch::term($request->query('q'));
        $services = ClientSearch::services($request->user()->services()->with('vpsNode'), $q, $request->user())
            ->where(fn ($q) => $q->whereIn('group', Service::SERVER_GROUPS)->orWhereNotNull('vps_node_id'))
            ->whereIn('status', ['active', 'suspended', 'pending'])->latest()->latest('id')->paginate(12)->withQueryString(); // each one asks its panel for a live status

        return view('dashboard.vps.index', [
            'q' => $q,
            'services' => $services,
            'statuses' => $services->getCollection()->filter->hasVpsControl()->mapWithKeys(fn ($s) => [$s->id => $this->vps->status($s)]),
        ]);
    }

    public function show(Request $request, Service $service, ?string $secret = null, ?string $secretLabel = null, ?VncConsole $console = null): View
    {
        $this->controllable($service);
        $driver = $this->vps->for($service);

        return view('dashboard.vps.show', [
            'service' => $service,
            'node' => $service->vpsNode,
            'status' => $this->vps->status($service),
            'features' => collect(\App\Services\Virtualization\VpsDriverInterface::FEATURES)->mapWithKeys(fn ($f) => [$f => $driver->supports($f)]),
            'systems' => $service->vpsNode->operatingSystems(),
            'keys' => $request->user()->sshKeys()->latest()->get(),
            'secret' => $secret,
            'secretLabel' => $secretLabel,
            'console' => $console,
            'active' => $service->status === 'active',
        ]);
    }

    /** JSON for the live meters (polled while the page is open). */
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

        return redirect()->route('dashboard.vps.show', $service)->with($ok ? 'status' : 'error', $message);
    }

    public function reinstall(Request $request, Service $service): View|RedirectResponse
    {
        $this->controllable($service, active: true);
        $data = $request->validate([
            'os' => ['required', Rule::in(array_keys($service->vpsNode->operatingSystems()))],
            'confirm' => ['accepted'],
            'ssh_keys' => ['array'],
            'ssh_keys.*' => ['integer'],
        ], ['confirm.accepted' => 'Tick the box to confirm that everything on the server will be erased.']);

        $keys = $request->user()->sshKeys()->whereIn('id', $data['ssh_keys'] ?? [])->pluck('public_key')->all();
        [$ok, $message, $password] = $this->vps->reinstall($service, $data['os'], $keys);
        if (! $ok) {
            return redirect()->route('dashboard.vps.show', $service)->with('error', $message);
        }
        session()->now('status', $message);

        return $this->show($request, $service, $password, 'New root password');
    }

    public function password(Request $request, Service $service): View|RedirectResponse
    {
        $this->controllable($service, active: true);
        [$ok, $message, $password] = $this->vps->resetPassword($service);
        if (! $ok) {
            return redirect()->route('dashboard.vps.show', $service)->with('error', $message);
        }
        session()->now('status', $message);

        return $this->show($request, $service, $password, 'New root password');
    }

    public function console(Request $request, Service $service): View|RedirectResponse
    {
        $this->controllable($service, active: true);
        [$console, $message] = $this->vps->console($service);
        if (! $console) {
            return redirect()->route('dashboard.vps.show', $service)->with('error', $message);
        }
        if ($console->url) {
            return redirect()->away($console->url);
        }

        return $this->show($request, $service, null, null, $console);
    }

    private function controllable(Service $service, bool $active = false): void
    {
        $this->own($service);
        abort_unless($service->hasVpsControl() && $service->vpsNode?->is_active, 404);
        if ($active) {
            abort_unless($service->status === 'active', 403, 'This server is suspended. Pay any overdue invoice or contact support.');
        }
    }
}
