<?php

namespace App\Support;

use App\Models\ImportRun;
use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * WHMCS live sync (owner, 2026-12-14): while the old WHMCS still runs, `whmcs:sync` re-runs the idempotent import every
 * N minutes, so clients, services, domains, invoices, payments and tickets changed in WHMCS follow here. Switched at
 * /{admin}/migrate-whmcs (site_settings whmcs_sync + whmcs_sync_minutes).
 *
 * Until staff press "WHMCS is closed" there (site_settings whmcs_closed), WHMCS stays the master for every record it
 * imported, whether the sync is on or off: our renewal invoices, reminders, overdue suspension, domain expiry and mass
 * mail skip every row with a legacy_whmcs_* id, so imported clients get no email from this app and nothing is billed or
 * suspended twice (owner, 2026-12-14: clients do not know the new site yet). Closing WHMCS also switches the sync off.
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

    /**
     * Where an incremental sync starts: the oldest of the latest finished (non-dry) runs that covered each step, one day
     * back (WHMCS stores local time and a run takes a while). Null = some step was never brought over: read everything.
     */
    public static function since(): ?\Illuminate\Support\Carbon
    {
        $runs = ImportRun::where('dry_run', false)->where('status', 'completed')->latest('id')->limit(200)->get(['id', 'options', 'started_at'])
            ->filter(fn (ImportRun $r) => (int) ($r->options['version'] ?? 1) >= \App\Services\Whmcs\WhmcsImporter::VERSION); // an older import: read all once more
        $oldest = null;
        foreach (\App\Services\Whmcs\WhmcsImporter::STEPS as $step) {
            $run = $runs->first(fn (ImportRun $r) => in_array($step, (array) ($r->options['steps'] ?? []), true));
            if (! $run || ! $run->started_at) {
                return null;
            }
            $oldest = $oldest && $oldest->lt($run->started_at) ? $oldest : $run->started_at;
        }
        if ($oldest?->isFuture()) {
            $oldest = now(); // a run saved with a clock / timezone ahead of ours
        }

        return $oldest?->copy()->subDay();
    }

    /** Minutes without a finished batch after which a run counts as stopped (closed terminal, killed process). */
    public const STOPPED_AFTER = 10;

    /** An import or sync started in the last hour that has not finished. */
    public static function busy(): bool
    {
        return self::running() !== null;
    }

    private static function running(): ?ImportRun
    {
        // A run dated in the future (saved under another clock or timezone) is not running now.
        return ImportRun::where('status', 'running')->where('started_at', '>', now()->subHour())->where('started_at', '<=', now()->addMinutes(5))->latest('id')->get()
            ->first(fn (ImportRun $r) => ! ($seen = Cache::get(self::seenKey($r))) || $seen >= now()->subMinutes(self::STOPPED_AFTER)->timestamp);
    }

    /** What staff read when a second run is refused. */
    public static function busyMessage(): string
    {
        $run = self::running();

        return 'An import is already running'.($run ? " (run #{$run->id}, started ".$run->started_at->timezone('Asia/Kolkata')->format('H:i').' IST)' : '').'. Wait for it to finish. '
            .'If it was stopped half way, try again '.($run?->dry_run ? 'an hour after its start' : 'in '.self::STOPPED_AFTER.' minutes').'.';
    }

    /** Called after every batch: a run that stops calling was stopped. Not in a dry run, whose writes are rolled back. */
    public static function seen(ImportRun $run): void
    {
        $run->dry_run || Cache::put(self::seenKey($run), now()->timestamp, 7200);
    }

    private static function seenKey(ImportRun $run): string
    {
        return 'whmcs-import-seen.'.$run->id;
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

        return $at !== null && (! $last || $last->started_at->isFuture() || $last->started_at->lt(\Illuminate\Support\Carbon::parse($at)));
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

        // A last run dated in the future (moved server, clock or timezone change) must not hold the sync back for hours.
        return self::enabled() && (! $last || $last->started_at->isFuture() || $last->started_at->lte(now()->subMinutes(self::minutes())->addSeconds(30)));
    }

    /** Staff pressed "WHMCS is closed": this app now bills, reminds, suspends and emails imported clients too. */
    public static function closed(): bool
    {
        return filter_var(app(BrandService::class)->saved()['whmcs_closed'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public static function close(bool $closed): void
    {
        SiteSetting::updateOrCreate(['key' => 'whmcs_closed'], ['value' => $closed ? '1' : '0']);
        if ($closed) {
            SiteSetting::updateOrCreate(['key' => 'whmcs_sync'], ['value' => '0']);
            self::settleImported();
        }
    }

    /** What the imported records need the day this app takes over, so clients are not mailed or blocked over old WHMCS matters. */
    private static function settleImported(): void
    {
        // Already overdue in WHMCS, which sent its own notices: no overdue mail and no staff alert for each of them on day one.
        $old = fn () => \App\Models\Invoice::whereNotNull('legacy_whmcs_invoice_id')->where('status', 'unpaid')->whereDate('due_at', '<=', today());
        $old()->whereNull('overdue_notified_at')->update(['overdue_notified_at' => now()]);
        $old()->whereNull('overdue_alerted_at')->update(['overdue_alerted_at' => now()]);

        // Left on Pending in WHMCS although what was ordered runs: accepted, else its domains could never become active again.
        \App\Models\Order::whereNotNull('legacy_whmcs_order_id')->whereIn('status', ['pending', 'paid'])
            ->where(fn ($q) => $q->whereHas('services', fn ($s) => $s->whereIn('status', ['active', 'suspended']))
                ->orWhereHas('domains', fn ($d) => $d->whereIn('status', ['active', 'expired'])))
            ->update(['status' => 'active', 'accepted_at' => now()]);

        // Ordered in WHMCS, not paid yet: a payment that arrives here is announced to the team like any other order.
        \App\Models\Order::whereNotNull('legacy_whmcs_order_id')->where('status', 'pending')
            ->whereHas('invoices', fn ($q) => $q->where('status', 'unpaid'))->update(['paid_alerted_at' => null]);
    }

    /** Leaves out rows imported from WHMCS (legacy id set) until WHMCS is closed; no change for anything made here. */
    public static function onlyOurs(Builder $query, string $column): Builder
    {
        return $query->when(! self::closed(), fn ($q) => $q->whereNull($column));
    }
}
