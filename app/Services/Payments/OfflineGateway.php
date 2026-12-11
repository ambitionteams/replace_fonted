<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use Symfony\Component\HttpFoundation\Response;

/**
 * Offline Bank Transfer / UPI payment choice configured at /{admin}/gateways.
 * Leaves the invoice unpaid so staff mark it paid once the UTR / bank reference clears.
 */
class OfflineGateway implements PaymentGateway
{
    public function __construct(private readonly PaymentGatewaySettings $settings) {}

    public function key(): string
    {
        return 'offline';
    }

    public function label(): string
    {
        return $this->settings->offlineDetails()['title'];
    }

    public function methods(): string
    {
        return 'NEFT, IMPS, RTGS or UPI transfer — activated once verified';
    }

    public function available(): bool
    {
        return $this->settings->offlineDetails()['enabled'];
    }

    public function supports(string $currency): bool
    {
        return true;
    }

    public function begin(Invoice $invoice): Response
    {
        return redirect()->route('dashboard.invoices.show', $invoice)
            ->with('status', 'Transfer using the bank / UPI details below and share your UTR or transaction ID with billing to activate your order.');
    }
}
