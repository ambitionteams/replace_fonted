<?php

namespace App\Services\Usdt;

use App\Models\Invoice;
use App\Models\User;
use App\Models\UsdtPayment;
use App\Models\UsdtTransfer;
use App\Services\Billing\BillingService;
use App\Services\Billing\WalletService;
use App\Services\Notify\Telegram;
use App\Services\Pricing\PricingService;
use App\Support\Audit;
use App\Support\TransactionIds;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * USDT payments confirmed from the public chain (owner 2026-12-25).
 *
 * A request asks for an amount no other open request has (25.0037), so a transfer of exactly that amount belongs to it: it is
 * credited by itself, to the wallet or to the invoice. A transaction ID alone never credits anything, because everyone can
 * read transaction IDs on a public chain: when the amount differs, staff compare and decide. One transfer is used once.
 * 1 USDT counts as 1 US dollar; other currencies use currencies.exchange_rate, fixed when the request is made.
 */
class UsdtPayments
{
    public function __construct(
        private readonly UsdtSettings $settings,
        private readonly UsdtChain $chain,
        private readonly PricingService $pricing,
        private readonly WalletService $wallet,
        private readonly BillingService $billing,
    ) {}

    /** A wallet top-up of $usdt, added in the wallet's currency. */
    public function forWallet(User $user, string $network, float $usdt, string $currency): UsdtPayment
    {
        $usdt = round($usdt, 2);

        return $this->open($user, $network, $usdt, $this->convert($usdt, 'USD', $currency), $currency);
    }

    public function forInvoice(Invoice $invoice, string $network): UsdtPayment
    {
        $same = UsdtPayment::where(['invoice_id' => $invoice->id, 'network' => $network, 'status' => 'waiting', 'credit_amount' => $invoice->balance(), 'credit_currency' => $invoice->currency])
            ->where('address', $this->settings->addresses()[$network] ?? '')->where('expires_at', '>', now()->addMinutes(10))->first();

        return $same ?? $this->open($invoice->user, $network, $this->usdtFor($invoice), $invoice->balance(), $invoice->currency, $invoice);
    }

    /** What an invoice costs in USDT, rounded up to the cent. */
    public function usdtFor(Invoice $invoice): float
    {
        return ceil(round($this->convert($invoice->balance(), $invoice->currency, 'USD', 6) * 100, 4)) / 100;
    }

    public function convert(float $amount, string $from, string $to, int $decimals = 2): float
    {
        $rates = $this->pricing->currencies();
        if ($from === $to) {
            return round($amount, $decimals);
        }

        return round($amount / (float) $rates[$from]['exchange_rate'] * (float) $rates[$to]['exchange_rate'], $decimals);
    }

    private function open(User $user, string $network, float $usdt, float $credit, string $currency, ?Invoice $invoice = null): UsdtPayment
    {
        $address = $this->settings->enabled() ? ($this->settings->addresses()[$network] ?? null) : null;
        if (! $address) {
            throw ValidationException::withMessages(['network' => 'USDT on this network is not available right now. Choose another way to pay.']);
        }
        if (UsdtPayment::where('user_id', $user->id)->where('status', 'waiting')->where('expires_at', '>', now())->count() >= (int) config('usdt.max_open')) {
            throw ValidationException::withMessages(['amount' => 'You already have several open USDT payments. Finish one of them, or wait until its time is over.']);
        }

        // The digits after the cents make the amount unique among the requests that can still be paid.
        for ($try = 0; $try < 60; $try++) {
            $amount = number_format($usdt + random_int(1, $try < 30 ? 99 : 499) / 10000, 6, '.', '');
            try {
                $payment = DB::transaction(fn () => UsdtPayment::create([
                    'user_id' => $user->id, 'invoice_id' => $invoice?->id, 'network' => $network, 'address' => $address, 'amount' => $amount,
                    'credit_amount' => $credit, 'credit_currency' => $currency, 'status' => 'waiting', 'open_key' => "{$network}:{$amount}",
                    'expires_at' => now()->addMinutes((int) config('usdt.valid_minutes')),
                ]));
                Audit::log('usdt.requested', $payment, ['network' => $network, 'amount' => $amount, 'credit' => $credit, 'currency' => $currency, 'invoice_id' => $invoice?->id]);

                return $payment;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }
        throw ValidationException::withMessages(['amount' => 'Too many payments of this amount are open. Choose a slightly different amount.']);
    }

    /** Every minute (usdt:check), and while a client looks at the payment page. Returns the number of payments confirmed. */
    public function check(): int
    {
        UsdtPayment::where('status', 'waiting')->where('expires_at', '<', now())->update(['status' => 'expired', 'updated_at' => now()]);
        UsdtPayment::whereNotNull('open_key')->where('status', 'expired')->where('expires_at', '<', now()->subHours((int) config('usdt.late_hours')))->update(['open_key' => null]);

        $done = 0;
        $open = UsdtPayment::whereNotNull('open_key')->groupBy('network', 'address')->selectRaw('network, address, MIN(created_at) as since')->get();
        foreach ($open as $row) {
            $done += $this->read($row->network, $row->address, Carbon::parse($row->since));
        }

        return $done;
    }

    /** The payment page asks often; the chain is read at most every 15 seconds. */
    public function checkSoon(): void
    {
        if (Cache::add('usdt.checked', 1, 15)) {
            $this->check();
        }
    }

    private function read(string $network, string $address, Carbon $since): int
    {
        $lock = Cache::lock("usdt.read.{$network}.".strtolower($address), 90);
        if (! $lock->get()) {
            return 0; // being read right now
        }
        try {
            $position = $this->chain->position($network);
            $done = 0;
            foreach ($this->chain->incoming($network, $address, $since) as $t) {
                $done += $this->match($this->save($network, $t)) ? 1 : 0;
            }
            $this->chain->remember($network, $address, $position);

            return $done;
        } catch (Throwable $e) {
            Log::warning('USDT chain could not be read.', ['network' => $network, 'error' => mb_substr(\App\Support\ErrorText::of($e), 0, 300)]);

            return 0; // tried again in a minute, from the same place
        } finally {
            $lock->release();
        }
    }

    private function save(string $network, array $t): UsdtTransfer
    {
        return UsdtTransfer::firstOrCreate(['network' => $network, 'tx_hash' => $t['hash'], 'log_index' => $t['index']], [
            'from_address' => $t['from'], 'to_address' => $t['to'], 'amount' => $t['amount'], 'sent_at' => $t['at'],
        ]);
    }

    /** Credits the open request this exact amount belongs to. */
    private function match(UsdtTransfer $transfer): bool
    {
        if ($transfer->usdt_payment_id) {
            return false;
        }
        $payment = UsdtPayment::where('open_key', $transfer->network.':'.number_format((float) $transfer->amount, 6, '.', ''))->first();
        // Sent before the request was made: not an answer to it.
        if (! $payment || strcasecmp($payment->address, $transfer->to_address) !== 0 || $transfer->sent_at->lt($payment->created_at->copy()->subSeconds(30))) {
            return false;
        }

        return $this->settle($payment, $transfer);
    }

    /**
     * The client gives the transaction ID (sent from an exchange, amount a little off, or simply in a hurry).
     * Returns a message for the client; the payment's status tells the rest.
     */
    public function claim(UsdtPayment $payment, string $hash): string
    {
        $hash = strtolower(trim($hash));
        if (! preg_match($payment->network === 'bep20' ? '/^0x[0-9a-f]{64}$/' : '/^[0-9a-f]{64}$/', $hash)) {
            throw ValidationException::withMessages(['tx' => $payment->network === 'bep20'
                ? 'A BEP20 transaction ID starts with 0x and has 66 characters.' : 'A TRC20 transaction ID has 64 letters and digits.']);
        }
        if (! $payment->isOpen()) {
            return 'This payment is already closed.';
        }
        try {
            foreach ($this->chain->transaction($payment->network, $payment->address, $hash, $payment->created_at->copy()->subDay()) as $t) {
                $this->match($this->save($payment->network, $t));
            }
        } catch (Throwable $e) {
            Log::warning('USDT transaction could not be read.', ['network' => $payment->network, 'error' => mb_substr(\App\Support\ErrorText::of($e), 0, 300)]);
            throw ValidationException::withMessages(['tx' => 'The public chain is not answering right now. Try again in a minute.']);
        }
        if ($payment->refresh()->status === 'confirmed') {
            return 'Payment confirmed. Thank you.';
        }

        $found = UsdtTransfer::where(['network' => $payment->network, 'tx_hash' => $hash])->get()->filter(fn ($t) => strcasecmp($t->to_address, $payment->address) === 0);
        if ($found->isEmpty()) {
            throw ValidationException::withMessages(['tx' => 'We cannot see this transaction yet. Check that it went to the address above on '.$payment->networkName().', wait two minutes and try again.']);
        }
        $transfer = $found->firstWhere('usdt_payment_id', null);
        if (! $transfer || TransactionIds::usedBy($hash)) {
            throw ValidationException::withMessages(['tx' => 'This transaction was already used for a payment.']);
        }
        $isNew = $payment->status !== 'review' || $payment->review_transfer_id !== $transfer->id;
        $payment->update(['status' => 'review', 'review_transfer_id' => $transfer->id, 'tx_hash' => $hash]);
        if ($isNew) {
            Audit::log('usdt.review', $payment, ['transaction' => $hash, 'asked' => $payment->amountText(), 'received' => (string) $transfer->amount]);
            $this->tell("<b>USDT payment to check</b>\nClient: ".Telegram::e($payment->user->email)."\nAsked: {$payment->amountText()} USDT ({$payment->networkName()})\nReceived: ".UsdtTransfer::plain($transfer->amount)." USDT\nOpen Wallet, then USDT payments.");
        }

        return 'We found your transaction, but the amount or time differs from what we asked for. Our team checks it and adds it to your wallet.';
    }

    /** Staff accept a transfer whose amount differs: what arrived goes to the wallet. */
    public function approve(UsdtPayment $payment, User $staff): bool
    {
        return $payment->status === 'review' && $payment->reviewTransfer && $this->settle($payment, $payment->reviewTransfer, $staff);
    }

    public function reject(UsdtPayment $payment, User $staff, string $reason): void
    {
        $changed = UsdtPayment::whereKey($payment->id)->where('status', 'review')
            ->update(['status' => 'rejected', 'open_key' => null, 'staff_id' => $staff->id, 'note' => $reason, 'updated_at' => now()]);
        if ($changed) {
            Audit::log('usdt.rejected', $payment, ['reason' => $reason], $staff->id);
        }
    }

    private function settle(UsdtPayment $payment, UsdtTransfer $transfer, ?User $staff = null): bool
    {
        $line = DB::transaction(function () use ($payment, $transfer, $staff) {
            $transfer = UsdtTransfer::lockForUpdate()->findOrFail($transfer->id);
            $payment = UsdtPayment::lockForUpdate()->findOrFail($payment->id);
            if ($transfer->usdt_payment_id || ! $payment->isOpen() || (float) $transfer->amount <= 0) {
                return null;
            }
            if ($used = TransactionIds::usedBy($transfer->tx_hash)) { // staff added it by hand
                $payment->update(['status' => 'rejected', 'open_key' => null, 'tx_hash' => $transfer->tx_hash, 'note' => mb_substr("Transaction {$used}", 0, 255)]);

                return null;
            }

            $exact = (float) $transfer->amount === (float) $payment->amount;
            $credit = $exact ? (float) $payment->credit_amount : floor((float) $payment->credit_amount * (float) $transfer->amount / (float) $payment->amount * 100) / 100;
            $transfer->update(['usdt_payment_id' => $payment->id]);
            $payment->update(['status' => 'confirmed', 'open_key' => null, 'tx_hash' => $transfer->tx_hash, 'received' => $transfer->amount, 'confirmed_at' => now(), 'staff_id' => $staff?->id]);

            $invoice = $payment->invoice_id ? Invoice::lockForUpdate()->find($payment->invoice_id) : null;
            if ($exact && $invoice?->status === 'unpaid' && $invoice->currency === $payment->credit_currency && abs($invoice->balance() - $credit) < 0.005) {
                $this->billing->markPaid($invoice, 'usdt', $transfer->tx_hash, $credit, $payment->credit_currency, null,
                    ['network' => $payment->network, 'usdt' => (string) $transfer->amount, 'from' => $transfer->from_address]);
                $target = 'invoice '.$invoice->fresh()->displayNumber();
            } else {
                // Top-up, or an invoice that was paid, cancelled or changed meanwhile: the money waits in the wallet.
                $user = User::lockForUpdate()->findOrFail($payment->user_id);
                $currency = $user->wallet_currency && (float) $user->wallet_balance > 0 ? $user->wallet_currency : $payment->credit_currency;
                $credit = $this->convert($credit, $payment->credit_currency, $currency);
                if ($credit < 0.01) {
                    return null;
                }
                $this->wallet->creditUsdt($user, $credit, $currency, $transfer->tx_hash, UsdtTransfer::plain($transfer->amount).' USDT ('.$payment->networkName().')', $staff);
                $payment->update(['note' => "Added to the wallet: {$currency} ".number_format($credit, 2)]);
                $target = "wallet, {$currency} ".number_format($credit, 2);
            }
            Audit::log('usdt.confirmed', $payment, ['transaction' => $transfer->tx_hash, 'received' => (string) $transfer->amount, 'to' => $target], $staff?->id);

            return "<b>USDT received</b>\nClient: ".Telegram::e($payment->user->email)."\n".UsdtTransfer::plain($transfer->amount)." USDT ({$payment->networkName()}) added to ".Telegram::e($target);
        });
        if ($line) {
            $this->tell($line);
        }

        return $line !== null;
    }

    private function tell(string $html): void
    {
        dispatch(fn () => app(Telegram::class)->toTeam($html))->afterResponse();
    }
}
