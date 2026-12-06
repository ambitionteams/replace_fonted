<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use Symfony\Component\HttpFoundation\Response;

/**
 * Simulated gateway so checkout works end to end on a laptop or in tests. It shows "Simulate a successful
 * payment" / "Simulate a failed payment" buttons. It is unavailable when APP_ENV=production, whatever
 * PAYMENTS_TEST_MODE says.
 */
class TestGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'test';
    }

    public function label(): string
    {
        return 'Test mode';
    }

    public function methods(): string
    {
        return 'Simulated payment, no money moves';
    }

    public function available(): bool
    {
        return (bool) config('billing.payments.test_mode') && ! app()->environment('production');
    }

    public function supports(string $currency): bool
    {
        return true;
    }

    public function begin(Invoice $invoice): Response
    {
        return response()->view('billing.pay-test', ['invoice' => $invoice]);
    }
}
