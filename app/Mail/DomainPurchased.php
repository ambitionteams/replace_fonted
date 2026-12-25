<?php

namespace App\Mail;

use App\Mail\Concerns\HasTitle;
use App\Models\Domain;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the client when a paid registration or transfer is active: date, domain, period, amount and next due date. */
class DomainPurchased extends Mailable implements ShouldQueue
{
    use HasTitle, Queueable, SerializesModels;

    public function __construct(public Domain $domain, public string $action, public int $years) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->action === 'transfer' ? 'Domain transfer complete: ' : 'Domain registration confirmation: ').$this->domain->name);
    }

    protected function title(): string
    {
        return $this->action === 'transfer' ? 'Your domain has moved to us' : 'Your domain is registered';
    }

    public function content(): Content
    {
        return new Content(text: 'mail.domain-purchased');
    }
}
