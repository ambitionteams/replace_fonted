<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\Provisioning\Provisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** All hosting services, with manual lifecycle actions that run the same Provisioner as the automation. */
class ServiceController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));

        return view('admin.services', [
            'q' => $q,
            'services' => Service::with('user', 'server')
                ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
                ->when($request->boolean('errors'), fn ($query) => $query->whereNotNull('provisioning_error'))
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('domain', 'like', "%{$q}%")->orWhere('username', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%"))))
                ->latest('id')->paginate(50)->withQueryString(),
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
