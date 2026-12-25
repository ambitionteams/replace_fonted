<?php

namespace App\Support;

use App\Models\Service;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The search box above every list of the client area (owner 2026-12-25), also used by the search of the whole account.
 * Each method narrows a query that already belongs to one client; an empty search leaves it alone. Bindings only.
 */
final class ClientSearch
{
    public static function term(mixed $q): string
    {
        return is_string($q) ? mb_substr(trim($q), 0, 80) : '';
    }

    /** Ticket number (with or without #), subject or department. */
    public static function tickets(Builder|Relation $query, string $q): Builder|Relation
    {
        return $q === '' ? $query : $query->where(fn ($w) => $w->where('number', 'like', self::like(ltrim($q, '# ')))->orWhere('subject', 'like', self::like($q))
            ->orWhereIn('department', self::keys((array) config('ambition.contact.departments'), $q)));
    }

    /** Invoice number as printed, amount, status, or a product / domain on the invoice. */
    public static function invoices(Builder|Relation $query, string $q): Builder|Relation
    {
        return $q === '' ? $query : $query->where(function ($w) use ($q) {
            self::invoiceNumber($w, $q);
            $w->orWhereHas('items', fn ($i) => $i->where('description', 'like', self::like($q)));
            if (in_array($status = strtolower($q), ['paid', 'unpaid', 'cancelled', 'refunded'], true)) {
                $w->orWhere('status', $status);
            }
            self::amount($w, 'total', $q);
        });
    }

    /** Invoice number, transaction ID, amount, or the kind of movement ("Funds added", "USDT"). */
    public static function wallet(Builder|Relation $query, string $q): Builder|Relation
    {
        return $q === '' ? $query : $query->where(function ($w) use ($q) {
            $w->where(fn ($t) => $t->where('source', 'topup')->where('reference', 'like', self::like($q)))
                ->orWhereIn('source', self::keys(WalletTransaction::SOURCES, $q))
                ->orWhereIn('method', self::keys(WalletTransaction::METHODS, $q))
                ->orWhereHas('invoice', fn ($i) => $i->where(fn ($n) => self::invoiceNumber($n, $q)));
            self::amount($w, 'amount', $q);
        });
    }

    public static function domains(Builder|Relation $query, string $q): Builder|Relation
    {
        return $q === '' ? $query : $query->where('name', 'like', self::like($q));
    }

    /** Domain, username, IP address or plan name. */
    public static function services(Builder|Relation $query, string $q, User $user): Builder|Relation
    {
        if ($q === '') {
            return $query;
        }
        // Plan names come from the catalogue, so the client's own plans are compared by name.
        $plans = $user->services()->reorder()->select('plan_slug', 'group')->distinct()->get()
            ->filter(fn (Service $s) => mb_stripos($s->name(), $q) !== false)->pluck('plan_slug')->unique()->all();

        return $query->where(fn ($w) => $w->where('domain', 'like', self::like($q))->orWhere('username', 'like', self::like($q))
            ->orWhere('ip_address', 'like', self::like($q))->orWhereIn('plan_slug', $plans));
    }

    public static function quotes(Builder|Relation $query, string $q): Builder|Relation
    {
        return $q === '' ? $query : $query->where(function ($w) use ($q) {
            $w->where('number', 'like', self::like($q))->orWhere('subject', 'like', self::like($q));
            self::amount($w, 'total', $q);
        });
    }

    public static function transfers(Builder|Relation $query, string $q): Builder|Relation
    {
        return $q === '' ? $query : $query->where(fn ($w) => $w->where('item_label', 'like', self::like($q))
            ->orWhere('from_email', 'like', self::like($q))->orWhere('to_email', 'like', self::like($q)));
    }

    /** "2026-27/0042", "P-076176", "Proforma P-076176", "C-000012" or the number of an invoice brought from WHMCS. */
    private static function invoiceNumber(Builder|Relation $query, string $q): void
    {
        $query->where('number', 'like', self::like($q));
        if (preg_match('/^(?:proforma\s*|combined payment\s*)?#?\s*(?:[pc]-)?0*(\d{1,9})$/i', $q, $m)) {
            $query->orWhere('id', (int) $m[1])->orWhere('legacy_whmcs_invoice_id', (int) $m[1]);
        }
    }

    /** "675" finds 675.00 to 675.99, "675.50" only that amount; ₹, $, € and commas are ignored. */
    private static function amount(Builder|Relation $query, string $column, string $q): void
    {
        $n = preg_replace('/^(?:₹|\$|€|rs\.?|inr|usd|eur)\s*|[,\s]/iu', '', $q);
        if (is_string($n) && preg_match('/^\d{1,9}(\.\d{1,2})?$/', $n, $m)) {
            $from = (float) $n;
            $query->orWhere(fn ($w) => $w->where($column, '>=', $from - 0.001)->where($column, '<', $from + (isset($m[1]) ? 0.004 : 0.999)));
        }
    }

    /** @return list<string> the keys whose label contains the search */
    private static function keys(array $labels, string $q): array
    {
        return array_keys(array_filter($labels, fn ($label) => is_string($label) && mb_stripos($label, $q) !== false));
    }

    private static function like(string $q): string
    {
        return '%'.addcslashes($q, '%_\\').'%';
    }
}
