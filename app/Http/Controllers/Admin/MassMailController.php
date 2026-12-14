<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MassMailMessage;
use App\Models\EmailLog;
use App\Models\User;
use App\Services\Pricing\PricingService;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/**
 * WHMCS-style Mass Mail tool at /{admin}/mass-mail: filter clients by status, active services, plan group,
 * or billing currency, preview the exact recipient count, and queue personalized plain-text emails.
 */
class MassMailController extends Controller
{
    public function index(Request $request, PricingService $pricing): View
    {
        $filters = $this->filtersFrom($request);
        $query = $this->recipientsQuery($filters);

        return view('admin.mass-mail', [
            'filters' => $filters,
            'recipientCount' => (clone $query)->count(),
            'sampleRecipients' => (clone $query)->limit(8)->get(['id', 'name', 'email', 'client_number']),
            'groups' => collect($pricing->groups())->mapWithKeys(fn ($g, $k) => [$k => $g['name']])->all(),
            'currencies' => array_keys($pricing->currencies()),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:active,inactive,closed'],
            'service_status' => ['nullable', 'in:active,pending,suspended'],
            'group' => ['nullable', 'string', 'max:32'],
            'currency' => ['nullable', 'string', 'size:3'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
        ]);

        $filters = $this->filtersFrom($request);
        $recipients = $this->recipientsQuery($filters)->get(['id', 'name', 'email', 'client_number']);

        if ($recipients->isEmpty()) {
            return back()->withInput()->with('error', 'No clients matched those filters. Adjust the filters and try again.');
        }

        $staff = $request->user();
        $brand = (string) config('ambition.brand', 'AmbitionHost');
        $sentCount = 0;

        foreach ($recipients as $client) {
            $map = [
                '{{client_name}}' => $client->name,
                '{{client_email}}' => $client->email,
                '{{client_number}}' => $client->clientLabel() ?? ('#'.$client->id),
                '{{brand}}' => $brand,
            ];
            $subj = strtr($data['subject'], $map);
            $body = strtr($data['body'], $map);

            Mail::to($client->email)->send(new MassMailMessage($subj, $body, $staff->id, 'MassMail'));

            EmailLog::create([
                'user_id' => $client->id,
                'to_email' => strtolower($client->email),
                'subject' => mb_substr($subj, 0, 255),
                'body' => mb_substr($body, 0, 12000),
                'mailable' => 'MassMail',
                'status' => 'queued',
                'sent_by_id' => $staff->id,
                'created_at' => now(),
            ]);
            $sentCount++;
        }

        Audit::log('mail.mass_sent', null, [
            'recipients' => $sentCount,
            'filters' => array_filter($filters),
            'subject' => $data['subject'],
        ]);

        return redirect()->route('admin.mass-mail', array_filter($filters))
            ->with('status', "Queued mass email to {$sentCount} ".str('client')->plural($sentCount).'.');
    }

    /** @return array{status:string, service_status:string, group:string, currency:string} */
    private function filtersFrom(Request $request): array
    {
        return [
            'status' => (string) $request->input('status', 'active'),
            'service_status' => (string) $request->input('service_status', ''),
            'group' => (string) $request->input('group', ''),
            'currency' => strtoupper(trim((string) $request->input('currency', ''))),
        ];
    }

    private function recipientsQuery(array $filters): Builder
    {
        // Clients imported from WHMCS do not know this site yet: left out until WHMCS is closed (WhmcsSync).
        return \App\Support\WhmcsSync::onlyOurs(User::where('role', 'client'), 'legacy_whmcs_client_id')
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['currency'] !== '', function (Builder $q) use ($filters) {
                $cur = $filters['currency'];
                $q->where(fn (Builder $w) => $w->where('wallet_currency', $cur)
                    ->orWhereHas('services', fn (Builder $s) => $s->where('currency', $cur))
                    ->orWhereHas('invoices', fn (Builder $i) => $i->where('currency', $cur)));
            })
            ->when($filters['service_status'] !== '' || $filters['group'] !== '', function (Builder $q) use ($filters) {
                $q->whereHas('services', function (Builder $s) use ($filters) {
                    if ($filters['service_status'] !== '') {
                        $s->where('status', $filters['service_status']);
                    }
                    if ($filters['group'] !== '') {
                        $s->where('group', $filters['group']);
                    }
                });
            })
            ->orderBy('id');
    }
}
