<?php

namespace App\Services\Registrars;

use App\Models\Domain;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Notify\DomainTeamAlerts;
use App\Services\Support\TicketService;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Owner rule 2 (60-day EPP lock). A client never gets the transfer code from the registrar API:
 *  - before registrars.epp_lock_days after the purchase the request is refused;
 *  - after that a request is recorded on the domain (epp_requested_at, epp_request_count), a high-priority support
 *    ticket is opened for it (epp_ticket_id, no code in it) and the domain team is told (bell in /admin, Telegram,
 *    email). Only one request is open at a time: asking again leads to the same ticket.
 *  - the domain team fetches the code (DomainOperations::eppCode(), admin only), replies with it in the ticket, and
 *    presses "Mark sent", which closes the request and the ticket.
 * Same flow for every registrar, with or without an API (BigRock).
 */
class EppRequests
{
    public function __construct(private readonly DomainTeamAlerts $alerts, private readonly TicketService $tickets) {}

    /**
     * @return array{0: string, 1: string, 2: ?Ticket} [outcome: locked|already|requested, message for the client, ticket]
     */
    public function request(Domain $domain): array
    {
        if ($domain->eppLocked()) {
            return ['locked', 'The EPP code is available from '.$domain->eppAvailableFrom()->format('j M Y')
                .', '.config('registrars.epp_lock_days').' days after the domain was bought (registry transfer lock).', null];
        }

        // Claimed with one conditional update, so a double click or two tabs raise a single request.
        $claimed = Domain::whereKey($domain->id)->whereNull('epp_requested_at')
            ->update(['epp_requested_at' => now(), 'epp_request_count' => DB::raw('epp_request_count + 1'), 'updated_at' => now()]);
        $domain->refresh();

        if (! $claimed) {
            return ['already', $this->openMessage($domain), $this->ticket($domain)];
        }

        $ticket = $this->tickets->open($domain->user, 'support', "EPP code request for {$domain->name}",
            "Please send me the EPP (auth) code for {$domain->name}. I want to transfer it to another registrar.", null, 'high');
        $domain->forceFill(['epp_ticket_id' => $ticket->id])->save();

        Audit::log('domain.epp_requested', $domain, ['request' => $domain->epp_request_count, 'ticket' => $ticket->number]);
        $this->alerts->eppRequested($domain);

        return ['requested', $this->openMessage($domain), $ticket];
    }

    /** The domain team sent the code to the client: closes the request and its ticket (with a note). */
    public function markSent(Domain $domain, ?User $staff = null): bool
    {
        if (! $domain->hasOpenEppRequest()) {
            return false;
        }
        $requested = $domain->epp_requested_at;
        $ticket = $this->ticket($domain);
        $domain->forceFill(['epp_requested_at' => null, 'epp_sent_at' => now(), 'epp_ticket_id' => null])->save();

        if ($ticket && $ticket->status !== 'closed') {
            $staff
                ? $this->tickets->staffReply($ticket, $staff, "Our domain team has sent the EPP code for {$domain->name}. "
                    .'Keep it private: anyone with it can move your domain. Reply here if you need anything else.', status: 'closed')
                : $ticket->update(['status' => 'closed']);
        }
        Audit::log('domain.epp_sent', $domain, ['requested_at' => $requested?->toDateTimeString(), 'ticket' => $ticket?->number]);

        return true;
    }

    /** The domain moved to another account: what the old owner asked for (EPP code, nameservers) no longer counts. */
    public function ownerChanged(Domain $domain): void
    {
        $ticket = $domain->epp_ticket_id ? Ticket::find($domain->epp_ticket_id) : null;
        $domain->forceFill(['epp_requested_at' => null, 'epp_ticket_id' => null])->saveQuietly();
        if ($ticket && $ticket->status !== 'closed') {
            $ticket->update(['status' => 'closed']);
            Audit::log('domain.epp_request_dropped', $domain, ['why' => 'moved to another account', 'ticket' => $ticket->number]);
        }
        app(DomainOperations::class)->settleNameserverRequest($domain);
    }

    public function ticket(Domain $domain): ?Ticket
    {
        return $domain->epp_ticket_id ? Ticket::where('user_id', $domain->user_id)->find($domain->epp_ticket_id) : null;
    }

    public function openMessage(Domain $domain): string
    {
        return 'Request sent on '.$domain->epp_requested_at?->format('j M Y').'. Our domain team will reply in this ticket with the code.';
    }
}
