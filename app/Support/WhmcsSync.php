<?php

namespace App\Support;

use App\Models\ImportRun;
use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use Illuminate\Database\Eloquent\Builder;

/**
 * WHMCS live sync (owner, 2026-12-14): while the old WHMCS still runs, `whmcs:sync` re-runs the idempotent import every
 * N minutes, so clients, services, domains, invoices, payments and tickets changed in WHMCS follow here. Switched at
 * /{admin}/migrate-whmcs (site_settings whmcs_sync + whmcs_sync_minutes).
 *
 * While it is on, WHMCS is the master for the records it imported: our renewal invoices, reminders, overdue suspension
 * and domain expiry skip every row with a legacy_whmcs_* id (WHMCS bills and suspends those), so nothing is billed or
 * suspended twice. Switch it off on the day WHMCS is closed; from then on this app runs everything.
 */
final class WhmcsSync
{
    /** Minutes between two syncs => label. */
    public const INTERVALS = [15 => 'Every 15 minutes', 30 => 'Every 30 minutes', 60 => 'Every hour', 180 => 'Every 3 hours', 360 => 'Every 6 hours', 1440 => 'Once a day'];

    public static function enabled(): bool
    {
        return filter_var(app(BrandService::class)->saved()['whmcs_sync'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public static function minutes(): int
    {
        $minutes = (int) (app(BrandService::class)->saved()['whmcs_sync_minutes'] ?? 60);

        return isset(self::INTERVALS[$minutes]) ? $minutes : 60;
    }

    public static function set(bool $on, int $minutes): void
    {
        SiteSetting::updateOrCreate(['key' => 'whmcs_sync'], ['value' => $on ? '1' : '0']);
        SiteSetting::updateOrCreate(['key' => 'whmcs_sync_minutes'], ['value' => (string) $minutes]);
    }

    public static function lastRun(): ?ImportRun
    {
        return ImportRun::where('dry_run', false)->where('options->sync', true)->latest('id')->first();
    }

    /** An import or sync started in the last hour that has not finished. */
    public static function busy(): bool
    {
        return ImportRun::where('status', 'running')->where('started_at', '>', now()->subHour())->exists();
    }

    /** "Sync now" from the admin: the scheduler (whmcs:sync, every minute) picks it up in its own process. */
    public static function request(): void
    {
        SiteSetting::updateOrCreate(['key' => 'whmcs_sync_requested'], ['value' => now()->toIso8601String()]);
    }

    public static function requested(): bool
    {
        $at = app(BrandService::class)->saved()['whmcs_sync_requested'] ?? null;
        $last = self::lastRun();

        return $at !== null && (! $last || $last->started_at->lt(\Illuminate\Support\Carbon::parse($at)));
    }

    /** Nothing running, and "Sync now" was pressed or the sync is on and its interval has passed. */
    public static function due(): bool
    {
        if (self::busy()) {
            return false;
        }
        if (self::requested()) {
            return true;
        }
        $last = self::lastRun();

        return self::enabled() && (! $last || $last->started_at->lte(now()->subMinutes(self::minutes())->addSeconds(30)));
    }

    /** Leaves out rows WHMCS still bills (legacy id set) while the sync is on; no change once it is off. */
    public static function onlyOurs(Builder $query, string $column): Builder
    {
        return $query->when(self::enabled(), fn ($q) => $q->whereNull($column));
    }
}
