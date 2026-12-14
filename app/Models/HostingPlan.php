<?php

namespace App\Models;

use App\Models\Concerns\FlushesPricingCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HostingPlan extends Model
{
    use FlushesPricingCache;

    protected $fillable = [
        'group', 'slug', 'name', 'tagline', 'specs', 'features', 'resources', 'free_domain', 'default_cycle',
        'is_featured', 'is_active', 'sort_order', 'legacy_whmcs_pid', 'server_module', 'server_package', 'server_id',
    ];

    protected function casts(): array
    {
        return [
            'specs' => 'array',
            'features' => 'array',
            'resources' => 'array',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** The WHM / DirectAdmin server new accounts of this plan are created on (null = any active server with space). */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(HostingPlanPrice::class);
    }
}
