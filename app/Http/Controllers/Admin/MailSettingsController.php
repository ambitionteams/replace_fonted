<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Mail\MailSettings;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/** Settings > Outgoing email (SMTP): the mail account every client and staff email is sent from. */
class MailSettingsController extends Controller
{
    public function __construct(private readonly MailSettings $mail) {}

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('smtp', [
            'smtp_enabled' => ['nullable', 'boolean'],
            'smtp_host' => ['nullable', 'required_if:smtp_enabled,1', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'smtp_port' => ['nullable', 'required_if:smtp_enabled,1', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['required', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'smtp_username' => ['nullable', 'string', 'max:190'],
            'smtp_password' => ['nullable', 'string', 'max:255'],
            'smtp_clear_password' => ['nullable', 'boolean'],
            'smtp_from_address' => ['nullable', 'required_if:smtp_enabled,1', 'email', 'max:190'],
            'smtp_from_name' => ['nullable', 'string', 'max:120'],
        ], [
            'smtp_host.regex' => 'Enter only the server name, for example mail.yourdomain.com.',
            'smtp_host.required_if' => 'Enter the SMTP server to switch this on.',
            'smtp_port.required_if' => 'Enter the port to switch this on.',
            'smtp_from_address.required_if' => 'Enter the email address mails are sent from.',
        ]);
        $data['smtp_enabled'] = $request->boolean('smtp_enabled') ? '1' : '0';
        $this->mail->save($data, $data['smtp_password'] ?? null, $request->boolean('smtp_clear_password'));

        Audit::log('settings.smtp_updated', null, [
            'enabled' => $data['smtp_enabled'] === '1', 'host' => $data['smtp_host'] ?? null, 'port' => $data['smtp_port'] ?? null,
            'encryption' => $data['smtp_encryption'], 'username' => $data['smtp_username'] ?? null, 'from' => $data['smtp_from_address'] ?? null,
            'password_changed' => filled($data['smtp_password'] ?? null) || $request->boolean('smtp_clear_password'),
        ]);

        return redirect()->to(route('admin.settings').'#smtp')->with('status', $data['smtp_enabled'] === '1'
            ? 'Saved. All emails now go out through '.$data['smtp_host'].'. Send a test email to check it.'
            : 'Saved. SMTP here is off, so emails use the server settings (.env).');
    }

    /** Sends one test email with the saved settings and shows the server's answer when it fails. */
    public function test(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('smtp', ['test_to' => ['required', 'email', 'max:190']]);
        $to = $data['test_to'];
        $brand = (string) config('ambition.brand');
        $host = (string) config('mail.mailers.smtp.host');
        $mailer = (string) config('mail.default');

        try {
            Mail::to($to)->send(new class($brand, $mailer, $host) extends Mailable
            {
                public function __construct(private readonly string $brandName, private readonly string $mailerName, private readonly string $smtpHost) {}

                public function envelope(): Envelope
                {
                    return new Envelope(subject: "{$this->brandName} test email");
                }

                public function content(): Content
                {
                    return new Content(htmlString: '<p>This is a test email from <strong>'.e($this->brandName).'</strong>. Outgoing mail works.</p>'
                        .'<p>Mailer: '.e($this->mailerName).($this->mailerName === 'smtp' ? '<br>Server: '.e($this->smtpHost) : '').'<br>Sent at: '.e(now()->toDayDateTimeString()).'</p>');
                }
            });
        } catch (Throwable $e) {
            Audit::log('settings.smtp_tested', null, ['ok' => false, 'to' => $to, 'mailer' => $mailer, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return redirect()->to(route('admin.settings').'#smtp')->with('error', 'The test email could not be sent: '.$this->explain($e->getMessage()));
        }
        Audit::log('settings.smtp_tested', null, ['ok' => true, 'to' => $to, 'mailer' => $mailer]);

        return redirect()->to(route('admin.settings').'#smtp')->with('status', $mailer === 'smtp'
            ? "Test email sent to {$to} through {$host}. Check the inbox (and spam)."
            : "The mailer is \"{$mailer}\", so no real email left the server. Switch SMTP on above and save first.");
    }

    /** The server's message, never the password, plus a plain hint for the usual mistakes. */
    private function explain(string $message): string
    {
        $password = $this->mail->password();
        $message = mb_substr($password ? str_replace($password, '••••', $message) : $message, 0, 300);
        $hint = match (true) {
            (bool) preg_match('/535|authenticat|username and password/i', $message) => ' Check the username (usually the full email address) and the password.',
            (bool) preg_match('/connection could not be established|timed out|refused/i', $message) => ' Check the server name and port, and that the hosting allows outgoing SMTP on that port (587 with TLS or 465 with SSL).',
            (bool) preg_match('/certificate|ssl|tls/i', $message) => ' Try the other encryption (TLS with port 587, or SSL with port 465), and use the server name on its SSL certificate.',
            default => '',
        };

        return rtrim($message, '. ').'.'.$hint;
    }
}
