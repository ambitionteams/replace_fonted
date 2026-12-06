<?php

namespace App\Models;

use App\Models\Concerns\FlushesPricingCache;
use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    use FlushesPricingCache;

    protected $fillable = [
        'code', 'name', 'symbol', 'locale', 'decimals', 'exchange_rate',
        'tax_label', 'is_default', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'decimals' => 'integer',
            'exchange_rate' => 'float',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
