<?php

namespace App\Mail;

use App\Mail\Concerns\HasTitle;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the client: an order staff placed for them (admin "Add new order", "Send order confirmation email"). No EPP codes. */
class OrderConfirmation extends Mailable implements ShouldQueue
{
    use HasTitle, Queueable, SerializesModels;

    public function __construct(public Order $order, public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Order confirmation '.$this->order->number.' | '.config('ambition.brand'));
    }

    protected function title(): string
    {
        return 'Thank you for your order';
    }

    public function content(): Content
    {
        return new Content(text: 'mail.order-confirmation');
    }
}
