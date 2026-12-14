<?php

namespace App\Services\Billing;

use App\Mail\InvoiceReminder;
use App\Models\Invoice;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Renewal reminder emails (owner's rule, blueprint 5.1): billing.reminder_days before the due date (default 10, 5, 3).
 * The first goes out with the renewal invoice (billing:generate-renewals), the others from billing:send-reminders; the
 * smallest is the "final, pay now" reminder. On the due date billing:process-overdue takes over (suspension + alerts).
 *
 * invoices.reminder_stage holds the latest stage sent and is claimed with one atomic update, so a reminder is never sent
 * twice, even when the cron runs twice a day or two runs overlap. A missed day catches up with the latest due stage
 * only: the stages it skipped are not sent.
 */
class RenewalReminders
{
    /** @return list<int> days before the due date, largest first */
    public function stages(): array
    {
        $days = array_values(array_unique(array_filter(array_map('intval', (array) config('billing.reminder_days')), fn ($d) => $d > 0)));
        rsort($days);

        return $days;
    }

    /** Whole days from today to the due date (0 on the due date, negative after it). */
    public function daysLeft(Invoice $invoice): int
    {
        return (int) today()->diffInDays($invoice->due_at->copy()->startOfDay(), false);
    }

    /** The stage due now: the smallest reminder day not below the days left. Null before the first and from the due date on. */
    public function stageFor(Invoice $invoice): ?int
    {
        $left = $this->daysLeft($invoice);
        if ($left <= 0) {
            return null;
        }
        $due = array_filter($this->stages(), fn (int $d) => $d >= $left);

        return $due ? min($due) : null;
    }

    /** reminder, or final for the smallest stage. */
    public function kindFor(int $stage): string
    {
        $stages = $this->stages();

        return $stages && $stage === min($stages) ? 'final' : 'reminder';
    }

    /** The email that goes with a renewal invoice just raised. It counts as the reminder due today. */
    public function sendRaised(Invoice $invoice): bool
    {
        $stage = $this->stageFor($invoice);
        if ($stage !== null && ! $this->claim($invoice, $stage, 'raised')) {
            return false;
        }

        return $this->mail($invoice, 'raised');
    }

    /** Sends every reminder due today. Returns how many went out (or would, with $dry). */
    public function sendDue(bool $dry = false): int
    {
        $stages = $this->stages();
        if ($stages === []) {
            return 0;
        }

        $sent = 0;
        $query = Invoice::billable()->with('items', 'user')->where('status', 'unpaid')
            ->whereDate('due_at', '>', today())->whereDate('due_at', '<=', today()->addDays(max($stages)))
            ->whereHas('items', fn ($q) => $q->whereIn('kind', ['renew_service', 'renew_domain']));
        \App\Support\WhmcsSync::onlyOurs($query, 'legacy_whmcs_invoice_id'); // WHMCS reminds its own clients while the live sync is on

        foreach ($query->lazyById(200) as $invoice) {
            $stage = $this->stageFor($invoice);
            if ($stage === null || ($invoice->reminder_stage !== null && $invoice->reminder_stage <= $stage)) {
                continue;
            }
            if ($dry) {
                $sent++;

                continue;
            }
            $kind = $this->kindFor($stage);
            if ($this->claim($invoice, $stage, $kind) && $this->mail($invoice, $kind)) {
                $sent++;
            }
        }

        return $sent;
    }

    /** Atomically records $stage as sent, unless it (or a later one) already was. */
    private function claim(Invoice $invoice, int $stage, string $kind): bool
    {
        $claimed = Invoice::whereKey($invoice->id)->where('status', 'unpaid')
            ->where(fn ($q) => $q->whereNull('reminder_stage')->orWhere('reminder_stage', '>', $stage))
            ->update(['reminder_stage' => $stage]) > 0;

        if ($claimed) {
            $log = Invoice::whereKey($invoice->id)->first()?->reminders_sent ?? [];
            $log[] = ['stage' => $stage, 'kind' => $kind, 'at' => now()->toIso8601String()];
            Invoice::whereKey($invoice->id)->update(['reminders_sent' => json_encode($log)]);
            $invoice->forceFill(['reminder_stage' => $stage, 'reminders_sent' => $log])->syncOriginal();
        }

        return $claimed;
    }

    private function mail(Invoice $invoice, string $kind): bool
    {
        try {
            Mail::to($invoice->user->email)->queue(new InvoiceReminder($invoice, $kind, max(0, $this->daysLeft($invoice))));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
