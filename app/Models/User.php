<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** A client account. Billing country + state decide GST place of supply (App\Services\Billing\TaxCalculator). */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // Plain properties: the #[Fillable]/#[Hidden] attributes are not read by Laravel 11.
    protected $fillable = [
        'name', 'email', 'password', 'phone', 'company', 'gstin', 'account_type', 'tax_id',
        'address_line1', 'address_line2', 'city', 'state', 'postcode', 'country',
    ];

    protected $hidden = ['password', 'legacy_password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'email_code'];

    public const ACCOUNT_TYPES = ['personal' => 'Personal', 'business' => 'Business'];

    /** Staff roles and what they may open in /admin (App\Http\Middleware\EnsureStaff). Clients have role "client". */
    public const ROLES = [
        'client' => 'Client',
        'support' => 'Support agent',
        'billing' => 'Billing',
        'admin' => 'Administrator',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'wallet_balance' => 'decimal:2',
            'email_code_expires_at' => 'datetime',
            'email_code_sent_at' => 'datetime',
        ];
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['support', 'billing', 'admin'], true);
    }

    /** Admins pass every role check. */
    public function hasRole(string ...$roles): bool
    {
        return $this->role === 'admin' || in_array($this->role, $roles, true);
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function isBusiness(): bool
    {
        return $this->account_type === 'business';
    }

    /** Wallet ledger, newest first (App\Services\Billing\WalletService writes it). */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class)->latest('id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function sshKeys(): HasMany
    {
        return $this->hasMany(SshKey::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function isIndian(): bool
    {
        return ($this->country ?: 'IN') === 'IN';
    }

    /** True when the address has what a GST invoice needs. */
    public function hasBillingAddress(): bool
    {
        return filled($this->address_line1) && filled($this->city) && filled($this->postcode) && filled($this->country)
            && (! $this->isIndian() || array_key_exists((string) $this->state, config('billing.states')));
    }

    public function stateName(): ?string
    {
        return $this->isIndian() ? (config('billing.states')[$this->state] ?? null) : $this->state;
    }

    /** Snapshot printed on invoices (an address change later must not rewrite old invoices). */
    public function billingSnapshot(): array
    {
        return [
            'name' => $this->name,
            'company' => $this->company,
            'gstin' => $this->gstin,
            'tax_id' => $this->tax_id,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => array_values(array_filter([
                $this->address_line1, $this->address_line2,
                trim($this->city.' '.$this->postcode), $this->stateName(),
                config('countries')[$this->country] ?? $this->country,
            ])),
            'country' => $this->country,
            'state' => $this->state,
        ];
    }
}
