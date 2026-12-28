<?php

namespace App\Services\Notify;

use App\Mail\OverdueRenewalsAlert;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Tells billing staff about renewals that reached their due date unpaid (billing:process-overdue): one Telegram message
 * to the team chat and one email to the sales + billing addresses per run. The bell in the admin area counts the same
 * cases live (App\Services\Admin\StaffNotifications). Plain data only, never throws at the caller.
 */
class OverdueAlerts
{
    public function __construct(
        private readonly Telegram $telegram,
        private readonly NotifySettings $settings,
        private readonly PricingService $pricing,
    ) {}

    /**
     * @param  list<array{invoice: \App\Models\Invoice, suspended: list<string>, failed: list<string>, waiting: list<string>, domains: list<string>}>  $entries
     */
    public function send(array $entries): void
    {
        if ($entries === []) {
            return;
        }
        try {
            $rows = array_map(fn (array $e) => $this->row($e), $entries);
            $this->telegram->toTeam($this->message($rows));

            $to = $this->recipients();
            if ($to !== []) {
                Mail::to($to)->queue(new OverdueRenewalsAlert($rows));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return list<string> sales emails (admin settings) plus the support address */
    public function recipients(): array
    {
        return array_values(array_unique(array_filter(array_merge(
            $this->settings->salesEmails(),
            [config('ambition.contact.support_email')],
        ))));
    }

    private function row(array $e): array
    {
        $invoice = $e['invoice'];
        $link = null;
        try {
            $link = Route::has('admin.invoices.show') ? route('admin.invoices.show', $invoice) : null;
        } catch (Throwable) {
        }

        return [
            'number' => $invoice->displayNumber(),
            'client' => (string) $invoice->user?->name,
            'email' => (string) $invoice->user?->email,
            'total' => $this->pricing->format((float) $invoice->total, $invoice->currency, 2),
            'due' => $invoice->due_at->format('j M Y'),
            'suspended' => $e['suspended'],
            'failed' => $e['failed'],
            'waiting' => $e['waiting'] ?? [],
            'domains' => $e['domains'],
            'link' => $link,
        ];
    }

    private function message(array $rows): string
    {
        $e = fn ($v) => Telegram::e((string) $v);
        $lines = ['<b>'.count($rows).' unpaid '.str('renewal')->plural(count($rows)).' reached the due date</b>', ''];
        foreach (array_slice($rows, 0, 40) as $r) {
            $lines[] = '• '.($r['link'] ? '<a href="'.$e($r['link']).'">'.$e($r['number']).'</a>' : $e($r['number']))
                .' · '.$e($r['client']).' · '.$e($r['total']).' · due '.$e($r['due']);
            foreach ($r['suspended'] as $s) {
                $lines[] = '   Suspended: '.$e($s);
            }
            foreach ($r['failed'] as $s) {
                $lines[] = '   Could not suspend (check the server): '.$e($s);
            }
            foreach ($r['waiting'] as $s) {
                $lines[] = '   Service renewal unpaid: '.$e($s).' (not suspended, follow up with the client)';
            }
            foreach ($r['domains'] as $d) {
                $lines[] = '   Domain renewal unpaid: '.$e($d).' (not suspended, follow up with the client)';
            }
        }
        if (count($rows) > 40) {
            $lines[] = '…and '.(count($rows) - 40).' more.';
        }

        return implode("\n", $lines);
    }
}
