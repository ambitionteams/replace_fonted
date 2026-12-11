<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\VpsNode;
use App\Services\Provisioning\Provisioner;
use App\Services\Virtualization\VncConsole;
use App\Services\Virtualization\VpsDriverInterface;
use App\Services\Virtualization\VpsManager;
use App\Support\AdminTable;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * All hosting services, with manual lifecycle actions that run the same Provisioner as the automation, and one
 * service's screen: details, "Retry provisioning" / "Create VM now", and for a VPS the live control panel (Admin\VpsController).
 */
class ServiceController extends Controller
{
    public function index(Request $request): View
    {
        $perPage = AdminTable::perPage($request);

        return view('admin.services', [
            'q' => trim((string) $request->query('q')),
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
            'services' => $this->filteredQuery($request)->paginate($perPage)->withQueryString(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredQuery($request);
        Audit::log('service.exported', null, ['filters' => $request->only(['q', 'status', 'renewing', 'errors'])]);

        return AdminTable::streamCsv(
            'services-'.now()->format('Y-m-d').'.csv',
            [
                'ID', 'Service', 'Group', 'Domain', 'Client #', 'Client Name', 'Client Email',
                'Server / Node', 'Username / VM ID', 'IP Address', 'Cycle', 'First Payment',
                'Recurring', 'Currency', 'Next Due', 'Status', 'Provisioning Error',
            ],
            function () use ($query) {
                foreach ($query->cursor() as $service) {
                    yield [
                        $service->id,
                        $service->name(),
                        $service->group,
                        $service->domain ?? '',
                        $service->user?->client_number ? '#'.$service->user->client_number : '',
                        $service->user?->name ?? '',
                        $service->user?->email ?? '',
                        $service->isServer() ? ($service->vpsNode?->name ?? '') : ($service->server?->name ?? ''),
                        $service->isServer() ? ($service->vm_id ?? '') : ($service->username ?? ''),
                        $service->ip_address ?? '',
                        $service->cycleLabel(),
                        $service->first_payment_amount !== null ? number_format((float) $service->first_payment_amount, 2, '.', '') : '',
                        number_format((float) $service->recurring_amount, 2, '.', ''),
                        $service->currency,
                        $service->next_due_at?->toDateString() ?? '',
                        $service->status,
                        $service->provisioning_error ?? '',
                    ];
                }
            }
        );
    }

    public function bulk(Request $request, Provisioner $provisioner): RedirectResponse
    {
        $data = $request->validate([
            'bulk_action' => ['required', Rule::in(['provision', 'suspend', 'unsuspend'])],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => 'Select at least one service first.',
        ]);

        $services = Service::whereIn('id', $data['ids'])->get();
        $okCount = 0;
        $failCount = 0;

        foreach ($services as $service) {
            $ok = match ($data['bulk_action']) {
                'provision' => $provisioner->create($service),
                'suspend' => $provisioner->suspend($service, 'Suspended in bulk by '.$request->user()->name),
                'unsuspend' => $provisioner->unsuspend($service),
            };
            $ok ? $okCount++ : $failCount++;
        }

        Audit::log('service.bulk_action', null, [
            'action' => $data['bulk_action'],
            'selected' => $services->count(),
            'succeeded' => $okCount,
            'failed' => $failCount,
        ]);

        $msg = "Updated {$okCount} ".str('service')->plural($okCount).'.';
        if ($failCount > 0) {
            $msg .= " {$failCount} failed (check provisioning errors).";
        }

        return back()->with($okCount > 0 ? 'status' : 'error', $msg);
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

    private function filteredQuery(Request $request): Builder
    {
        $q = trim((string) $request->query('q'));
        // ?renewing=10|30: active services whose next due date is within that many days (status report links), soonest first.
        $renewing = in_array((int) $request->query('renewing'), [10, 30], true) ? (int) $request->query('renewing') : null;

        return Service::with('user', 'server', 'vpsNode')
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->boolean('errors'), fn ($query) => $query->whereNotNull('provisioning_error'))
            ->when($renewing, fn ($query) => $query->where('status', 'active')->whereBetween('next_due_at', [now(), now()->addDays($renewing)])->orderBy('next_due_at'))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('domain', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%")
                ->orWhere('ip_address', 'like', "%{$q}%")->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%"))))
            ->latest('id');
    }
}
