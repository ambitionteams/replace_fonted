<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DnsRecord extends Model
{
    public const TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA', 'NS'];

    /** Types Cloudflare can proxy (orange cloud). */
    public const PROXYABLE = ['A', 'AAAA', 'CNAME'];

    public const TTLS = [1 => 'Auto', 60 => '1 min', 300 => '5 min', 600 => '10 min', 1800 => '30 min', 3600 => '1 hour', 14400 => '4 hours', 43200 => '12 hours', 86400 => '1 day'];

    protected $fillable = ['domain_id', 'type', 'name', 'content', 'ttl', 'priority', 'proxied', 'remote_id'];

    protected $casts = ['proxied' => 'boolean', 'ttl' => 'integer', 'priority' => 'integer'];

    /** Fully qualified name: "www" on example.in -> "www.example.in". */
    public function fqdn(string $zone): string
    {
        return $this->name === '@' || $this->name === '' ? $zone : $this->name.'.'.$zone;
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }
}
