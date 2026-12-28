<?php

namespace App\Services\Security;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Google reCAPTCHA v2 ("I'm not a robot") on the client and the staff login and the public forms:
 * sign-up, forgot / reset password and contact (owner 2026-12-28). Keys are saved by an
 * Administrator at /{admin path}/settings#captcha (secret encrypted and write-only). It can only be switched on by
 * solving it once there with the saved keys, so wrong keys can never lock everybody out. Shell: php artisan captcha:off
 */
class Captcha
{
    public const FIELD = 'g-recaptcha-response';

    /** Google's public demo key: always passes, so it is refused in production. */
    public const DEMO_SITE_KEY = '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI';

    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    public function __construct(private readonly BrandService $brand) {}

    public function siteKey(): string
    {
        return trim((string) ($this->brand->saved()['captcha_site_key'] ?? ''));
    }

    public function configured(): bool
    {
        return $this->siteKey() !== '' && filled($this->secret());
    }

    public function enabled(): bool
    {
        return ($this->brand->saved()['captcha_enabled'] ?? '0') === '1' && $this->configured();
    }

    /** New keys always start switched off until they are tested. A blank secret keeps the saved one. */
    public function saveKeys(string $siteKey, ?string $secret): void
    {
        if ($siteKey !== $this->siteKey() || filled($secret)) {
            $this->put('captcha_enabled', '0');
        }
        $this->put('captcha_site_key', $siteKey);
        if (filled($secret)) {
            $this->put('captcha_secret', Crypt::encryptString(trim($secret)));
        }
    }

    public function switch(bool $on): void
    {
        $this->put('captcha_enabled', $on ? '1' : '0');
    }

    /** Refuses a form without a solved captcha (nothing to do while it is off). */
    public function check(Request $request): void
    {
        if (! $this->enabled()) {
            return;
        }
        // Google unreachable (null) lets the form go on: the lock after wrong passwords, the throttles and two-step still apply.
        if ($this->solved($request) === false) {
            throw ValidationException::withMessages(['captcha' => 'Please tick "I\'m not a robot" and try again.']);
        }
    }

    /** true = solved, false = refused by Google or missing, null = Google could not be reached. */
    public function solved(Request $request): ?bool
    {
        $token = $request->input(self::FIELD);
        if (! is_string($token) || $token === '' || strlen($token) > 8192) {
            return false;
        }
        try {
            $response = Http::asForm()->timeout(6)->connectTimeout(4)->post(self::VERIFY_URL, ['secret' => $this->secret(), 'response' => $token]);
        } catch (Throwable $e) {
            Log::warning('reCAPTCHA could not be reached: '.$e::class);

            return null;
        }
        if ($response->serverError()) {
            Log::warning('reCAPTCHA answered HTTP '.$response->status());

            return null;
        }

        return $response->json('success') === true;
    }

    private function secret(): ?string
    {
        try {
            return Crypt::decryptString((string) ($this->brand->saved()['captcha_secret'] ?? ''));
        } catch (Throwable) {
            return null; // not saved yet, or APP_KEY changed: captcha counts as not set up
        }
    }

    private function put(string $key, string $value): void
    {
        SiteSetting::updateOrCreate(['key' => $key], ['value' => $value]); // flushes the settings cache
    }
}
