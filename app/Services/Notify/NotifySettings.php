<?php

namespace App\Services\Notify;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Order-alert settings: saved in site_settings at /{admin path}/settings > Order alerts, config/notify.php as fallback.
 * The Telegram bot token is stored encrypted and is write-only: it is never returned to a form or a page.
 */
class NotifySettings
{
    public const TOKEN = 'telegram_bot_token';

    /** setting key => config path used when nothing is saved */
    public const KEYS = [
        'telegram_chat_ids' => 'notify.telegram.chat_ids',
        'telegram_domain_chat_ids' => 'notify.telegram.domain_chat_ids',
        'notify_sales_emails' => 'notify.sales_emails',
        'notify_domain_emails' => 'notify.domain_emails',
        'order_reminder_minutes' => 'notify.reminder_minutes',
    ];

    public function __construct(private readonly BrandService $brand) {}

    public function token(): ?string
    {
        $saved = $this->brand->saved()[self::TOKEN] ?? null;
        if ($saved) {
            try {
                return Crypt::decryptString($saved);
            } catch (Throwable) {
                return null; // APP_KEY changed: the token must be entered again
            }
        }

        return config('notify.telegram.token') ?: null;
    }

    public function hasSavedToken(): bool
    {
        return ! empty($this->brand->saved()[self::TOKEN] ?? null);
    }

    /** @return list<string> */
    public function chatIds(): array
    {
        return self::split($this->value('telegram_chat_ids'));
    }

    /** @return list<string> domain-team chats that are not already team chats */
    public function domainChatIds(): array
    {
        return array_values(array_diff(self::split($this->value('telegram_domain_chat_ids')), $this->chatIds()));
    }

    /** @return list<string> */
    public function salesEmails(): array
    {
        return self::split($this->value('notify_sales_emails'))
            ?: array_values(array_filter([config('ambition.contact.inquiry_recipient') ?: config('ambition.contact.sales_email')]));
    }

    /** @return list<string> */
    public function domainEmails(): array
    {
        return self::split($this->value('notify_domain_emails'))
            ?: array_values(array_filter([config('ambition.contact.support_email')]));
    }

    public function reminderMinutes(): int
    {
        return max(5, min(1440, (int) ($this->value('order_reminder_minutes') ?: 30)));
    }

    /**
     * For the admin form: saved values only (the fallbacks in effect show as hints); the token only as set / not set.
     *
     * @return array{values: array<string,string>, effective: array<string,string>, token_set: bool, token_saved: bool}
     */
    public function form(): array
    {
        $saved = $this->brand->saved();
        $values = [];
        foreach (array_keys(self::KEYS) as $key) {
            $values[$key] = (string) ($saved[$key] ?? '');
        }

        return [
            'values' => $values,
            'effective' => [
                'telegram_chat_ids' => implode(', ', $this->chatIds()),
                'telegram_domain_chat_ids' => implode(', ', $this->domainChatIds()),
                'notify_sales_emails' => implode(', ', $this->salesEmails()),
                'notify_domain_emails' => implode(', ', $this->domainEmails()),
                'order_reminder_minutes' => (string) $this->reminderMinutes(),
            ],
            'token_set' => $this->token() !== null,
            'token_saved' => $this->hasSavedToken(),
        ];
    }

    /** Saves the given values (empty = back to the fallback). A blank token keeps the saved one; $clearToken removes it. */
    public function save(array $values, ?string $token = null, bool $clearToken = false): void
    {
        foreach (array_intersect_key($values, self::KEYS) as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => trim((string) $value)]);
        }
        if ($clearToken) {
            SiteSetting::whereKey(self::TOKEN)->delete();
        } elseif ($token !== null && trim($token) !== '') {
            SiteSetting::updateOrCreate(['key' => self::TOKEN], ['value' => Crypt::encryptString(trim($token))]);
        }
        $this->brand->flush();
    }

    private function value(string $key): mixed
    {
        $saved = $this->brand->saved()[$key] ?? null;

        return $saved !== null && $saved !== '' ? $saved : config(self::KEYS[$key]);
    }

    /** @return list<string> comma / space / newline separated list */
    public static function split(mixed $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $value) ?: []))));
    }
}
