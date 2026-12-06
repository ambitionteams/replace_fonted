<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DnsRecord extends Model
{
    public const TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA'];

    protected $fillable = ['domain_id', 'type', 'name', 'content', 'ttl', 'priority'];

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }
}
