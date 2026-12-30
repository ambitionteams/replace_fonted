<?php

namespace App\Services\Orders;

use App\Models\Domain;
use App\Models\InvoiceItem;
use App\Models\Order;
use App\Models\Service;
use App\Support\WhmcsSync;
use Illuminate\Validation\ValidationException;

/**
 * Owner 2026-12-30, like WHMCS: payment first, then the order is accepted, only then a service or domain in it becomes active.
 * Only an automatic set-up (hosting, VPS, email with a server module) skips the Accept click, never the payment; domains always
 * wait for Accept. The models check this on every change of status, so no page, bulk action or later code can go around it.
 */
final class OrderGate
{
    private static int $allowed = 0;

    /** Why this item cannot become active now, null when it can. $automatic: the paid set-up by the system itself. */
    public static function reason(Service|Domain $item, bool $automatic = false): ?string
    {
        $order = $item->order_id ? Order::find($item->order_id) : null;
        if (! $order) {
            // Its order was deleted: still nothing for free.
            $lines = InvoiceItem::where($item instanceof Domain ? 'domain_id' : 'service_id', $item->id)->whereIn('kind', ['new_service', 'new_domain']);
            $unpaid = (clone $lines)->exists() && ! $lines->whereHas('invoice', fn ($q) => $q->whereIn('status', ['paid', 'partially_refunded']))->exists();

            return $unpaid ? 'This was never paid: record the payment on its invoice first.' : null;
        }
        if ($order->status === 'active' || ($order->legacy_whmcs_order_id && ! WhmcsSync::closed())) {
            return null; // accepted, or WHMCS still decides about it
        }
        if (in_array($order->status, ['cancelled', 'fraud'], true)) {
            return "Please accept the order first. Order {$order->number} is {$order->status}: set it back to pending, then accept it.";
        }
        if ($order->awaitsPayment()) {
            return "Please accept the order first. Order {$order->number} is not paid yet: record the payment on its invoice, then accept it.";
        }

        return $automatic ? null : "Please accept the order first (order {$order->number}).";
    }

    /** Runs a change the system may make itself: a set-up after payment, a paid renewal, an order put back as it was. */
    public static function allow(callable $change): mixed
    {
        self::$allowed++;
        try {
            return $change();
        } finally {
            self::$allowed--;
        }
    }

    /** Called by the models before an update. */
    public static function guard(Service|Domain $item): void
    {
        if (self::$allowed > 0 || ! $item->isDirty('status') || $item->status !== 'active') {
            return;
        }
        // A service that was live and got suspended may run again.
        if ($item instanceof Service && $item->getOriginal('status') === 'suspended' && $item->getOriginal('activated_at')) {
            return;
        }
        if ($reason = self::reason($item)) {
            throw ValidationException::withMessages(['status' => $reason]);
        }
    }
}
