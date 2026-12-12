<?php

namespace App\Services\Mail;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Outgoing mail (SMTP) set by an admin at /{admin path}/settings#smtp instead of .env (owner, 2026-12-12).
 * Every email the app sends (password reset, sign-up and login codes, invoices, tickets, order alerts, transfers)
 * goes through this one mailer. Saved in site_settings; the password is encrypted and write-only. When SMTP is
 * switched off here, the .env MAIL_* values are used as before.
 */
class MailSettings
{
    public const PASSWORD = 'smtp_password';

    /** setting key => default */
    public const KEYS = [
        'smtp_enabled' => '0',
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_encryption' => 'tls', // tls (STARTTLS, port 587) | ssl (port 465) | none
        'smtp_username' => '',
        'smtp_from_address' => '',
        'smtp_from_name' => '',     // blank = the brand name
    ];

    public const ENCRYPTIONS = ['tls' => 'TLS (STARTTLS), usually port 587', 'ssl' => 'SSL, usually port 465', 'none' => 'None (not recommended)'];

    public function __construct(private readonly BrandService $brand) {}

    public function value(string $key): string
    {
        return trim((string) ($this->brand->saved()[$key] ?? self::KEYS[$key] ?? ''));
    }

    public function enabled(): bool
    {
        return $this->value('smtp_enabled') === '1' && $this->value('smtp_host') !== '';
    }

    public function password(): ?string
    {
        $saved = $this->brand->saved()[self::PASSWORD] ?? null;
        if (! $saved) {
            return null;
        }
        try {
            return Crypt::decryptString($saved);
        } catch (Throwable) {
            return null; // APP_KEY changed: enter the password again
        }
    }

    public function hasPassword(): bool
    {
        return ! empty($this->brand->saved()[self::PASSWORD] ?? null);
    }

    /** Values for the form. The password is never included. */
    public function form(): array
    {
        $values = [];
        foreach (array_keys(self::KEYS) as $key) {
            $values[$key] = $this->value($key);
        }

        return [
            'values' => $values,
            'password_saved' => $this->hasPassword(),
            'active' => $this->enabled(),
            'mailer' => (string) config('mail.default'),
            'from' => (string) config('mail.from.address'),
        ];
    }

    public function save(array $values, ?string $password = null, bool $clearPassword = false): void
    {
        foreach (array_intersect_key($values, self::KEYS) as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => trim((string) $value)]);
        }
        if ($clearPassword) {
            SiteSetting::where('key', self::PASSWORD)->delete();
        } elseif (filled($password)) {
            SiteSetting::updateOrCreate(['key' => self::PASSWORD], ['value' => Crypt::encryptString($password)]);
        }
        $this->brand->flush();
        $this->brand->apply();
        $this->apply();
    }

    /** Puts the saved SMTP account into config('mail.*') (called at boot, after the brand). */
    public function apply(): void
    {
        if (! $this->enabled()) {
            return;
        }
        $encryption = $this->value('smtp_encryption');
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.host' => $this->value('smtp_host'),
            'mail.mailers.smtp.port' => (int) ($this->value('smtp_port') ?: 587),
            // smtps = SSL from the first byte (465); smtp upgrades with STARTTLS when the server offers it (587).
            'mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.auto_tls' => $encryption !== 'none',
            'mail.mailers.smtp.require_tls' => $encryption === 'tls', // never send the password unencrypted
            'mail.mailers.smtp.username' => $this->value('smtp_username') ?: null,
            'mail.mailers.smtp.password' => $this->password(),
            'mail.mailers.smtp.timeout' => 20,
        ]);
        if ($from = $this->value('smtp_from_address')) {
            config(['mail.from.address' => $from]);
        }
        if ($name = $this->value('smtp_from_name')) {
            config(['mail.from.name' => $name]);
        }
        try {
            Mail::purge('smtp'); // a mailer built before this change must not be reused
        } catch (Throwable) {
            // the mail manager is not built yet
        }
    }
}
