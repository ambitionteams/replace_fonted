<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BillingCycle;
use App\Http\Controllers\Controller;
use App\Models\HostingPlan;
use App\Models\Server;
use App\Models\Service;
use App\Services\Billing\InvoiceEditor;
use App\Services\Orders\OrderGate;
use App\Services\Provisioning\ProvisioningException;
use App\Services\Provisioning\Provisioner;
use App\Support\Audit;
use App\Support\PasswordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * WHMCS "Products/Services" edit (owner 2026-12-16): staff assign a service to a server + account username, change its
 * product (plan), domain, dedicated IP, status and stored panel password. Saving changes only this record, like WHMCS
 * "Save Changes"; the two ticks run the module commands on the server: "Change package" (WHM changepackage /
 * DirectAdmin) and "Change password". The password is write-only (blank = keep) and never logged.
 */
class ServiceDetailsController extends Controller
{
    public const STATUSES = ['pending' => 'Pending', 'active' => 'Active', 'suspended' => 'Suspended', 'terminated' => 'Terminated', 'cancelled' => 'Cancelled'];

    public function update(Request $request, Service $service, Provisioner $provisioner, InvoiceEditor $invoices): RedirectResponse
    {
        $data = $request->validateWithBag('details', [
            'plan_slug' => ['required', 'string', Rule::exists('hosting_plans', 'slug')],
            'server_id' => ['nullable', 'integer', Rule::exists('servers', 'id')],
            'domain' => ['nullable', 'string', 'max:253', 'regex:/^[A-Za-z0-9.-]+$/'],
            'username' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            // A password that goes to the server follows the one rule for new passwords; one that is only noted here may be older.
            'password' => ['nullable', 'string', 'max:128', $request->boolean('push_password') ? PasswordRules::account() : 'min:6'],
            'ip_address' => ['nullable', 'ip'],
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'push_package' => ['boolean'],
            'server_package' => ['exclude_unless:push_package,1', 'required', 'string', 'max:120', 'regex:/^[A-Za-z0-9 _.@-]+$/'],
            'push_password' => ['boolean'],
        ], [
            'server_package.required' => 'Choose the package to set on the server.',
            'domain.regex' => 'Enter the domain without http:// or slashes.',
        ]);
        $pushPackage = (bool) ($data['push_package'] ?? false);
        $pushPassword = (bool) ($data['push_password'] ?? false) && filled($data['password'] ?? null);
        if (($pushPackage || $pushPassword) && (empty($data['server_id']) || blank($data['username'] ?? null))) {
            return back()->withInput($request->except('password'))
                ->withErrors(['server_id' => 'Choose the server and enter the account username before sending a change to the server.'], 'details');
        }

        // Owner 2026-12-30: the order is paid and accepted before anything in it becomes active.
        if ($data['status'] === 'active' && $service->status !== 'active' && ! ($service->status === 'suspended' && $service->activated_at) && ($blocked = OrderGate::reason($service))) {
            return back()->withInput($request->except('password'))->withErrors(['status' => $blocked], 'details');
        }

        $oldName = $service->name();
        $fields = ['plan_slug', 'server_id', 'domain', 'username', 'ip_address', 'status'];
        $before = collect($fields)->mapWithKeys(fn ($f) => [$f => (string) $service->{$f}])->all();

        $plan = HostingPlan::where('slug', $data['plan_slug'])->first(['slug', 'group']);
        $service->forceFill([
            'plan_slug' => $plan->slug,
            'group' => $plan->group ?: $service->group,
            'server_id' => $data['server_id'] ?? null,
            'domain' => filled($data['domain'] ?? null) ? strtolower($data['domain']) : null,
            'username' => $data['username'] ?? null,
            'ip_address' => $data['ip_address'] ?? null,
            'status' => $data['status'],
        ]);
        $goesLive = $service->isDirty('status') && $service->getOriginal('status') === 'pending' && $data['status'] === 'active';
        if ($service->isDirty('status')) {
            $service->forceFill(match ($data['status']) {
                'active' => ['suspended_at' => null, 'suspension_reason' => null, 'activated_at' => $service->activated_at ?? now()]
                    + ($goesLive && ! $service->next_due_at && ($cycle = BillingCycle::tryFrom((string) $service->cycle)) ? ['next_due_at' => now()->addMonthsNoOverflow($cycle->months())] : []),
                'suspended' => ['suspended_at' => $service->suspended_at ?? now(), 'suspension_reason' => $service->suspension_reason ?: 'Set by staff'],
                'terminated', 'cancelled' => ['terminated_at' => $service->terminated_at ?? now()],
                // Back to pending before the order was accepted: the term starts again when it is really set up.
                'pending' => OrderGate::reason($service) ? ['activated_at' => null, 'next_due_at' => null, 'suspended_at' => null] : [],
                default => [],
            });
        }
        $passwordChanged = filled($data['password'] ?? null);
        if ($passwordChanged) {
            $service->password = $data['password'];
        }
        if (str_contains((string) $service->provisioning_error, Provisioner::PLAN_BY_HAND)) {
            $service->provisioning_error = null;
        }
        $service->save();
        $invoices->offer($service, $before['domain'], $oldName);

        $after = collect($fields)->mapWithKeys(fn ($f) => [$f => (string) $service->{$f}])->all();
        $changed = array_keys(array_diff_assoc($after, $before));
        if ($changed || $passwordChanged) {
            Audit::log('service.details_updated', $service, [
                'before' => array_intersect_key($before, array_flip($changed)),
                'after' => array_intersect_key($after, array_flip($changed)),
                'password_changed' => $passwordChanged,
            ]);
        }

        $notes = [$changed || $passwordChanged ? 'Service #'.$service->id.' saved.' : 'Nothing changed in the record.'];
        $errors = [];
        $service->load('server');
        if ($goesLive) {
            $provisioner->hostingReady($service);
        }
        if ($pushPackage) {
            try {
                $provisioner->driver($service->server)->changePackage($service, $data['server_package']);
                $service->forceFill(['provider_data' => array_merge((array) $service->provider_data, ['server_package' => $data['server_package']])])->save();
                Audit::log('service.package_changed', $service, ['server' => $service->server->name, 'package' => $data['server_package']]);
                $notes[] = 'Package on '.$service->server->name.' changed to '.$data['server_package'].'.';
            } catch (ProvisioningException $e) {
                $errors[] = 'The server refused the package change: '.$e->getMessage();
            }
        }
        if ($pushPassword) {
            try {
                $provisioner->driver($service->server)->changePassword($service, $data['password']);
                Audit::log('service.panel_password_changed', $service, ['by_staff' => true]);
                $notes[] = 'Password changed on '.$service->server->name.'.';
            } catch (ProvisioningException $e) {
                $errors[] = 'The server refused the password change: '.$e->getMessage();
            }
        }

        $response = redirect()->route('admin.services.show', $service)->with('status', implode(' ', $notes));

        return $errors ? $response->with('error', implode(' ', $errors)) : $response;
    }
}
