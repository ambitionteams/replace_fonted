<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\VpsNode;
use App\Services\Virtualization\VirtualizationException;
use App\Services\Virtualization\VpsManager;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * /admin/vps-nodes: Virtualizor, Proxmox VE and SolusVM panels. API secrets are write-only (encrypted at rest, a blank
 * field keeps the stored value). Also links a client's VPS service to its VM (node + VM id).
 */
class VpsNodeController extends Controller
{
    public function index(): View
    {
        return view('admin.vps-nodes.index', [
            'nodes' => VpsNode::withCount(['services' => fn ($q) => $q->whereIn('status', ['active', 'suspended'])])->orderBy('name')->get(),
            // VPS / cloud services and anything already linked: unlinked first, so new orders are easy to wire up.
            'services' => Service::with('user', 'vpsNode')
                ->where(fn ($q) => $q->whereIn('group', Service::SERVER_GROUPS)->orWhereNotNull('vps_node_id'))
                ->whereIn('status', ['active', 'suspended', 'pending'])
                ->orderByRaw('case when vps_node_id is null then 0 else 1 end')->latest()->take(100)->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.vps-nodes.form', ['node' => new VpsNode(['driver' => 'virtualizor', 'verify_tls' => true, 'is_active' => true, 'location' => 'Mumbai, India'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $node = VpsNode::create($this->validated($request, null));
        Audit::log('vps_node.created', $node, ['name' => $node->name, 'driver' => $node->driver]);

        return redirect()->route('admin.vps-nodes')->with('status', "{$node->name} added. Use Test to check the API.");
    }

    public function edit(VpsNode $node): View
    {
        return view('admin.vps-nodes.form', ['node' => $node]);
    }

    public function update(Request $request, VpsNode $node): RedirectResponse
    {
        $data = $this->validated($request, $node);
        $node->update($data);
        Audit::log('vps_node.updated', $node, ['credential_changed' => isset($data['credentials'])]);

        return redirect()->route('admin.vps-nodes')->with('status', "{$node->name} saved.");
    }

    public function test(VpsNode $node, VpsManager $vps): RedirectResponse
    {
        try {
            $vps->driver($node)->testConnection();
            $ok = true;
            $message = 'connected.';
        } catch (VirtualizationException $e) {
            $ok = false;
            $message = Str::limit($e->getMessage(), 240);
        }
        Audit::log('vps_node.tested', $node, ['ok' => $ok]);

        return back()->with($ok ? 'status' : 'error', "{$node->name}: {$message}");
    }

    public function destroy(VpsNode $node): RedirectResponse
    {
        if ($node->services()->whereIn('status', ['active', 'suspended'])->exists()) {
            return back()->with('error', 'Unlink the services on this node first, or mark it inactive.');
        }
        $node->delete();
        Audit::log('vps_node.deleted', null, ['name' => $node->name]);

        return redirect()->route('admin.vps-nodes')->with('status', 'VPS node removed.');
    }

    /** Links (or unlinks, with an empty node) a service to its virtual machine. */
    public function link(Request $request, Service $service): RedirectResponse
    {
        $data = $request->validate([
            'vps_node_id' => ['nullable', 'integer', Rule::exists('vps_nodes', 'id')],
            'vm_id' => ['nullable', 'required_with:vps_node_id', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\/:-]+$/'],
        ], ['vm_id.required_with' => "Enter the VM ID of service #{$service->id} on that node."]);
        $service->forceFill(['vps_node_id' => $data['vps_node_id'] ?? null, 'vm_id' => filled($data['vps_node_id'] ?? null) ? $data['vm_id'] : null]
            + (filled($data['vps_node_id'] ?? null) && \App\Services\Provisioning\Provisioner::unsure($service) ? ['provisioning_error' => null] : []))->save();
        Audit::log('service.vps_linked', $service, ['vps_node_id' => $service->vps_node_id, 'vm_id' => $service->vm_id]);

        return back()->with('status', $service->vps_node_id ? "Service #{$service->id} linked to VM {$service->vm_id}." : "Service #{$service->id} unlinked.");
    }

    private function validated(Request $request, ?VpsNode $node): array
    {
        $drivers = VpsNode::drivers();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'driver' => ['required', Rule::in(array_keys($drivers))],
            'hostname' => ['required', 'string', 'max:253', 'regex:/^(([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}|\d{1,3}(\.\d{1,3}){3})$/i'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'location' => ['nullable', 'string', 'max:80'],
            'credentials' => ['array'],
            'credentials.*' => ['nullable', 'string', 'max:500'],
            'os_templates' => ['array'],
            'os_templates.*' => ['nullable', 'string', 'max:64'],
            'max_vms' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_cores' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_ram_gb' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'max_disk_gb' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'create_options' => ['array'],
            'create_options.*' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9 ._:\/=,@-]*$/'],
        ],['hostname.regex' => 'Enter the panel hostname or IP, like vz1.example.net.']);

        // Only the selected driver's fields; blank fields keep what is stored (secrets are never shown again).
        $fields = array_keys($drivers[$data['driver']][2]);
        // Inputs are named credentials[{driver}_{field}] so two panels' "api_key" fields never collide.
        $given = array_filter(array_combine($fields, array_map(fn ($f) => $data['credentials'][$data['driver'].'_'.$f] ?? null, $fields)), 'filled');
        $stored = $node && $node->driver === $data['driver'] ? ($node->credentials ?? []) : [];
        $credentials = array_intersect_key($given + $stored, array_flip($fields));
        if (($missing = array_diff($fields, array_keys($credentials))) !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages(['credentials' => 'Enter the '.implode(' and ', array_map(fn ($f) => $drivers[$data['driver']][2][$f], $missing)).'.']);
        }
        unset($data['credentials']);
        if ($given !== [] || ! $node || $node->driver !== $data['driver']) {
            $data['credentials'] = $credentials;
        }

        $data['os_templates'] = array_filter(array_intersect_key($data['os_templates'] ?? [], config('virtualization.os')), 'filled') ?: null;
        // Inputs are named create_options[{driver}_{option}]; only the selected driver's options are kept.
        $options = array_keys(VpsNode::CREATE_OPTIONS[$data['driver']] ?? []);
        $data['create_options'] = array_filter(array_combine($options, array_map(fn ($o) => $data['create_options'][$data['driver'].'_'.$o] ?? null, $options)) ?: [], 'filled') ?: null;
        foreach (['max_vms', 'max_cores', 'max_ram_gb', 'max_disk_gb'] as $limit) {
            $data[$limit] = $data[$limit] ?? null;
        }
        $data['verify_tls'] = $request->boolean('verify_tls');
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
