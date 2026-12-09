<?php

namespace App\Models;

use App\Models\Concerns\FlushesPricingCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DomainTld extends Model
{
    use FlushesPricingCache;

    protected $fillable = [
        'tld', 'category', 'is_featured', 'is_promo', 'min_years', 'max_years',
        'epp_required', 'is_active', 'sort_order', 'auto_purchase',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'is_promo' => 'boolean',
            'epp_required' => 'boolean',
            'is_active' => 'boolean',
            'auto_purchase' => 'boolean',
            'min_years' => 'integer',
            'max_years' => 'integer',
        ];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(DomainTldPrice::class);
    }
}
