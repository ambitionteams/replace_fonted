<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Services\Usdt\UsdtSettings;
use Symfony\Component\HttpFoundation\Response;

/** USDT on BEP20 / TRC20, for an invoice in any currency. The invoice is paid by UsdtPayments once the chain shows the transfer. */
class UsdtGateway implements PaymentGateway
{
    public function __construct(private readonly UsdtSettings $settings) {}

    public function key(): string
    {
        return 'usdt';
    }

    public function label(): string
    {
        return 'USDT';
    }

    public function methods(): string
    {
        return implode(' or ', array_map(fn ($n) => config("usdt.networks.{$n}.name"), array_keys($this->settings->addresses()))).', confirmed automatically';
    }

    public function available(): bool
    {
        return $this->settings->enabled();
    }

    public function supports(string $currency): bool
    {
        return true;
    }

    public function begin(Invoice $invoice): Response
    {
        return redirect()->route('dashboard.usdt.invoice', $invoice);
    }
}
