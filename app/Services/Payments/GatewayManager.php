<?php

namespace App\Services\Payments;

/** Picks the gateways that can take a payment in a currency: preferred first, offline/simulator last. USDT is not one: it only adds wallet funds (owner 2027-01-01). */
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
        private readonly SalesTeamGateway $sales,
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

        // No online card payment in this currency: the sales team takes it, so nobody is stuck at checkout.
        if (! array_intersect(['razorpay', 'stripe', 'dodo', 'test'], array_keys($usable)) && $this->sales->available()) {
            $usable = ['sales' => $this->sales] + $usable;
        }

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
