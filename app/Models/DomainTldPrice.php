<?php

namespace App\Models;

use App\Models\Concerns\FlushesPricingCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DomainTldPrice extends Model
{
    use FlushesPricingCache;

    protected $fillable = ['domain_tld_id', 'currency_code', 'register', 'renew', 'transfer', 'restore'];

    protected function casts(): array
    {
        return [
            'register' => 'float',
            'renew' => 'float',
            'transfer' => 'float',
            'restore' => 'float',
        ];
    }

    public function tld(): BelongsTo
    {
        return $this->belongsTo(DomainTld::class, 'domain_tld_id');
    }
}
