<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Staff email: renewals that reached their due date unpaid ($rows from App\Services\Notify\OverdueAlerts). */
class OverdueRenewalsAlert extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public array $rows) {}

    public function envelope(): Envelope
    {
        $n = count($this->rows);

        return new Envelope(subject: "[Billing] {$n} unpaid ".str('renewal')->plural($n).' reached the due date');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.overdue-renewals-alert');
    }
}
