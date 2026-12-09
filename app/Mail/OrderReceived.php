<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells sales (or the domain team) that an order came in or was paid. $summary is OrderAlerts::summary():
 * plain data, no EPP codes or passwords. Reply-To is the client.
 */
class OrderReceived extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param 'new'|'paid' $kind  @param 'sales'|'domains' $audience */
    public function __construct(public array $summary, public string $kind, public string $audience = 'sales') {}

    public function envelope(): Envelope
    {
        $what = $this->kind === 'paid' ? 'Order paid' : 'New order';

        return new Envelope(
            replyTo: $this->summary['email'] ? [new Address($this->summary['email'], $this->summary['client'] ?: null)] : [],
            subject: ($this->audience === 'domains' ? '[Domains] ' : '')."{$what} {$this->summary['number']}: {$this->summary['total']}"
                .($this->summary['paid'] ? '' : ' (unpaid)'),
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.order-received');
    }
}
