<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Support\Phone;
use Symfony\Component\HttpFoundation\Response;

/**
 * Card or bank payment through the sales team (owner 2026-12-25). GatewayManager offers it only for a currency no online card
 * gateway takes, so checkout is never a dead end. No order is placed at checkout: the page sends the client to
 * the sales team, who place it once it is paid. On an unpaid invoice staff record the payment.
 */
class SalesTeamGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'sales';
    }

    public function label(): string
    {
        return 'Card, through our sales team';
    }

    public function methods(): string
    {
        return 'Message us on WhatsApp and we send you the payment request';
    }

    public function available(): bool
    {
        return self::whatsapp() !== null;
    }

    public function supports(string $currency): bool
    {
        return true;
    }

    public function begin(Invoice $invoice): Response
    {
        return redirect()->route('dashboard.invoices.show', $invoice)->with('status', 'Message our sales team below to pay this invoice.');
    }

    public static function whatsapp(?string $message = null): ?string
    {
        return Phone::whatsapp(config('ambition.contact.sales_whatsapp'), $message);
    }
}
