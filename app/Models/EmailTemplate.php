<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Admin-customized override of a built-in email template (managed at /{admin}/email-templates). */
class EmailTemplate extends Model
{
    protected $fillable = [
        'slug', 'name', 'category', 'subject', 'body', 'is_active', 'updated_by_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }
}
