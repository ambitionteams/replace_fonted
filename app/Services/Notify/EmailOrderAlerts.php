<?php

namespace App\Services\Notify;

use App\Mail\StaffAlert;
use App\Models\Service;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Team alerts for email products bought from ResellerClub: Telegram (team chat) + email to the sales addresses and the
 * support desk. Sent when an order is held (low balance, API error, not set up) and when one went live by itself.
 * Never sent to the client; never carries passwords or API keys. Never throws at the caller.
 */
class EmailOrderAlerts
{
    public function __construct(private readonly Telegram $telegram, private readonly NotifySettings $settings) {}

    public function held(Service $service, string $reason, bool $lowFunds = false): void
    {
        $this->send(
            ($lowFunds ? 'Add ResellerClub funds: ' : 'Email order needs staff: ').$this->title($service),
            [
                'Client: '.$this->client($service),
                'Product: '.$service->name().' · '.$service->quantity.' '.str('mailbox')->plural((int) $service->quantity).' · '.($service->domain ?: 'no domain'),
                'Reason: '.mb_substr($reason, 0, 400),
                'The client paid and sees "being set up". Fix the reason, then press "Retry purchase" on the service, or buy it by hand and save the login details there.',
            ],
            $service,
        );
    }

    public function renewalFailed(Service $service, string $reason): void
    {
        $this->send('Renew email by hand: '.$this->title($service), [
            'Client: '.$this->client($service),
            'Product: '.$service->name().' · ResellerClub order '.$service->provider_order_id,
            'Reason: '.mb_substr($reason, 0, 400),
            'The client paid the renewal. Renew the order in ResellerClub so the mailboxes keep working.',
        ], $service);
    }

    /** Any product: a paid upgrade / downgrade that no panel of ours carries out. */
    public function planByHand(Service $service): void
    {
        $this->send('Change a plan by hand: '.$this->title($service), [
            'Client: '.$this->client($service),
            'New plan: '.$service->name().($service->domain ? ' · '.$service->domain : ''),
            'The client paid for the change. This service is not on a panel that changes it by itself: change it on the server or at the provider, then save its Product details once.',
        ], $service, tag: 'Plan');
    }

    public function activated(Service $service, ?string $note = null): void
    {
        $lines = [
            'Client: '.$this->client($service),
            'Product: '.$service->name().' · '.$service->quantity.' '.str('mailbox')->plural((int) $service->quantity).' · ResellerClub order '.$service->provider_order_id,
        ];
        if ($note) {
            $lines[] = 'To do: '.$note;
        }
        $this->send('Email activated automatically: '.$this->title($service), $lines, $service, mail: $note !== null);
    }

    private function title(Service $service): string
    {
        return ($service->domain ?: 'service #'.$service->id);
    }

    private function client(Service $service): string
    {
        $service->loadMissing('user');

        return trim(($service->user?->name ?? 'unknown').' ('.($service->user?->email ?? '-').')');
    }

    /** @param list<string> $lines */
    private function send(string $headline, array $lines, Service $service, bool $mail = true, string $tag = 'Email'): void
    {
        $link = null;
        try {
            $link = route('admin.services.show', $service);
        } catch (Throwable) {
        }

        try {
            $this->telegram->toTeam('<b>'.Telegram::e($headline).'</b>'."\n".implode("\n", array_map(fn ($l) => Telegram::e($l), $lines))
                .($link ? "\n".'<a href="'.Telegram::e($link).'">Open in admin</a>' : ''));
        } catch (Throwable $e) {
            report($e);
        }

        if (! $mail) {
            return;
        }
        try {
            $to = array_values(array_unique(array_filter([...$this->settings->salesEmails(), (string) config('ambition.contact.support_email')])));
            if ($to) {
                Mail::to($to)->queue(new StaffAlert('['.$tag.'] '.$headline, $lines, $link));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
