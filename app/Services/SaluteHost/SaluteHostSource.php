<?php

namespace App\Services\SaluteHost;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The SaluteHost database (owner 2026-12-16: the owner's other Laravel site, on the same server in another cPanel account).
 * Administrators only read it at /{admin}/salutehost: a MySQL user with SELECT privilege only, created in the SaluteHost
 * cPanel, entered on that page. Saved in site_settings; the password is encrypted and write-only (never shown, flashed or
 * logged). Every session on the connection is also forced read-only (SET SESSION TRANSACTION READ ONLY).
 */
class SaluteHostSource
{
    public const CONNECTION = 'salutehost';

    public const PASSWORD = 'salutehost_db_password';

    /** setting key => default */
    public const KEYS = [
        'salutehost_db_host' => 'localhost',
        'salutehost_db_port' => '3306',
        'salutehost_db_database' => '',
        'salutehost_db_username' => '',
    ];

    public function __construct(private readonly BrandService $brand) {}

    public function value(string $key): string
    {
        return trim((string) ($this->brand->saved()[$key] ?? self::KEYS[$key] ?? ''));
    }

    public function saved(): bool
    {
        return $this->value('salutehost_db_database') !== '' && $this->value('salutehost_db_username') !== '';
    }

    /** A connection to read: the saved database, or one defined in config (tests). */
    public function ready(): bool
    {
        return $this->saved() || config('database.connections.'.self::CONNECTION) !== null;
    }

    /** Values for the form. The password is never included. */
    public function form(): array
    {
        return [
            'values' => collect(array_keys(self::KEYS))->mapWithKeys(fn ($k) => [$k => $this->value($k)])->all(),
            'password_saved' => ! empty($this->brand->saved()[self::PASSWORD] ?? null),
            'saved' => $this->saved(),
        ];
    }

    public function save(array $values, ?string $password = null): void
    {
        foreach (array_intersect_key($values, self::KEYS) as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => trim((string) $value)]);
        }
        if (filled($password)) {
            SiteSetting::updateOrCreate(['key' => self::PASSWORD], ['value' => Crypt::encryptString($password)]);
        }
        $this->brand->flush();
    }

    public function forget(): void
    {
        SiteSetting::whereIn('key', [...array_keys(self::KEYS), self::PASSWORD])->delete();
        $this->brand->flush();
    }

    /** Puts the saved database into the salutehost connection (called only by the SaluteHost page, never at boot). */
    public function apply(): void
    {
        if (! $this->saved()) {
            return;
        }
        $password = null;
        try {
            $password = ($saved = $this->brand->saved()[self::PASSWORD] ?? null) ? Crypt::decryptString($saved) : null;
        } catch (Throwable) {
            // APP_KEY changed: enter the password again
        }
        config(['database.connections.'.self::CONNECTION => [
            'driver' => 'mysql',
            'host' => $this->value('salutehost_db_host') ?: 'localhost',
            'port' => $this->value('salutehost_db_port') ?: '3306',
            'database' => $this->value('salutehost_db_database'),
            'username' => $this->value('salutehost_db_username'),
            'password' => (string) $password,
            'unix_socket' => '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => false,
            'options' => [
                \PDO::ATTR_TIMEOUT => 5, // never hang the page on a wrong host
                1002 => 'SET SESSION TRANSACTION READ ONLY', // PDO MySQL ATTR_INIT_COMMAND (1002): reading only, whatever the user may do
            ],
        ]]);
        DB::purge(self::CONNECTION);
    }

    /** Opens the connection: null when it works, else a plain reason (the password never appears). */
    public function test(): ?string
    {
        try {
            DB::connection(self::CONNECTION)->select('select 1');

            return null;
        } catch (Throwable $e) {
            $message = $e->getMessage();
            if ($password = config('database.connections.'.self::CONNECTION.'.password')) {
                $message = str_replace($password, '••••', $message);
            }

            return \Illuminate\Support\Str::limit(preg_replace('/\s*\(Connection: .*$/s', '', $message), 240);
        }
    }
}
