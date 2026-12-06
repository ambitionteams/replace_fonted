<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Models\Concerns\FlushesPricingCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostingPlanPrice extends Model
{
    use FlushesPricingCache;

    protected $fillable = [
        'hosting_plan_id', 'currency_code', 'billing_cycle',
        'price', 'renewal_price', 'list_price', 'setup_fee',
    ];

    protected function casts(): array
    {
        return [
            'billing_cycle' => BillingCycle::class,
            'price' => 'float',
            'renewal_price' => 'float',
            'list_price' => 'float',
            'setup_fee' => 'float',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(HostingPlan::class, 'hosting_plan_id');
    }
}
