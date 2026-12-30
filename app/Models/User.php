<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    protected $hidden = ['password', 'legacy_password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'email_code', 'support_pin'];

    public const ACCOUNT_TYPES = ['personal' => 'Personal', 'business' => 'Business'];

    /** Staff roles and what they may open in /admin (App\Http\Middleware\EnsureStaff). Clients have role "client". */
    public const ROLES = [
        'client' => 'Client',
        'support' => 'Support agent',
        'billing' => 'Billing',
        'admin' => 'Administrator',
        'staff' => 'Staff (custom role)',
    ];

    /** users.role values that mean "staff" (the staff role itself, with its permissions, is users.staff_role_id). */
    public const STAFF_ROLES = ['support', 'billing', 'admin', 'staff'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'email_two_factor_at' => 'datetime',
            'wallet_balance' => 'decimal:2',
            'email_code_expires_at' => 'datetime',
            'email_code_sent_at' => 'datetime',
            'staff_disabled_at' => 'datetime',
        ];
    }

    /** Two-step sign-in with a 6-digit code emailed at every login (clients; admin can switch it on or off). */
    public function hasEmailTwoFactor(): bool
    {
        return $this->email_two_factor_at !== null;
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    /** Keeps staff_role_id in step when users.role is set directly (admin:user, older code): admin => Administrator, … */
    protected static function booted(): void
    {
        // Every client gets a support PIN and a client number ("Client #1234") when the account is created.
        static::creating(function (User $user) {
            if (! in_array($user->role, self::STAFF_ROLES, true) && blank($user->support_pin)) {
                $user->support_pin = self::newSupportPin();
            }
        });
        static::created(function (User $user) {
            if (! in_array($user->role, self::STAFF_ROLES, true) && $user->client_number === null) {
                $user->assignClientNumber();
            }
        });
        // A staff account turned into a client gets its PIN and client number then.
        static::updating(function (User $user) {
            if ($user->isDirty('role') && ! in_array($user->role, self::STAFF_ROLES, true) && blank($user->support_pin)) {
                $user->support_pin = self::newSupportPin();
            }
        });
        static::updated(function (User $user) {
            if ($user->wasChanged('role') && ! in_array($user->role, self::STAFF_ROLES, true) && $user->client_number === null) {
                $user->assignClientNumber();
            }
        });

        static::saving(function (User $user) {
            if (! $user->isDirty('role') || $user->isDirty('staff_role_id')) {
                return;
            }
            if (! in_array($user->role, self::STAFF_ROLES, true)) {
                $user->staff_role_id = null;
            } elseif ($user->role !== 'staff') {
                $user->staff_role_id = StaffRole::forLegacy($user->role)?->id;
            }
            $user->unsetRelation('staffRole');
        });
    }

    /** A staff member with access to /admin (a disabled staff account is treated like a client). */
    public function isStaff(): bool
    {
        return in_array($this->role, self::STAFF_ROLES, true) && $this->staff_disabled_at === null;
    }

    public function isAdministrator(): bool
    {
        return $this->isStaff() && $this->role === 'admin';
    }

    public function staffRole(): BelongsTo
    {
        return $this->belongsTo(StaffRole::class);
    }

    /** The staff role in force: the assigned one, else the system role matching an old users.role value. */
    public function effectiveStaffRole(): ?StaffRole
    {
        if (! $this->isStaff()) {
            return null;
        }
        if (! $this->relationLoaded('staffRole') || ($this->staffRole === null && $this->staff_role_id === null)) {
            $this->setRelation('staffRole', $this->staff_role_id ? StaffRole::find($this->staff_role_id) : StaffRole::forLegacy($this->role));
        }

        return $this->staffRole;
    }

    public function staffRoleName(): string
    {
        return $this->effectiveStaffRole()?->name ?? (self::ROLES[$this->role] ?? 'Staff');
    }

    /** @return list<string> the permissions this user holds (Administrators: all; clients: none). */
    public function permissions(): array
    {
        if ($this->isAdministrator()) {
            return Permissions::all();
        }

        return $this->effectiveStaffRole()?->grants() ?? [];
    }

    public function hasPermission(string $permission): bool
    {
        return $this->isAdministrator() || in_array($permission, $this->permissions(), true);
    }

    public function hasAnyPermission(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Back-compat role check, now read through permissions: 'admin' = an Administrator, 'billing' / 'support' = the
     * permission in config('permissions.legacy'), a dotted name = that permission. True when any one matches.
     */
    public function hasRole(string ...$roles): bool
    {
        if (! $this->isStaff()) {
            return in_array($this->role, $roles, true);
        }
        foreach ($roles as $role) {
            $permission = str_contains($role, '.') ? $role : config('permissions.legacy.'.$role);
            if ($role === 'admin' ? $this->isAdministrator() : ($permission ? $this->hasPermission($permission) : $this->role === $role)) {
                return true;
            }
        }

        return $this->isAdministrator();
    }

    /** "Client #1234" (WHMCS-style client ID), or null for a staff-only account. */
    public function clientLabel(): ?string
    {
        return $this->client_number ? 'Client #'.$this->client_number : null;
    }

    /**
     * Gives this account the next client number (highest + 1). The highest number is read with a locking read and
     * the unique index is the final guard: on a clash (two sign-ups at the same moment) it reads again and retries.
     */
    public function assignClientNumber(): int
    {
        for ($try = 0; ; $try++) {
            $next = (int) static::query()->lockForUpdate()->max('client_number') + 1 + $try;
            try {
                static::query()->whereKey($this->getKey())->update(['client_number' => $next]);
                $this->forceFill(['client_number' => $next])->syncOriginalAttribute('client_number');

                return $next;
            } catch (UniqueConstraintViolationException $e) {
                if ($try >= 9) {
                    throw $e;
                }
            }
        }
    }

    /** A random 6-digit support PIN (100000-999999) no other account holds; easy patterns (111111, 123456) are avoided. */
    public static function newSupportPin(): string
    {
        do {
            $pin = (string) random_int(100000, 999999);
            $easy = count(array_unique(str_split($pin))) === 1 || str_contains('0123456789', $pin) || str_contains('9876543210', $pin);
        } while ($easy || static::query()->where('support_pin', $pin)->exists());

        return $pin;
    }

    /** New PIN for the client (the old one stops working at once). Returns the new PIN. */
    public function regenerateSupportPin(): string
    {
        for ($try = 0; ; $try++) {
            try {
                $this->forceFill(['support_pin' => self::newSupportPin()])->save();

                return $this->support_pin;
            } catch (UniqueConstraintViolationException $e) {
                if ($try >= 4) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Staff search, shared by the client list, the header search and the order client picker: name, email, company,
     * GSTIN, phone or domain (partial), client number / WHMCS client id ("1234" or "#1234") and support PIN (exact).
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.$term.'%';
        $number = preg_match('/^(?:client\s*)?#?\s*(\d{1,12})$/i', $term, $m) ? (int) $m[1] : null;

        return $query->where(function (Builder $w) use ($term, $like, $number) {
            $w->where('email', 'like', $like)->orWhere('name', 'like', $like)->orWhere('company', 'like', $like)
                ->orWhere('gstin', 'like', $like)->orWhere('phone', 'like', $like)
                // One pass over each table (IN subquery), not a correlated EXISTS per client row: stays fast at 50k+ services.
                ->orWhereIn('id', Domain::query()->select('user_id')->where('name', 'like', $like))
                ->orWhereIn('id', Service::query()->select('user_id')->whereNotNull('domain')->where('domain', 'like', $like));
            if ($number !== null) {
                $w->orWhere('client_number', $number)->orWhere('legacy_whmcs_client_id', $number);
            }
            if (preg_match('/^\d{6}$/', $term)) {
                $w->orWhere('support_pin', $term);
            }
        });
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

    /** MCP access tokens for AI assistants (personal + OAuth apps). */
    public function mcpTokens(): HasMany
    {
        return $this->hasMany(McpToken::class);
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

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /** Active, enabled Administrators (at least one must always remain). */
    public static function activeAdministrators(): \Illuminate\Database\Eloquent\Builder
    {
        return static::query()->where('role', 'admin')->where('status', 'active')->whereNull('staff_disabled_at');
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
            'client_number' => $this->client_number,
            'name' => $this->name,
            'company' => $this->company,
            'gstin' => $this->gstin,
            'tax_id' => $this->tax_id,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => array_values(array_filter([
                $this->address_line1, $this->address_line2,
                implode(', ', array_filter([$this->city, $this->stateName(), $this->postcode])), // "Navi Mumbai, Maharashtra, 400614"
                config('countries')[$this->country] ?? $this->country,
            ])),
            'country' => $this->country,
            'state' => $this->state,
        ];
    }
}
