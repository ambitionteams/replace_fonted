<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ChangeServiceState;
use App\Models\Server;
use App\Models\Service;
use App\Services\Provisioning\Provisioner;
use App\Services\Provisioning\ProvisioningException;
use App\Support\Audit;
use App\Support\WhmcsSync;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Is a suspended service really suspended? (owner 2026-12-30). Services came from WHMCS with only the status "Suspended"
 * while the account kept running. This page asks one server for the real state of our clients' accounts and lists the
 * differences; staff tick the ones to suspend there. Nothing is suspended by opening the page.
 */
class SuspensionController extends Controller
{
    public function index(Request $request, Provisioner $provisioner): View
    {
        $servers = Server::whereHas('services', fn (Builder $q) => $this->panelAccounts($q))
            ->withCount([
                'services as suspended_here' => fn ($q) => $this->panelAccounts($q)->where('status', 'suspended'),
                'services as active_here' => fn ($q) => $this->panelAccounts($q)->where('status', 'active'),
            ])->orderBy('name')->get();
        $server = $servers->firstWhere('id', $request->integer('server'));
        $error = null;
        $lists = null;
        if ($server) {
            $services = $this->panelAccounts(Service::with('user')->where('server_id', $server->id))->orderBy('next_due_at')->orderBy('id')->get();
            try {
                $state = $provisioner->driver($server)->suspensions($services->map(fn (Service $s) => strtolower($s->username))->unique()->values()->all());
                $real = fn (Service $s) => $state[strtolower($s->username)] ?? null;
                $there = fn (Service $s) => array_key_exists(strtolower($s->username), $state);
                $lists = [
                    'running' => $services->filter(fn ($s) => $s->status === 'suspended' && $there($s) && $real($s) !== true)->values(),
                    'stopped' => $services->filter(fn ($s) => $s->status === 'active' && $real($s) === true)->values(),
                    'missing' => $services->reject($there)->values(),
                    'same' => $services->filter(fn ($s) => $there($s) && $real($s) === ($s->status === 'suspended'))->count(),
                ];
            } catch (ProvisioningException $e) {
                $error = $e->getMessage();
            }
        }

        return view('admin.servers.suspensions', [
            'servers' => $servers,
            'server' => $server,
            'lists' => $lists,
            'error' => $error,
            'whmcsOpen' => ! WhmcsSync::closed(),
            'lastSync' => WhmcsSync::lastRun()?->started_at,
            'byHand' => Service::where('status', 'suspended')->whereNull('vm_id')->whereNull('provider_order_id')
                ->where(fn ($q) => $q->whereNull('server_id')->orWhereNull('username')->orWhere('username', ''))->count(),
        ]);
    }

    /**
     * Queues the ticked accounts (one panel call each, so the page does not wait for them): suspend = suspended here but
     * running there, unsuspend = active here but suspended there.
     */
    public function apply(Request $request, Server $server): RedirectResponse
    {
        $data = $request->validate([
            'do' => ['required', Rule::in(['suspend', 'unsuspend'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Tick at least one account first.']);

        $ids = $this->panelAccounts($server->services()->getQuery())->where('status', $status = $data['do'] === 'suspend' ? 'suspended' : 'active')->whereIn('id', $data['ids'])->pluck('id');
        $ids->each(fn (int $id) => ChangeServiceState::dispatch($id, $data['do'], $status));
        Audit::log('server.suspensions_applied', $server, ['do' => $data['do'], 'services' => $ids->all()]);

        return redirect()->route('admin.servers.suspensions')->with($ids->isEmpty() ? 'error' : 'status', $ids->isEmpty()
            ? 'The ticked services have changed here in the meantime. Press Check again.'
            : $ids->count().' '.str('account')->plural($ids->count())." will be {$data['do']}ed on {$server->name} in the next minutes. Press Check again to see the result.");
    }

    private function panelAccounts(Builder $query): Builder
    {
        return $query->whereIn('status', ['active', 'suspended'])->whereNotNull('server_id')
            ->whereNotNull('username')->where('username', '!=', '')->whereNull('vm_id')->whereNull('provider_order_id');
    }
}
