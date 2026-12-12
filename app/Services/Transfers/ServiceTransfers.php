<?php

namespace App\Services\Transfers;

use App\Mail\ServiceTransferMail;
use App\Models\Domain;
use App\Models\InvoiceItem;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Moves a service or domain to another registered client account (owner, 2026-12-12):
 * the owner asks (confirmed with an emailed 6-digit code), the recipient accepts in their own client area, then the
 * record changes owner. Invoices already raised stay with the old owner (GST record); the next renewal bills the new
 * owner. Blocked while the item has an unpaid invoice or an open transfer. Every step is audited and kept in
 * service_transfers for good.
 */
class ServiceTransfers
{
    public function __construct(private readonly BillingService $billing) {}

    /** Items the user may send: active services and active domains. Keys look like "service:12" / "domain:4". */
    public function transferable(User $user): Collection
    {
        $services = $user->services()->where('status', 'active')->latest('id')->get()
            ->mapWithKeys(fn (Service $s) => ['service:'.$s->id => $this->label($s)]);
        $domains = $user->domains()->where('status', 'active')->orderBy('name')->get()
            ->mapWithKeys(fn (Domain $d) => ['domain:'.$d->id => 'Domain — '.$d->name]);

        return $services->merge($domains);
    }

    /**
     * Checks a request without saving it. Throws a ValidationException (field "item" or "email") when it cannot go ahead.
     *
     * @return array{0: Service|Domain, 1: User}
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
        if ($item->currency && $item->currency !== $this->billing->currencyFor($to)) {
            throw ValidationException::withMessages(['email' => 'That account is billed in a different currency. Contact support and we will move it for you.']);
        }

        return [$item, $to];
    }

    public function request(User $from, string $key, string $email, ?string $note = null): ServiceTransfer
    {
        [$item, $to] = $this->check($from, $key, $email);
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
        ]);
        Audit::log('transfer.requested', $item, $this->meta($transfer));
        $this->mail($to, $transfer, 'requested');

        return $transfer;
    }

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

            $item->forceFill(['user_id' => $by->id])->save();
            $locked->forceFill(['status' => 'accepted', 'decided_at' => now(), 'decided_ip' => request()?->ip(), 'decided_by_id' => $by->id])->save();
            Audit::log('transfer.accepted', $item, $this->meta($locked));
            $transfer->setRawAttributes($locked->getAttributes());

            return null;
        });

        if (! $error) {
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

        return $item->name().($item->domain ? " ({$item->domain})" : '');
    }

    private function close(ServiceTransfer $transfer, string $status, User $by): void
    {
        $transfer->forceFill(['status' => $status, 'decided_at' => now(), 'decided_ip' => request()?->ip(), 'decided_by_id' => $by->id])->save();
        Audit::log('transfer.'.$status, $transfer, $this->meta($transfer));
    }

    private function openFor(Model $item): bool
    {
        return ServiceTransfer::open()->where('item_type', $this->type($item))->where('item_id', $item->id)->exists();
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
