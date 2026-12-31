<?php

namespace Tests\Feature;

use App\Mail\OneTimeCodeMail;
use App\Mail\WelcomeMail;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\Mail\EmailTemplateManager;
use App\Services\Mail\WelcomeEmail;
use App\Support\EmailVerification;
use App\Support\MailHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Every email: branded HTML from its text, codes in a box, no links (owner, 2026-12-12); welcome email at sign-up. */
class EmailFormatTest extends TestCase
{
    use RefreshDatabase;

    public function test_text_becomes_tidy_html_with_a_code_box_and_details_table(): void
    {
        $html = MailHtml::fromText("Hello Asha,\n\nYour code is:\n\n482913\n\nInvoice: AH/2026/1\nAmount due: ₹1,180.00\n\n- Shared hosting\n- example.in\n\n<script>alert(1)</script>\n\n--\nAmbitionHost", 'Subject');

        $this->assertStringContainsString('letter-spacing:8px', $html);
        $this->assertMatchesRegularExpression('~user-select:all">482913</div>~', $html);
        $this->assertStringContainsString('>Amount due</td>', $html);
        $this->assertStringContainsString('>₹1,180.00</td>', $html);
        $this->assertStringContainsString('&#8226;', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<a ', $html);

        // "Regards,\nBrand" is the signature, so the brand is not printed twice at the end.
        $sig = MailHtml::fromText("Hi Asha,\n\nThanks.\n\nRegards,\nAmbitionHost");
        $this->assertSame(1, substr_count($sig, 'Regards,'));
        $this->assertStringContainsString('Regards,<br />', $sig);
    }

    public function test_links_are_removed_from_every_outgoing_email(): void
    {
        $this->assertSame("Pay online.\nSee you.", MailHtml::stripUrls("Pay online: https://portal.example.com/dashboard/invoices/4\nSee you."));
        $this->assertStringNotContainsString('www.', MailHtml::stripUrls('Open your area at www.example.com today'));
        $this->assertSame("Write to help@example.com.", MailHtml::stripUrls('Write to help@example.com.'));

        // The listener on a real message: plain text + HTML part, both without the address.
        $message = (new \Symfony\Component\Mime\Email)->subject('Hi')->text("Hello Ravi,\n\nPay online: https://evil.test/x\n\n123456");
        (new \App\Listeners\FormatOutgoingEmail)->handle(new MessageSending($message));
        $this->assertStringNotContainsString('http', $message->getTextBody());
        $this->assertStringNotContainsString('http', $message->getHtmlBody());
        $this->assertStringContainsString('123456', $message->getHtmlBody());
    }

    public function test_names_with_an_apostrophe_or_ampersand_read_as_typed_and_stay_escaped_in_html(): void
    {
        $email = (new \Symfony\Component\Mime\Email)->subject('Hello')->text((new \App\Mail\ExpiryReminderMail('Hello', "Dear Pat O'Hara,\n\nFor A & B <b>Ltd</b>", 'Hello'))->render());
        (new \App\Listeners\FormatOutgoingEmail)->handle(new \Illuminate\Mail\Events\MessageSending($email));

        $this->assertStringContainsString("Dear Pat O'Hara,\n\nFor A & B <b>Ltd</b>", $email->getTextBody());
        $this->assertStringContainsString('Dear Pat O&#039;Hara', $email->getHtmlBody());
        $this->assertStringContainsString('For A &amp; B &lt;b&gt;Ltd&lt;/b&gt;', $email->getHtmlBody());
    }

    public function test_every_mail_view_is_free_of_links(): void
    {
        foreach (glob(resource_path('views/mail/*.blade.php')) as $file) {
            $this->assertDoesNotMatchRegularExpression('~route\(|url\(|https?://~', file_get_contents($file), basename($file).' has a link');
        }
        foreach (EmailTemplateManager::DEFAULTS as $slug => $tpl) {
            $this->assertStringNotContainsString('_url}}', $tpl['body'], $slug);
        }
        // A rendered code mail goes through the layout with the code in the box.
        $user = User::factory()->make(['name' => 'Asha']);
        $text = (new OneTimeCodeMail($user, '654321', 'login'))->render();
        $this->assertMatchesRegularExpression('~user-select:all">654321</div>~', MailHtml::fromText($text));
    }

    public function test_welcome_email_when_the_email_code_is_off_and_when_the_template_is_off(): void
    {
        Mail::fake();
        EmailVerification::set(false);
        $this->post(route('register.store'), [
            'account_type' => 'personal', 'name' => 'Ravi Kumar', 'email' => 'ravi@example.in', 'phone_country' => 'IN', 'phone' => '98200 11111',
            'password' => 'monsoon#26rain', 'password_confirmation' => 'monsoon#26rain',
        ])->assertRedirect();
        $this->assertAuthenticated();
        Mail::assertSent(WelcomeMail::class, fn ($m) => $m->hasTo('ravi@example.in') && str_contains($m->mailBody, 'Dear Ravi Kumar'));

        // Switched off in Admin > Email templates: nothing is sent.
        EmailTemplate::create(['slug' => 'welcome_client', 'name' => 'Client Welcome Email', 'category' => 'general', 'subject' => 'x', 'body' => 'y', 'is_active' => false]);
        $other = User::factory()->create();
        $this->assertFalse(app(WelcomeEmail::class)->send($other));
        $staff = User::factory()->create(['role' => 'support']);
        EmailTemplate::where('slug', 'welcome_client')->update(['is_active' => true]);
        $this->assertFalse(app(WelcomeEmail::class)->send($staff));
        Mail::assertSent(WelcomeMail::class, 1);
    }
}
