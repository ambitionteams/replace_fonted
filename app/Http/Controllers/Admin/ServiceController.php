<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\VpsNode;
use App\Services\Provisioning\Provisioner;
use App\Services\Virtualization\VncConsole;
use App\Services\Virtualization\VpsDriverInterface;
use App\Services\Virtualization\VpsManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * All hosting services, with manual lifecycle actions that run the same Provisioner as the automation, and one
 * service's screen: details, "Retry provisioning" / "Create VM now", and for a VPS the live control panel (Admin\VpsController).
 */
class ServiceController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        // ?renewing=10|30: active services whose next due date is within that many days (status report links), soonest first.
        $renewing = in_array((int) $request->query('renewing'), [10, 30], true) ? (int) $request->query('renewing') : null;

        return view('admin.services', [
            'q' => $q,
            'services' => Service::with('user', 'server', 'vpsNode')
                ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
                ->when($request->boolean('errors'), fn ($query) => $query->whereNotNull('provisioning_error'))
                ->when($renewing, fn ($query) => $query->where('status', 'active')->whereBetween('next_due_at', [now(), now()->addDays($renewing)])->orderBy('next_due_at'))
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('domain', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%")
                    ->orWhere('ip_address', 'like', "%{$q}%")->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%"))))
                ->latest('id')->paginate(50)->withQueryString(),
        ]);
    }

    /** $secret / $console are passed only by the POST that created them (VpsController), never stored or flashed. */
    public function show(Service $service, ?string $secret = null, ?string $secretLabel = null, ?VncConsole $console = null): View
    {
        $service->load('user', 'server', 'vpsNode');
        $vps = app(VpsManager::class);
        $panel = $service->hasVpsControl() && $service->vpsNode?->is_active;
        $driver = $panel ? $vps->for($service) : null;

        return view('admin.services-show', [
            'service' => $service,
            'automation' => app(Provisioner::class)->automation($service),
            'panel' => $panel,
            'node' => $service->vpsNode,
            'status' => $panel ? $vps->status($service) : null,
            'features' => $driver ? collect(VpsDriverInterface::FEATURES)->mapWithKeys(fn ($f) => [$f => $driver->supports($f)]) : collect(),
            'systems' => $panel ? $service->vpsNode->operatingSystems() : [],
            'keys' => $service->user->sshKeys()->latest()->get(),
            'nodes' => auth()->user()->hasPermission('vps_nodes.manage') ? VpsNode::orderBy('name')->get(['id', 'name', 'driver', 'location']) : collect(),
            'secret' => $secret,
            'secretLabel' => $secretLabel,
            'console' => $console,
        ]);
    }

    public function action(Request $request, Service $service, Provisioner $provisioner): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['provision', 'suspend', 'unsuspend', 'terminate'])],
            'reason' => ['nullable', 'string', 'max:160'],
        ]);

        $ok = match ($data['action']) {
            'provision' => $provisioner->create($service),
            'suspend' => $provisioner->suspend($service, $data['reason'] ?: 'Suspended by staff'),
            'unsuspend' => $provisioner->unsuspend($service),
            'terminate' => $provisioner->terminate($service),
        };

        return back()->with($ok ? 'status' : 'error', $ok
            ? 'Done: '.$data['action'].' for service #'.$service->id.'.'
            : 'The control panel refused it: '.$service->fresh()->provisioning_error);
    }
}
