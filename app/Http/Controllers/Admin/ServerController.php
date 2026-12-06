<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Services\Provisioning\Provisioner;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** cPanel/WHM and DirectAdmin servers. The API credential is write-only: encrypted at rest and never shown again. */
class ServerController extends Controller
{
    public function index(): View
    {
        return view('admin.servers.index', [
            'servers' => Server::withCount(['services' => fn ($q) => $q->whereIn('status', ['active', 'suspended'])])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.servers.form', ['server' => new Server(['module' => 'cpanel', 'username' => 'root', 'verify_tls' => true, 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $server = Server::create($this->validated($request, null));
        Audit::log('server.created', $server, ['name' => $server->name, 'module' => $server->module]);

        return redirect()->route('admin.servers')->with('status', "{$server->name} added. Use Test to check the connection.");
    }

    public function edit(Server $server): View
    {
        return view('admin.servers.form', ['server' => $server]);
    }

    public function update(Request $request, Server $server): RedirectResponse
    {
        $data = $this->validated($request, $server);
        $server->update($data);
        Audit::log('server.updated', $server, ['credential_changed' => array_key_exists('credentials', $data)]);

        return redirect()->route('admin.servers')->with('status', "{$server->name} saved.");
    }

    public function test(Server $server, Provisioner $provisioner): RedirectResponse
    {
        $result = $provisioner->driver($server)->testConnection();
        Audit::log('server.tested', $server, ['ok' => $result['ok']]);

        return redirect()->route('admin.servers')->with($result['ok'] ? 'status' : 'error', "{$server->name}: {$result['message']}");
    }

    public function destroy(Server $server): RedirectResponse
    {
        if ($server->services()->whereIn('status', ['active', 'suspended'])->exists()) {
            return back()->with('error', 'Move or terminate the accounts on this server first, or mark it inactive.');
        }
        $server->delete();
        Audit::log('server.deleted', null, ['name' => $server->name]);

        return redirect()->route('admin.servers')->with('status', 'Server removed.');
    }

    private function validated(Request $request, ?Server $server): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'module' => ['required', Rule::in(array_keys(Server::MODULES))],
            'hostname' => ['required', 'string', 'max:253', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'ip_address' => ['nullable', 'ip'],
            'username' => ['required', 'string', 'max:64'],
            'credentials' => [$server ? 'nullable' : 'required', 'string', 'max:2000'],
            'nameservers' => ['nullable', 'string', 'max:600'],
            'max_accounts' => ['nullable', 'integer', 'min:1'],
        ], ['hostname.regex' => 'Enter the server hostname, like server1.example.net.']);

        $data['verify_tls'] = $request->boolean('verify_tls');
        $data['is_active'] = $request->boolean('is_active');
        $data['nameservers'] = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) ($data['nameservers'] ?? ''))))) ?: null;
        if (blank($data['credentials'] ?? null)) {
            unset($data['credentials']); // blank on edit = keep the stored secret
        }

        return $data;
    }
}
