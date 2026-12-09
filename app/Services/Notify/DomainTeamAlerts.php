<?php

namespace App\Services\Notify;

use App\Mail\DomainTeamAlert;
use App\Models\Domain;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells the domain team about work on one domain: Telegram (the domain-team chat, else the team chat) and email to
 * NotifySettings::domainEmails(). The bell in the admin area picks the same work up from the domain row
 * (StaffNotifications). Never includes EPP codes or credentials. Never throws at the caller.
 */
class DomainTeamAlerts
{
    public function __construct(private readonly Telegram $telegram, private readonly NotifySettings $settings) {}

    /** Rule 2: the client asks for the transfer (EPP) code. */
    public function eppRequested(Domain $domain): void
    {
        $domain->loadMissing('user', 'registrar');
        $client = $this->client($domain);
        $this->send(
            "Client {$client} requests the auth code for {$domain->name}",
            [
                "Client {$client} requests the EPP (auth) code for {$domain->name}.",
                'Registrar: '.($domain->registrar?->label() ?? 'not linked').' · request #'.$domain->epp_request_count,
                'Get the code from the registrar, reply with it in the client support ticket, then press "Mark sent" on the domain in the admin area.',
            ],
            $domain,
        );
    }

    /** Rule 3: an automatic registration / renewal through the registrar API failed; the domain waits for staff. */
    public function autoPurchaseFailed(Domain $domain, string $action, string $error): void
    {
        $domain->loadMissing('user');
        $this->send(
            "Automatic {$action} failed for {$domain->name}",
            [
                "The registrar did not accept the automatic {$action} of {$domain->name} for {$this->client($domain)}.",
                'Error: '.mb_substr($error, 0, 300),
                'The order is safe: the domain is waiting for staff. Complete it at the registrar, then press "Mark '.($action === 'renewal' ? 'renewed' : 'active').'".',
            ],
            $domain,
        );
    }

    private function client(Domain $domain): string
    {
        return trim(($domain->user?->name ?? 'unknown').' ('.($domain->user?->email ?? '-').')');
    }

    /** @param list<string> $lines */
    private function send(string $headline, array $lines, Domain $domain): void
    {
        $link = null;
        try {
            $link = route('admin.domains', ['q' => $domain->name]);
        } catch (Throwable) {
        }

        try {
            $html = '<b>'.Telegram::e($headline).'</b>'."\n".implode("\n", array_map(fn ($l) => Telegram::e($l), $lines))
                .($link ? "\n".'<a href="'.Telegram::e($link).'">Open in admin</a>' : '');
            $this->settings->domainChatIds() !== [] ? $this->telegram->toDomainTeam($html) : $this->telegram->toTeam($html);
        } catch (Throwable $e) {
            report($e);
        }

        try {
            if ($to = $this->settings->domainEmails()) {
                Mail::to($to)->queue(new DomainTeamAlert($headline, $lines, $link, $domain->user?->email, $domain->user?->name));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
