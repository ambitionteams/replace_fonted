<?php

namespace App\Models;

use App\Services\Brand\BrandService;
use Illuminate\Database\Eloquent\Model;

class SiteSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected static function booted(): void
    {
        static::saved(fn () => app(BrandService::class)->flush());
        static::deleted(fn () => app(BrandService::class)->flush());
    }
}
