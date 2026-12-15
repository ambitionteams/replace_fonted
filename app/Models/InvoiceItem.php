<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    protected $fillable = ['invoice_id', 'kind', 'service_id', 'domain_id', 'description', 'sac', 'amount', 'meta'];

    protected $casts = ['amount' => 'decimal:2', 'meta' => 'array'];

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

    /** The description with any web address taken out: what clients see on the invoice, PDF and emails. */
    public function publicDescription(): string
    {
        $text = trim(preg_replace(['~\s*'.trim(self::LINK, '~i').'~i', '~\s{2,}~', '~[\s:\-–|,]+$~u'], ['', ' ', ''], (string) $this->description) ?? '');

        return $text !== '' ? $text : 'Item';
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
