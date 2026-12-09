<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Client emails for an unpaid invoice (App\Services\Billing\RenewalReminders, billing:process-overdue):
 *   raised   the renewal invoice is ready (first reminder, sent with the invoice)
 *   reminder a reminder before the due date
 *   final    the last reminder: pay now
 *   overdue  the due date passed unpaid ($suspended = services on it were suspended)
 */
class InvoiceReminder extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const KINDS = ['raised', 'reminder', 'final', 'overdue'];

    /** @param 'raised'|'reminder'|'final'|'overdue' $kind */
    public function __construct(public Invoice $invoice, public string $kind = 'raised', public int $daysLeft = 0, public bool $suspended = false) {}

    public function envelope(): Envelope
    {
        $number = $this->invoice->displayNumber();
        $due = $this->invoice->due_at?->format('j M Y');

        return new Envelope(subject: match ($this->kind) {
            'raised' => "Renewal invoice {$number}: due {$due}",
            'reminder' => "Reminder: invoice {$number} is due {$due}",
            'final' => "Final reminder: pay invoice {$number} now",
            default => ($this->suspended ? 'Service suspended: ' : 'Payment overdue: ')."invoice {$number}",
        }.' | '.config('ambition.brand'));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.invoice-reminder');
    }
}
