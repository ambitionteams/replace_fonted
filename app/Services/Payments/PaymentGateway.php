<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use Symfony\Component\HttpFoundation\Response;

/** A way to pay an invoice. begin() returns the page or redirect that collects the payment. */
interface PaymentGateway
{
    public function key(): string;

    public function label(): string;

    /** Short list of methods shown on the payment choice, e.g. "UPI, RuPay, cards, net banking". */
    public function methods(): string;

    /** Keys are configured (or, for the simulator, test mode is allowed). */
    public function available(): bool;

    public function supports(string $currency): bool;

    public function begin(Invoice $invoice): Response;
}
