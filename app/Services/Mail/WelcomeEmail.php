<?php

namespace App\Services\Mail;

use App\Mail\WelcomeMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The welcome email for a new client account (owner, 2026-12-12): sent once, right after sign-up, or after the
 * sign-up email code when that is switched on. Text comes from the admin-editable "welcome_client" template
 * (/{admin}/email-templates); switching that template off stops it. A mail failure never blocks the sign-up.
 */
class WelcomeEmail
{
    public function __construct(private readonly EmailTemplateManager $templates) {}

    public function send(User $user): bool
    {
        if ($user->isStaff() || $user->welcome_sent_at) {
            return false;
        }
        $template = $this->templates->find('welcome_client');
        if (! $template || ! $template['is_active']) {
            return false;
        }
        // Claim it first, so two requests at once cannot send it twice.
        if (! User::whereKey($user->id)->whereNull('welcome_sent_at')->update(['welcome_sent_at' => now()])) {
            return false;
        }
        $user->welcome_sent_at = now();

        $mail = $this->templates->render('welcome_client', [
            'client_name' => $user->name,
            'client_email' => $user->email,
            'client_number' => '#'.($user->client_number ?? $user->id),
            'support_email' => (string) config('ambition.contact.support_email'),
        ]);
        try {
            Mail::to($user->email)->send(new WelcomeMail($mail['subject'], $mail['body']));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
