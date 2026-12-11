<?php

namespace App\Services\Payments;

/** Picks the gateways that can take a payment in a currency: preferred first, offline/simulator last. */
class GatewayManager
{
    /** @var array<string, PaymentGateway> */
    private array $gateways;

    public function __construct(
        RazorpayGateway $razorpay,
        StripeGateway $stripe,
        DodoGateway $dodo,
        OfflineGateway $offline,
        TestGateway $test,
    ) {
        $this->gateways = [
            'razorpay' => $razorpay,
            'stripe' => $stripe,
            'dodo' => $dodo,
            'offline' => $offline,
            'test' => $test,
        ];
    }

    /** @return array<string, PaymentGateway> */
    public function forCurrency(string $currency): array
    {
        $usable = array_filter($this->gateways, fn (PaymentGateway $g) => $g->available() && $g->supports($currency));
        $map = (array) config('billing.payments.preferred');
        $preferred = $map[$currency] ?? $map['*'] ?? null;

        uksort($usable, fn ($a, $b) => [$a !== $preferred, $a === 'offline', $a === 'test'] <=> [$b !== $preferred, $b === 'offline', $b === 'test']);

        return $usable;
    }

    public function find(string $key, string $currency): ?PaymentGateway
    {
        return $this->forCurrency($currency)[$key] ?? null;
    }

    public function razorpay(): RazorpayGateway
    {
        return $this->gateways['razorpay'];
    }

    public function stripe(): StripeGateway
    {
        return $this->gateways['stripe'];
    }

    public function dodo(): DodoGateway
    {
        return $this->gateways['dodo'];
    }

    public function offline(): OfflineGateway
    {
        return $this->gateways['offline'];
    }
}
