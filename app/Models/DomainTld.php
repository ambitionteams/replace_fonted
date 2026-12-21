<?php

namespace App\Models;

use App\Models\Concerns\FlushesPricingCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DomainTld extends Model
{
    use FlushesPricingCache;

    protected $fillable = [
        'tld', 'category', 'is_featured', 'is_promo', 'min_years', 'max_years', 'sale_years',
        'epp_required', 'is_active', 'sort_order', 'auto_purchase', 'registrar_id',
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
            'sale_years' => 'array',
        ];
    }

    /** Terms staff can tick per extension on Admin > Domain pricing (owner 2026-12-21). */
    public const YEAR_CHOICES = [1, 2, 3, 4, 5, 10];

    /**
     * Years a new registration can be bought for, shortest first. $saleYears = the ticked terms (null = every choice
     * from $min to $max, the rule before terms could be ticked).
     *
     * @return list<int>
     */
    public static function yearsFrom(?array $saleYears, int $min = 1, int $max = 10): array
    {
        $years = array_values(array_unique(array_filter(array_map('intval', $saleYears ?? []), fn (int $y) => $y >= 1 && $y <= 10)));
        if (! $years) {
            $min = max(1, $min);
            $years = array_values(array_filter(self::YEAR_CHOICES, fn (int $y) => $y >= $min && $y <= max($min, $max)));
            $years = $years ?: [$min];
        }
        sort($years);

        return $years;
    }

    public function saleYears(): array
    {
        return self::yearsFrom($this->sale_years, (int) $this->min_years, (int) $this->max_years);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(DomainTldPrice::class);
    }

    /** Registrar this extension's orders go to (owner 2026-12-14); null = the registrar whose TLD list has it, else the default. */
    public function registrar(): BelongsTo
    {
        return $this->belongsTo(Registrar::class);
    }
}
