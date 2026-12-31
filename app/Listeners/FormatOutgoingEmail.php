<?php

namespace App\Listeners;

use App\Support\MailHtml;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Email;

/**
 * Every outgoing email (owner, 2026-12-12): no links (web addresses are removed from the text) and a tidy branded
 * HTML version built from the text by MailHtml (code in a copy-friendly box, details as a table). Mails keep their
 * plain-text part too. A mail that brings its own HTML (e.g. a framework notification) gets the same layout built
 * from its text, so no button links survive.
 */
class FormatOutgoingEmail
{
    public function handle(MessageSending $event): void
    {
        $message = $event->message;
        if (! $message instanceof Email) {
            return;
        }
        // Blade escapes names in text views too: O'Hara and "A & B" must read as typed. MailHtml escapes the HTML part again.
        $text = html_entity_decode((string) $message->getTextBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($text === '' && $message->getHtmlBody()) {
            $text = trim(html_entity_decode(strip_tags(preg_replace('~<(br|/p|/tr|/h\d|/div)[^>]*>~i', "\n", (string) $message->getHtmlBody()) ?? ''), ENT_QUOTES));
        }
        if ($text === '') {
            return;
        }
        // The headline of the HTML part travels as a header from the mailable (App\Mail\Concerns\HasTitle), never to the recipient.
        $title = (string) ($message->getHeaders()->get('X-Mail-Title')?->getBody() ?? '');
        $message->getHeaders()->remove('X-Mail-Title');
        $text = MailHtml::stripUrls($text);
        $subject = (string) $message->getSubject();
        if (($clean = trim(MailHtml::stripUrls($subject))) !== $subject && $clean !== '') {
            $message->subject($clean);
        }
        $message->text($text, 'utf-8');
        $message->html(MailHtml::fromText($text, (string) $message->getSubject(), MailHtml::stripUrls($title)), 'utf-8');
    }
}
