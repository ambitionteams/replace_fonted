<?php

namespace App\Services\Transfers;

use App\Mail\ServiceTransferMail;
use App\Models\Domain;
use App\Models\InvoiceItem;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Pricing\PricingService;
use App\Services\Support\TicketService;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Moves a service or domain to another registered AmbitionHost client account (owner, 2026-12-12). It is never a move
 * to another registrar or company. The owner enters the recipient's registered email; we email the RECIPIENT a 6-digit
 * code, and when the owner enters it the record changes owner at once (sendConfirmed()). Older requests made before
 * that rule are still accepted / declined by the recipient in their client area. Invoices already raised stay with the old owner (GST record); the next renewal bills the new
 * owner. Blocked while the item has an unpaid invoice or an open transfer. Every step is audited and kept in
 * service_transfers for good.
 *
 * Other billing currency (e.g. an INR service to a USD account): the client asks staff instead (needs_admin, a billing
 * ticket is opened), the recipient accepts (status awaiting_admin), then staff set the new currency and renewal price
 * and complete it with approve(), or reject() it.
 */
class ServiceTransfers
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly TicketService $tickets,
        private readonly PricingService $pricing,
    ) {}

    /** Items the user may send: active services and active domains. Keys look like "service:12" / "domain:4". */
    public function transferable(User $user): Collection
    {
        $services = $user->services()->where('status', 'active')->latest('id')->get()->toBase()
            ->mapWithKeys(fn (Service $s) => ['service:'.$s->id => $this->label($s)]);
        $domains = $user->domains()->where('status', 'active')->orderBy('name')->get()->toBase()
            ->mapWithKeys(fn (Domain $d) => ['domain:'.$d->id => 'Domain — '.$d->name]);

        return $services->merge($domains);
    }

    /**
     * Checks a request without saving it. Throws a ValidationException (field "item" or "email") when it cannot go ahead.
     * The third value is true when the accounts bill in different currencies, so only staff can finish the transfer.
     *
     * @return array{0: Service|Domain, 1: User, 2: bool}
     */
    public function check(User $from, string $key, string $email): array
    {
        [$type, $id] = array_pad(explode(':', $key, 2), 2, null);
        $item = match ($type) {
            'service' => Service::find((int) $id),
            'domain' => Domain::find((int) $id),
            default => null,
        };
        if (! $item || $item->user_id !== $from->id || $item->status !== 'active') {
            throw ValidationException::withMessages(['item' => 'Choose one of your active services or domains.']);
        }

        $email = strtolower(trim($email));
        $to = User::where('email', $email)->first();
        if (! $to || $to->isStaff() || $to->isClosed()) {
            throw ValidationException::withMessages(['email' => 'No active client account uses this email. The other person must sign up with it first.']);
        }
        if ($to->is($from)) {
            throw ValidationException::withMessages(['email' => 'This is your own account. Enter the other account\'s email.']);
        }
        if ($this->openFor($item)) {
            throw ValidationException::withMessages(['item' => 'A transfer for this is already waiting. Cancel it first to send a new one.']);
        }
        if ($this->hasUnpaidInvoice($item)) {
            throw ValidationException::withMessages(['item' => 'This has an unpaid invoice. Pay or cancel it first, then transfer.']);
        }
        $needsAdmin = $item->currency && $item->currency !== $this->billing->currencyFor($to);

        return [$item, $to, (bool) $needsAdmin];
    }

    /** $adminReview: the client agreed to send a different-currency transfer to staff (it is refused otherwise). */
    public function request(User $from, string $key, string $email, ?string $note = null, bool $adminReview = false, bool $confirmedByRecipient = false): ServiceTransfer
    {
        [$item, $to, $needsAdmin] = $this->check($from, $key, $email);
        if ($needsAdmin && ! $adminReview) {
            throw ValidationException::withMessages(['email' => self::CURRENCY_MESSAGE]);
        }
        $transfer = ServiceTransfer::create([
            'item_type' => $this->type($item),
            'item_id' => $item->id,
            'item_label' => $this->label($item),
            'from_user_id' => $from->id,
            'to_user_id' => $to->id,
            'from_email' => $from->email,
            'to_email' => $to->email,
            'status' => 'pending',
            'note' => $note ? mb_substr($note, 0, 500) : null,
            'requested_ip' => request()?->ip(),
            'expires_at' => now()->addDays(ServiceTransfer::EXPIRES_DAYS),
            'needs_admin' => $needsAdmin,
            'old_currency' => $item->currency,
            'old_recurring_amount' => $item->recurring_amount,
            'new_currency' => $this->billing->currencyFor($to),
        ]);
        if ($needsAdmin) {
            $ticket = $this->tickets->open($from, 'billing', 'Transfer request: '.$transfer->item_label.' to '.$to->email,
                "Please move this to another account billed in a different currency.\n\n"
                ."Item: {$transfer->item_label}\nTo account: {$to->email}\n"
                ."Currency: {$transfer->old_currency} -> {$transfer->new_currency}\n"
                .($note ? "Note: {$note}\n" : '')
                .($confirmedByRecipient
                    ? "\nThe other account confirmed it with the code we emailed them; staff set the new renewal price and complete it at Admin > Transfers (#{$transfer->id})."
                    : "\nThe other account accepts it first; then staff set the new renewal price and complete it at Admin > Transfers (#{$transfer->id})."),
                $item instanceof Service ? $item->id : null);
            $transfer->forceFill(['ticket_id' => $ticket->id])->save();
        }
        Audit::log('transfer.requested', $item, $this->meta($transfer));
        if (! $confirmedByRecipient) {
            $this->mail($to, $transfer, 'requested');
        }

        return $transfer;
    }

    /**
     * The owner entered the code we emailed the recipient, so both sides agreed: the item moves now (or, for another
     * billing currency, waits for staff as awaiting_admin). Returns the transfer and an error message or null.
     *
     * @return array{0: ServiceTransfer, 1: string|null}
     */
    public function sendConfirmed(User $from, string $key, string $email, ?string $note = null, bool $adminReview = false): array
    {
        $transfer = $this->request($from, $key, $email, $note, $adminReview, confirmedByRecipient: true);
        $error = $this->accept($transfer, $transfer->toUser);

        return [$transfer, $error];
    }

    public const CURRENCY_MESSAGE = 'That account is billed in a different currency, so this transfer needs our team. Send it as a request to our team instead.';

    /** The recipient accepts: the item moves to their account. Returns an error message, or null on success. */
    public function accept(ServiceTransfer $transfer, User $by): ?string
    {
        if ($transfer->to_user_id !== $by->id || ! $transfer->isOpen()) {
            return 'This transfer is no longer waiting for you.';
        }

        $error = DB::transaction(function () use ($transfer, $by) {
            $locked = ServiceTransfer::whereKey($transfer->id)->lockForUpdate()->first();
            $item = $locked?->item();
            if (! $locked || $locked->status !== 'pending') {
                return 'This transfer is no longer waiting for you.';
            }
            if (! $item || $item->user_id !== $locked->from_user_id || $item->status !== 'active' || $this->hasUnpaidInvoice($item)) {
                $locked->forceFill(['status' => 'cancelled', 'decided_at' => now(), 'decided_ip' => request()?->ip()])->save();
                Audit::log('transfer.voided', $locked, $this->meta($locked) + ['why' => 'item changed or has an unpaid invoice']);

                return 'This can no longer be transferred (it changed or has an unpaid invoice). Ask the owner to send it again.';
            }

            if ($locked->needs_admin) {
                // Different currency: the recipient agreed; staff finish it with the new price (approve()).
                $locked->forceFill(['status' => 'awaiting_admin', 'decided_ip' => request()?->ip()])->save();
                Audit::log('transfer.accepted_awaiting_staff', $item, $this->meta($locked));
                $transfer->setRawAttributes($locked->getAttributes());

                return null;
            }

            $item->forceFill(['user_id' => $by->id])->save();
            $locked->forceFill(['status' => 'accepted', 'decided_at' => now(), 'decided_ip' => request()?->ip(), 'decided_by_id' => $by->id])->save();
            Audit::log('transfer.accepted', $item, $this->meta($locked));
            $transfer->setRawAttributes($locked->getAttributes());

            return null;
        });

        if (! $error && $transfer->status === 'awaiting_admin') {
            $this->mail($transfer->fromUser, $transfer, 'review');
            $this->mail($by, $transfer, 'review');
        } elseif (! $error) {
            $this->mail($transfer->fromUser, $transfer, 'accepted');
            $this->mail($by, $transfer, 'received');
        }

        return $error;
    }

    public function decline(ServiceTransfer $transfer, User $by): bool
    {
        if ($transfer->to_user_id !== $by->id || ! $transfer->isOpen()) {
            return false;
        }
        $this->close($transfer, 'declined', $by);
        $this->mail($transfer->fromUser, $transfer, 'declined');

        return true;
    }

    public function cancel(ServiceTransfer $transfer, User $by): bool
    {
        if ($transfer->from_user_id !== $by->id || ! $transfer->isOpen()) {
            return false;
        }
        $this->close($transfer, 'cancelled', $by);
        $this->mail($transfer->toUser, $transfer, 'cancelled');

        return true;
    }

    /**
     * Staff complete a different-currency transfer after the recipient accepted: the item moves, its currency and
     * renewal price change to what staff set. Returns an error message, or null on success.
     */
    public function approve(ServiceTransfer $transfer, User $staff, string $currency, float $amount, ?string $note = null): ?string
    {
        $error = DB::transaction(function () use ($transfer, $staff, $currency, $amount, $note) {
            $locked = ServiceTransfer::whereKey($transfer->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'awaiting_admin') {
                return 'This transfer is not waiting for staff.';
            }
            $item = $locked->item();
            if (! $item || $item->user_id !== $locked->from_user_id || $item->status !== 'active' || $this->hasUnpaidInvoice($item)) {
                return 'The item changed or has an unpaid invoice. Sort that out first, or reject the transfer.';
            }
            $item->forceFill(['user_id' => $locked->to_user_id, 'currency' => $currency, 'recurring_amount' => round($amount, 2)])->save();
            $locked->forceFill([
                'status' => 'accepted', 'decided_at' => now(), 'decided_by_id' => $staff->id,
                'new_currency' => $currency, 'new_recurring_amount' => round($amount, 2), 'admin_note' => $note,
            ])->save();
            Audit::log('transfer.approved_by_staff', $item, $this->meta($locked) + [
                'old_currency' => $locked->old_currency, 'old_amount' => (string) $locked->old_recurring_amount,
                'new_currency' => $currency, 'new_amount' => (string) round($amount, 2), 'note' => $note,
            ]);
            $transfer->setRawAttributes($locked->getAttributes());

            return null;
        });

        if (! $error) {
            $this->closeTicket($transfer, $staff, "Done: {$transfer->item_label} is now in {$transfer->to_email}'s account. Renewal: "
                .$this->pricing->format((float) $transfer->new_recurring_amount, $currency)." ({$currency}).");
            $this->mail($transfer->fromUser, $transfer, 'accepted');
            $this->mail($transfer->toUser, $transfer, 'received');
        }

        return $error;
    }

    /** Staff turn down a different-currency transfer (before or after the recipient accepted). Nothing moves. */
    public function reject(ServiceTransfer $transfer, User $staff, string $reason): bool
    {
        if (! $transfer->needs_admin || ! ($transfer->status === 'awaiting_admin' || $transfer->isOpen())) {
            return false;
        }
        $transfer->forceFill(['status' => 'declined', 'decided_at' => now(), 'decided_by_id' => $staff->id, 'admin_note' => $reason])->save();
        Audit::log('transfer.rejected_by_staff', $transfer, $this->meta($transfer) + ['reason' => $reason]);
        $this->closeTicket($transfer, $staff, "We could not complete this transfer: {$reason}");
        $this->mail($transfer->fromUser, $transfer, 'rejected');
        $this->mail($transfer->toUser, $transfer, 'rejected');

        return true;
    }

    /** Renewal price for the new currency from the catalogue (null when the plan or TLD has no price there). */
    public function suggestedAmount(ServiceTransfer $transfer, string $currency): ?float
    {
        $item = $transfer->item();
        if ($item instanceof Domain) {
            return $this->pricing->tldPrice((string) $item->tld, 'renew', $currency);
        }
        if ($item instanceof Service && $item->plan()) {
            $quote = $this->pricing->quote($item->plan_slug, $item->cycle, $currency);

            return isset($quote['renewal']) ? (float) $quote['renewal'] : null;
        }

        return null;
    }

    private function closeTicket(ServiceTransfer $transfer, User $staff, string $body): void
    {
        $ticket = $transfer->ticket_id ? \App\Models\Ticket::find($transfer->ticket_id) : null;
        if ($ticket) {
            try {
                $this->tickets->staffReply($ticket, $staff, $body, [], 'closed');
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** Marks pending requests past their date as expired (called when transfer lists are opened). */
    public function expireStale(): void
    {
        ServiceTransfer::where('status', 'pending')->where('expires_at', '<=', now())->get()
            ->each(function (ServiceTransfer $t) {
                $t->forceFill(['status' => 'expired', 'decided_at' => now()])->save();
                Audit::log('transfer.expired', $t, $this->meta($t), $t->from_user_id);
            });
    }

    public function label(Model $item): string
    {
        if ($item instanceof Domain) {
            return $item->name;
        }

        return mb_substr($item->name().($item->domain ? " ({$item->domain})" : ''), 0, 255);
    }

    private function close(ServiceTransfer $transfer, string $status, User $by): void
    {
        $transfer->forceFill(['status' => $status, 'decided_at' => now(), 'decided_ip' => request()?->ip(), 'decided_by_id' => $by->id])->save();
        Audit::log('transfer.'.$status, $transfer, $this->meta($transfer));
    }

    private function openFor(Model $item): bool
    {
        return ServiceTransfer::where('item_type', $this->type($item))->where('item_id', $item->id)
            ->where(fn ($q) => $q->where('status', 'awaiting_admin')->orWhere(fn ($p) => $p->where('status', 'pending')->where('expires_at', '>', now())))
            ->exists();
    }

    private function hasUnpaidInvoice(Model $item): bool
    {
        return InvoiceItem::where($this->type($item).'_id', $item->id)
            ->whereHas('invoice', fn ($q) => $q->where('status', 'unpaid'))
            ->exists();
    }

    private function type(Model $item): string
    {
        return $item instanceof Domain ? 'domain' : 'service';
    }

    private function meta(ServiceTransfer $t): array
    {
        return [
            'transfer_id' => $t->id, 'item' => $t->item_type.':'.$t->item_id, 'label' => $t->item_label,
            'from' => $t->from_email, 'to' => $t->to_email, 'status' => $t->status,
        ];
    }

    private function mail(?User $user, ServiceTransfer $transfer, string $event): void
    {
        if (! $user) {
            return;
        }
        try {
            Mail::to($user->email)->send(new ServiceTransferMail($transfer, $event, $user));
        } catch (Throwable $e) {
            report($e); // the transfer itself stands; a mail failure must not undo it
        }
    }
}
