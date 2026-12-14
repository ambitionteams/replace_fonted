<?php

namespace App\Services\Whmcs;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The WHMCS database the importer and live sync read (owner, 2026-12-14): entered by an admin at /{admin}/migrate-whmcs
 * instead of .env. A read-only MySQL user (SELECT only) is enough. Saved in site_settings; the password and the
 * WHMCS $cc_encryption_hash are encrypted and write-only (never shown, flashed or logged). The product mapping
 * (WHMCS pid => plan slug) is kept here too. When nothing is saved, the .env WHMCS_DB_* values are used as before.
 */
class WhmcsSource
{
    public const PASSWORD = 'whmcs_db_password';

    public const HASH = 'whmcs_cc_hash';

    public const MAP = 'whmcs_product_map';

    /** setting key => default */
    public const KEYS = [
        'whmcs_db_host' => 'localhost',
        'whmcs_db_port' => '3306',
        'whmcs_db_database' => '',
        'whmcs_db_username' => '',
    ];

    public function __construct(private readonly BrandService $brand) {}

    public function value(string $key): string
    {
        return trim((string) ($this->brand->saved()[$key] ?? self::KEYS[$key] ?? ''));
    }

    /** True when the admin saved a database here (it then overrides .env). */
    public function saved(): bool
    {
        return $this->value('whmcs_db_database') !== '' && $this->value('whmcs_db_username') !== '';
    }

    public function has(string $key): bool
    {
        return ! empty($this->brand->saved()[$key] ?? null);
    }

    private function secret(string $key): ?string
    {
        $saved = $this->brand->saved()[$key] ?? null;
        if (! $saved) {
            return null;
        }
        try {
            return Crypt::decryptString($saved);
        } catch (Throwable) {
            return null; // APP_KEY changed: enter it again
        }
    }

    /** @return array<int, string> WHMCS pid => plan slug, saved from the mapping table. */
    public function productMap(): array
    {
        $map = json_decode((string) ($this->brand->saved()[self::MAP] ?? ''), true);

        return is_array($map) ? collect($map)->mapWithKeys(fn ($slug, $pid) => [(int) $pid => (string) $slug])->filter()->all() : [];
    }

    /** Values for the form. Secrets are never included. */
    public function form(): array
    {
        return [
            'values' => collect(array_keys(self::KEYS))->mapWithKeys(fn ($k) => [$k => $this->value($k)])->all(),
            'password_saved' => $this->has(self::PASSWORD),
            'hash_saved' => $this->has(self::HASH),
            'saved' => $this->saved(),
        ];
    }

    public function save(array $values, ?string $password = null, ?string $hash = null): void
    {
        foreach (array_intersect_key($values, self::KEYS) as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => trim((string) $value)]);
        }
        foreach ([self::PASSWORD => $password, self::HASH => $hash] as $key => $secret) {
            if (filled($secret)) {
                SiteSetting::updateOrCreate(['key' => $key], ['value' => Crypt::encryptString($secret)]);
            }
        }
        $this->refresh();
    }

    /** @param  array<int, string>  $map  WHMCS pid => plan slug ('' = not mapped) */
    public function saveMap(array $map): void
    {
        $map = collect($map)->mapWithKeys(fn ($slug, $pid) => [(int) $pid => trim((string) $slug)])->filter()->all();
        SiteSetting::updateOrCreate(['key' => self::MAP], ['value' => json_encode($map)]);
        $this->refresh();
    }

    /** Forget the saved database (back to .env). The product mapping stays. */
    public function forget(): void
    {
        SiteSetting::whereIn('key', [...array_keys(self::KEYS), self::PASSWORD, self::HASH])->delete();
        $this->refresh();
    }

    private function refresh(): void
    {
        $this->brand->flush();
        $this->apply();
    }

    /** Puts the saved database into the whmcs connection (called at boot, after the brand). */
    public function apply(): void
    {
        $name = (string) config('whmcs.connection', 'whmcs');
        if ($map = $this->productMap()) {
            config(['whmcs.products' => $map + (array) config('whmcs.products', [])]);
        }
        if (! $this->saved()) {
            return;
        }
        config([
            "database.connections.$name.driver" => 'mysql',
            "database.connections.$name.host" => $this->value('whmcs_db_host') ?: 'localhost',
            "database.connections.$name.port" => $this->value('whmcs_db_port') ?: '3306',
            "database.connections.$name.database" => $this->value('whmcs_db_database'),
            "database.connections.$name.username" => $this->value('whmcs_db_username'),
            "database.connections.$name.password" => (string) $this->secret(self::PASSWORD),
            "database.connections.$name.unix_socket" => '',
            "database.connections.$name.options" => [\PDO::ATTR_TIMEOUT => 5], // never hang a page on a wrong host
        ]);
        if ($hash = $this->secret(self::HASH)) {
            config(['whmcs.cc_encryption_hash' => $hash]);
        }
        try {
            DB::purge($name); // a connection opened before this change must not be reused
        } catch (Throwable) {
            // the database manager is not built yet
        }
    }
}
