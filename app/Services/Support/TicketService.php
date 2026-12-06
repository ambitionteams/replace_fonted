<?php

namespace App\Services\Support;

use App\Mail\TicketUpdated;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Opens tickets and adds customer replies; emails the support desk so nothing waits unseen. */
class TicketService
{
    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'];

    /** @return array<string,string> departments a client can open a ticket with */
    public static function departments(): array
    {
        return array_intersect_key(config('ambition.contact.departments'), array_flip(['support', 'billing', 'sales']));
    }

    public function open(User $user, string $department, string $subject, string $body, ?int $serviceId = null, string $priority = 'normal'): Ticket
    {
        $ticket = DB::transaction(function () use ($user, $department, $subject, $body, $serviceId, $priority) {
            $ticket = Ticket::create([
                'user_id' => $user->id,
                'service_id' => $serviceId,
                'number' => $this->number(),
                'department' => $department,
                'subject' => $subject,
                'priority' => $priority,
                'status' => 'open',
                'last_reply_at' => now(),
            ]);
            $this->message($ticket, $user, $body);

            return $ticket;
        });
        $this->notify($ticket, 'opened');

        return $ticket;
    }

    public function reply(Ticket $ticket, User $user, string $body): TicketMessage
    {
        $message = $this->message($ticket, $user, $body);
        $ticket->update(['status' => 'customer_reply', 'last_reply_at' => now()]);
        $this->notify($ticket, 'customer replied');

        return $message;
    }

    private function message(Ticket $ticket, User $user, string $body): TicketMessage
    {
        return $ticket->messages()->create(['user_id' => $user->id, 'is_staff' => false, 'author_name' => $user->name, 'body' => $body]);
    }

    private function number(): string
    {
        do {
            $number = (string) random_int(100000, 999999);
        } while (Ticket::where('number', $number)->exists());

        return $number;
    }

    private function notify(Ticket $ticket, string $event): void
    {
        try {
            Mail::to(config('ambition.contact.support_email'))->send(new TicketUpdated($ticket->fresh(['user', 'messages']), $event));
        } catch (Throwable $e) {
            Log::error('Ticket email failed.', ['ticket' => $ticket->id, 'error' => $e->getMessage()]);
        }
    }
}
