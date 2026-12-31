<?php

namespace App\Services\Client;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The client-area bell: things that need the client's attention, worked out from their records on each page
 * (nothing is stored). Each item: [tone, icon, text, url]; tone is one of good|warn|bad|info for the pill colours.
 */
class Notifications
{
    /** @var array<int, Collection> */
    private array $cache = [];

    /** @return Collection<int, array{tone: string, icon: string, text: string, url: string}> */
    public function for(User $user): Collection
    {
        return $this->cache[$user->id] ??= $this->build($user);
    }

    private function build(User $user): Collection
    {
        $items = collect();

        $overdue = $user->invoices()->billable()->where('status', 'unpaid')->whereDate('due_at', '<', today())->count();
        $unpaid = $user->invoices()->billable()->where('status', 'unpaid')->count();
        if ($overdue) {
            $items->push(['tone' => 'bad', 'icon' => 'receipt-indian-rupee', 'text' => $overdue.' overdue '.str('invoice')->plural($overdue).'. Pay to avoid suspension.', 'url' => route('dashboard.invoices')]);
        } elseif ($unpaid) {
            $items->push(['tone' => 'warn', 'icon' => 'receipt-indian-rupee', 'text' => $unpaid.' unpaid '.str('invoice')->plural($unpaid).'.', 'url' => route('dashboard.invoices')]);
        }

        foreach ($user->services()->where('status', 'suspended')->get() as $service) {
            $items->push(['tone' => 'bad', 'icon' => 'server-off', 'text' => $service->name().' is suspended'.($service->suspension_reason ? ': '.$service->suspension_reason : '').'.', 'url' => route('dashboard.services.show', $service)]);
        }

        $domains = $user->domains()->where('status', 'active')
            ->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(30))->orderBy('expires_at')->get()
            ->reject(fn ($domain) => $domain->pending_action === 'renew'); // paid: our team is renewing it
        foreach ($domains as $domain) {
            if ($domain->expires_at->isPast()) {
                $items->push(['tone' => 'bad', 'icon' => 'globe', 'text' => $domain->name.' expired on '.$domain->expires_at->format('j M Y').'. '
                    .($domain->renewal()['open'] ? 'Renew it now to keep it.' : 'Contact our support team to ask if it can be restored.'), 'url' => route('dashboard.domains.show', $domain)]);

                continue;
            }
            $items->push(['tone' => 'warn', 'icon' => 'globe', 'text' => $domain->name.' expires '.$domain->expires_at->diffForHumans().'. Renew it before then to keep it.', 'url' => route('dashboard.domains.show', $domain)]);
        }

        foreach ($user->tickets()->where('status', 'answered')->latest('last_reply_at')->take(5)->get() as $ticket) {
            $items->push(['tone' => 'info', 'icon' => 'message-square-reply', 'text' => 'New reply on #'.$ticket->number.': '.$ticket->subject, 'url' => route('dashboard.tickets.show', $ticket)]);
        }

        if (! $user->hasTwoFactor() && ! $user->hasEmailTwoFactor()) {
            $items->push(['tone' => 'info', 'icon' => 'shield-check', 'text' => 'Protect your account with two-factor sign-in.', 'url' => route('dashboard.security')]);
        }

        return $items;
    }
}
