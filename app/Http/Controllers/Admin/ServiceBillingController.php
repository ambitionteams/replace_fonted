<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BillingCycle;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * WHMCS-style billing edit on a service (services.manage, via admin.services.*): first payment, recurring amount,
 * billing cycle and next due date. Audited with the old and new values. Renewal invoices raised later use the
 * catalogue price (BillingService::renewService), so a custom recurring amount is shown to staff as a reminder.
 */
class ServiceBillingController extends Controller
{
    public function update(Request $request, Service $service): RedirectResponse
    {
        $data = $request->validate([
            'first_payment_amount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'recurring_amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'cycle' => ['required', Rule::in(array_column(BillingCycle::cases(), 'value'))],
            'next_due_at' => ['nullable', 'date', 'after:1980-01-01', 'before:2038-01-01'], // the column holds dates up to January 2038
        ]);
        $data['next_due_at'] = filled($data['next_due_at'] ?? null) ? Carbon::parse($data['next_due_at'])->startOfDay() : null;

        $before = [
            'first_payment_amount' => $service->first_payment_amount !== null ? (string) $service->first_payment_amount : null,
            'recurring_amount' => (string) $service->recurring_amount,
            'cycle' => $service->cycle,
            'next_due_at' => $service->next_due_at?->toDateString(),
        ];
        $service->forceFill($data)->save();
        $after = [
            'first_payment_amount' => $service->first_payment_amount !== null ? (string) $service->first_payment_amount : null,
            'recurring_amount' => (string) $service->recurring_amount,
            'cycle' => $service->cycle,
            'next_due_at' => $service->next_due_at?->toDateString(),
        ];
        $changed = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)));
        if ($changed) {
            Audit::log('service.billing_updated', $service, [
                'before' => array_intersect_key($before, array_flip($changed)),
                'after' => array_intersect_key($after, array_flip($changed)),
            ]);
        }

        return back()->with('status', $changed ? 'Billing details saved for service #'.$service->id.'.' : 'Nothing changed.');
    }
}
