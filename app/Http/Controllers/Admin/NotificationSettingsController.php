<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Notify\NotifySettings;
use App\Services\Notify\Telegram;
use App\Support\Audit;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Order alerts at /{admin path}/settings#order-alerts: Telegram bot token (write-only, encrypted) and chats, sales and
 * domain-team emails, reminder interval. The form lives in admin.partials.order-alerts on the settings page.
 */
class NotificationSettingsController extends Controller
{
    public function __construct(private readonly NotifySettings $settings) {}

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('alerts', [
            'telegram_bot_token' => ['nullable', 'string', 'max:100', 'regex:/^\d{5,15}:[A-Za-z0-9_-]{30,60}$/'],
            'telegram_clear_token' => ['nullable', 'boolean'],
            'telegram_chat_ids' => ['nullable', 'string', 'max:500', $this->list('/^(-?\d{3,20}|@[A-Za-z][A-Za-z0-9_]{4,31})$/', 'chat ID')],
            'telegram_domain_chat_ids' => ['nullable', 'string', 'max:500', $this->list('/^(-?\d{3,20}|@[A-Za-z][A-Za-z0-9_]{4,31})$/', 'chat ID')],
            'notify_sales_emails' => ['nullable', 'string', 'max:1000', $this->emails()],
            'notify_domain_emails' => ['nullable', 'string', 'max:1000', $this->emails()],
            'order_reminder_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
        ], [
            'telegram_bot_token.regex' => 'That does not look like a bot token. It looks like 123456789:AAH... (from @BotFather).',
        ]);

        $lists = ['telegram_chat_ids', 'telegram_domain_chat_ids', 'notify_sales_emails', 'notify_domain_emails'];
        $values = ['order_reminder_minutes' => (string) $data['order_reminder_minutes']];
        foreach ($lists as $key) {
            $values[$key] = implode(', ', NotifySettings::split($data[$key] ?? ''));
        }
        $before = $this->settings->form()['values'];
        $newBot = filled($data['telegram_bot_token'] ?? null);
        $this->settings->save($values, $data['telegram_bot_token'] ?? null, (bool) ($data['telegram_clear_token'] ?? false));

        Audit::log('settings.order_alerts_updated', null, [
            'changed' => array_keys(array_diff_assoc($values, $before)),
            'bot' => $newBot ? 'replaced' : (($data['telegram_clear_token'] ?? false) ? 'removed' : 'unchanged'),
        ]);

        return redirect()->to(route('admin.settings').'#order-alerts')->with('status', 'Order alert settings saved.');
    }

    public function test(Telegram $telegram): RedirectResponse
    {
        $back = redirect()->to(route('admin.settings').'#order-alerts');
        if (! $telegram->configured()) {
            return $back->with('error', 'Add the bot token and at least one team chat ID first.');
        }

        $text = '<b>Test message</b> from '.Telegram::e(config('ambition.brand')).' order alerts. New orders and reminders will arrive in this chat.';
        $ok = $telegram->toTeam($text);
        if ($this->settings->domainChatIds() !== []) {
            $ok = $telegram->toDomainTeam($text.' (domain team)') && $ok;
        }
        Audit::log('settings.order_alerts_tested', null, ['ok' => $ok]);

        return $ok
            ? $back->with('status', 'Test message sent. Check the Telegram chat.')
            : $back->with('error', 'Telegram did not accept the message. Check the token, the chat ID and that the bot was added to the chat (the error is in the audit log).');
    }

    public function testMail(Request $request): RedirectResponse
    {
        $back = redirect()->to(route('admin.settings').'#order-alerts');
        $to = $this->settings->salesEmails()[0] ?? $request->user()->email;
        $brand = (string) config('ambition.brand', 'AmbitionHost');
        $mailer = (string) config('mail.default');

        try {
            $host = (string) config('mail.mailers.smtp.host');
            $sentAt = now()->toDateTimeString();
            Mail::to($to)->send(new class($brand, $mailer, $host, $sentAt) extends Mailable
            {
                public function __construct(
                    private readonly string $brand,
                    private readonly string $mailerName,
                    private readonly string $smtpHost,
                    private readonly string $sentAt,
                ) {}

                public function envelope(): Envelope
                {
                    return new Envelope(subject: "{$this->brand} SMTP test email");
                }

                public function content(): Content
                {
                    return new Content(htmlString: "<p>SMTP test email from <strong>".e($this->brand)."</strong>.</p><p>Mailer: <code>".e($this->mailerName)."</code><br>Host: <code>".e($this->smtpHost)."</code><br>Sent at: ".e($this->sentAt)."</p>");
                }
            });
            Audit::log('settings.smtp_tested', null, ['ok' => true, 'to' => $to, 'mailer' => $mailer]);

            return $back->with('status', "Test email sent to {$to} (mailer: {$mailer}). Check your inbox/spam.");
        } catch (Throwable $e) {
            $err = Str::limit($e->getMessage(), 200);
            Audit::log('settings.smtp_tested', null, ['ok' => false, 'to' => $to, 'mailer' => $mailer, 'error' => $err]);

            return $back->with('error', "SMTP test failed for {$to}: {$err}");
        }
    }

    /** Comma / space separated list whose every entry matches $pattern. */
    private function list(string $pattern, string $what): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($pattern, $what) {
            foreach (NotifySettings::split($value) as $entry) {
                if (! preg_match($pattern, $entry)) {
                    $fail("\"{$entry}\" is not a valid Telegram {$what}. Use the numeric ID (groups start with -100) or @channelname.");

                    return;
                }
            }
        };
    }

    private function emails(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $list = NotifySettings::split($value);
            if (count($list) > 10) {
                $fail('Up to 10 addresses.');
            }
            foreach ($list as $email) {
                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    $fail("\"{$email}\" is not a valid email address.");

                    return;
                }
            }
        };
    }
}
