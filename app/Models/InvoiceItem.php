<?php

namespace App\Models;

use App\Enums\BillingCycle;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class InvoiceItem extends Model
{
    protected $fillable = ['invoice_id', 'kind', 'service_id', 'domain_id', 'description', 'sac', 'amount', 'meta'];

    protected $casts = ['amount' => 'decimal:2', 'meta' => 'array'];

    /** The column holds 255 characters: a very long domain in the text is cut, never an error page. */
    protected function description(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value === null ? null : mb_substr($value, 0, 255));
    }

    /** A web address inside a line (WHMCS staff often pasted payment screenshot links there). */
    public const LINK = '~(?:https?://|www\.)[^\s<>"\']+~i';

    /** Lines with a web address, for queries (the PHP check is LINK). */
    public static function scopeWithLink($query)
    {
        return $query->where(fn ($w) => $w->where('description', 'like', '%http://%')->orWhere('description', 'like', '%https://%')->orWhere('description', 'like', '%www.%'));
    }

    /** @return list<string> */
    public function links(): array
    {
        preg_match_all(self::LINK, (string) $this->description, $m);

        return array_values(array_unique(array_map(fn ($u) => rtrim($u, '.,;)'), $m[0])));
    }

    /** The description with any web address taken out, and its period: what clients see on the invoice, PDF and emails. */
    public function publicDescription(): string
    {
        $text = trim(preg_replace(['~\s*'.trim(self::LINK, '~i').'~i', '~\s{2,}~', '~[\s:\-–|,]+$~u'], ['', ' ', ''], (string) $this->description) ?? '');

        return ($text !== '' ? $text : 'Item').$this->period();
    }

    /**
     * " (30/12/2026 - 29/01/2027)": what the line pays for, as WHMCS prints it (owner 2026-12-30). A renewal carries its dates in
     * `meta`; a new service or domain runs from the payment (from the invoice date while unpaid). A line with typed dates, a WHMCS
     * line and lines that are not for a period get nothing added.
     */
    public function period(): string
    {
        $meta = $this->meta ?? [];
        if (($meta['typed'] ?? false) || ($meta['setup'] ?? false) || preg_match('~\d{1,2}/\d{1,2}/\d{4}~', (string) $this->description)) {
            return '';
        }
        $print = fn ($from, $until) => ' ('.$from->format('d/m/Y').' - '.$until->format('d/m/Y').')';
        if (isset($meta['from'], $meta['until'])) {
            return $print(Carbon::parse($meta['from']), Carbon::parse($meta['until']));
        }
        $months = match ($this->kind) {
            'new_service' => BillingCycle::tryFrom((string) ($meta['cycle'] ?? ''))?->months(),
            'new_domain' => isset($meta['years']) ? 12 * max(1, (int) $meta['years']) : null,
            default => null,
        };
        $start = $months && ! $this->invoice?->legacy_whmcs_invoice_id ? ($this->invoice?->paid_at ?? $this->invoice?->created_at) : null;
        if (! $start) {
            return '';
        }
        $start = $start->copy()->timezone('Asia/Kolkata');

        return $print($start, $start->copy()->addMonthsNoOverflow($months)->subDay());
    }

    /** Only a web address and nothing to pay: a staff note, hidden from the client's invoice. */
    public function isStaffNote(): bool
    {
        return $this->links() !== [] && abs((float) $this->amount) < 0.005
            && trim(preg_replace('~'.trim(self::LINK, '~i').'~i', '', (string) $this->description) ?? '', " \t\n\r:-–|,.") === '';
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }
}
