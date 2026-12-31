<?php

namespace App\Services\Notify;

use App\Support\Audit;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Telegram Bot API sender (sendMessage, parse_mode HTML). Never throws at the caller: a failure is logged and audited
 * (with the token stripped) and the call returns false. With no token or no chat configured it does nothing.
 */
class Telegram
{
    /** Telegram's limit for one message. */
    private const MAX = 4096;

    public function __construct(private readonly NotifySettings $settings) {}

    public function configured(): bool
    {
        return $this->settings->token() !== null && $this->settings->chatIds() !== [];
    }

    /** Escapes text for parse_mode HTML. Every value that is not our own markup must go through this. */
    public static function e(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Sends to the team chat(s). */
    public function toTeam(string $html): bool
    {
        return $this->send($this->settings->chatIds(), $html);
    }

    /** Sends to the separate domain-team chat(s), if any are set. */
    public function toDomainTeam(string $html): bool
    {
        return $this->send($this->settings->domainChatIds(), $html);
    }

    /** @param list<string> $chatIds  true only when every chat accepted the message */
    public function send(array $chatIds, string $html): bool
    {
        $token = $this->settings->token();
        if (! $token || ! $chatIds) {
            return false;
        }
        if (mb_strlen($html) > self::MAX) {
            $html = mb_substr($html, 0, self::MAX - 20)."\n…";
        }

        $ok = true;
        foreach ($chatIds as $chat) {
            try {
                $response = Http::timeout((int) config('notify.telegram.timeout', 8))->connectTimeout(5)->acceptJson()
                    ->post(rtrim((string) config('notify.telegram.api_url'), '/')."/bot{$token}/sendMessage", [
                        'chat_id' => $chat,
                        'text' => $html,
                        'parse_mode' => 'HTML',
                        'disable_web_page_preview' => true,
                    ]);
                if ($response->successful() && $response->json('ok') === true) {
                    continue;
                }
                $error = 'HTTP '.$response->status().': '.($response->json('description') ?? Str::limit($response->body(), 200));
            } catch (Throwable $e) {
                $error = \App\Support\ErrorText::of($e);
            }

            $ok = false;
            $error = Str::limit(str_replace($token, '[bot]', (string) $error), 300);
            Log::warning('Telegram message failed.', ['chat' => $chat, 'error' => $error]);
            Audit::log('notify.telegram_failed', null, ['chat' => $chat, 'error' => $error]);
        }

        return $ok;
    }
}
