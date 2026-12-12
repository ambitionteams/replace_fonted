<?php

namespace App\Support;

use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Brand\BrandService;

/**
 * Whether new client accounts must enter the 6-digit email code (email.code middleware, sign-up). Switched at
 * /{admin}/settings#email-code (site_settings.email_verification), default on. Turn it off until SMTP works, so
 * sign-ups are not stuck on a code that never arrives (owner, 2026-12-12). Staff never need the code.
 */
final class EmailVerification
{
    public static function required(): bool
    {
        $saved = app(BrandService::class)->saved()['email_verification'] ?? null;

        return $saved === null ? (bool) config('billing.email_verification', true) : filter_var($saved, FILTER_VALIDATE_BOOLEAN);
    }

    public static function set(bool $on): void
    {
        SiteSetting::updateOrCreate(['key' => 'email_verification'], ['value' => $on ? '1' : '0']);
    }

    public static function pendingFor(?User $user): bool
    {
        return $user !== null && ! $user->email_verified_at && ! $user->isStaff() && self::required();
    }
}
