<?php

namespace App\Listeners;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Mail\Events\MessageSent;
use Throwable;

/**
 * Automatically records every outgoing email in email_logs so staff can audit and resend emails
 * from /admin/clients/{user} (WHMCS Client Email Log parity). Sensitive OTPs and passwords are redacted.
 */
class LogSentEmail
{
    public function handle(MessageSent $event): void
    {
        if (array_key_exists('autoLog', $event->data) && $event->data['autoLog'] === false) {
            return;
        }

        try {
            $subject = (string) ($event->message->getSubject() ?? '(No subject)');
            $rawBody = $event->message->getTextBody()
                ?: trim(preg_replace('/\s+/', ' ', strip_tags((string) $event->message->getHtmlBody())) ?? '');

            $body = $this->redact($subject, (string) $rawBody);
            $subject = $this->redact($subject, $subject); // "123456 is your verification code"
            $mailable = isset($event->data['__laravel_notification'])
                ? class_basename((string) $event->data['__laravel_notification'])
                : ($event->data['mailableName'] ?? (isset($event->data['__laravel_mailable']) ? class_basename((string) $event->data['__laravel_mailable']) : null));

            $recipients = $event->message->getTo();
            if (! $recipients) {
                return;
            }

            $sentById = isset($event->data['sentById']) ? (int) $event->data['sentById'] : null;

            foreach ($recipients as $address) {
                $email = strtolower(trim($address->getAddress()));
                if ($email === '') {
                    continue;
                }

                $userId = User::where('email', $email)->value('id');
                EmailLog::create([
                    'user_id' => $userId,
                    'to_email' => $email,
                    'subject' => mb_substr($subject, 0, 255),
                    'body' => mb_substr($body, 0, 12000),
                    'mailable' => $mailable ? mb_substr((string) $mailable, 0, 120) : null,
                    'status' => 'sent',
                    'sent_by_id' => $sentById,
                    'created_at' => now(),
                ]);
            }
        } catch (Throwable) {
            // Never fail outgoing mail delivery if email_logs table is unavailable during early setup/tests.
        }
    }

    private function redact(string $subject, string $body): string
    {
        $lower = strtolower($subject);
        if (str_contains($lower, ' code') || str_contains($lower, 'otp')) { // every one-time code: sign-up, login, transfer, password reset
            return (string) preg_replace('/\b\d{6}\b/', '[redacted]', $body);
        }
        if (str_contains($lower, 'password')) {
            return (string) preg_replace('/(password\s*:\s*)\S+/i', '$1[redacted]', $body);
        }

        return $body;
    }
}
