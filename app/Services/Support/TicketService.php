<?php

namespace App\Services\Support;

use App\Mail\TicketReplied;
use App\Mail\TicketUpdated;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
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

    /** Validation for the "attachments" upload field (client and staff forms). */
    public static function attachmentRules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:'.config('billing.attachments.max_files', 5)],
            'attachments.*' => ['file', 'max:'.config('billing.attachments.max_kb', 5120), 'mimes:'.implode(',', config('billing.attachments.mimes'))],
        ];
    }

    /** @param list<UploadedFile> $files */
    public function open(User $user, string $department, string $subject, string $body, ?int $serviceId = null, string $priority = 'normal', array $files = []): Ticket
    {
        $ticket = DB::transaction(function () use ($user, $department, $subject, $body, $serviceId, $priority, $files) {
            $ticket = Ticket::create([
                'user_id' => $user->id,
                'service_id' => $serviceId,
                'number' => $this->number(),
                'department' => $department,
                'subject' => mb_substr($subject, 0, 160),
                'priority' => $priority,
                'status' => 'open',
                'last_reply_at' => now(),
            ]);
            $this->message($ticket, $user, $body, files: $files);

            return $ticket;
        });
        $this->notify($ticket, 'opened');

        return $ticket;
    }

    /**
     * Staff open a ticket for a client (WHMCS "Open ticket" in the admin): the first message is from staff,
     * the client gets the usual ticket email with a link, and it waits for the client (status answered by default).
     *
     * @param list<UploadedFile> $files
     */
    public function openForClient(User $client, User $staff, string $department, string $subject, string $body, ?int $serviceId = null, string $priority = 'normal', array $files = [], string $status = 'answered', bool $email = true): Ticket
    {
        [$ticket, $message] = DB::transaction(function () use ($client, $staff, $department, $subject, $body, $serviceId, $priority, $files, $status) {
            $ticket = Ticket::create([
                'user_id' => $client->id,
                'service_id' => $serviceId,
                'number' => $this->number(),
                'department' => $department,
                'subject' => mb_substr($subject, 0, 160),
                'priority' => $priority,
                'status' => $status,
                'last_reply_at' => now(),
            ]);

            return [$ticket, $this->message($ticket, $staff, $body, staff: true, files: $files)];
        });

        if ($email) {
            try {
                Mail::to($client->email)->send(new TicketReplied($ticket->fresh(['user']), $message, opened: true));
            } catch (Throwable $e) {
                Log::error('Ticket opened email failed.', ['ticket' => $ticket->id, 'error' => $e->getMessage()]);
            }
        }

        return $ticket;
    }

    /** @param list<UploadedFile> $files */
    public function reply(
Ticket $ticket, User $user, string $body, array $files = []): TicketMessage
    {
        $message = DB::transaction(fn () => $this->message($ticket, $user, $body, files: $files));
        $ticket->update(['status' => 'customer_reply', 'last_reply_at' => now()]);
        $this->notify($ticket, 'customer replied');

        return $message;
    }

    /** A staff answer from /admin/tickets: marks the ticket answered (or another status) and emails the client. */
    public function staffReply(Ticket $ticket, User $staff, string $body, array $files = [], string $status = 'answered'): TicketMessage
    {
        $message = DB::transaction(fn () => $this->message($ticket, $staff, $body, staff: true, files: $files));
        $ticket->update(['status' => $status, 'last_reply_at' => now()]);

        if (! $ticket->user) {
            return $message; // a WHMCS guest ticket: no account here to email (answer it in WHMCS while it is open)
        }

        try {
            Mail::to($ticket->user->email)->send(new TicketReplied($ticket->fresh(['user']), $message));
        } catch (Throwable $e) {
            Log::error('Ticket reply email failed.', ['ticket' => $ticket->id, 'error' => $e->getMessage()]);
        }

        return $message;
    }

    /** @param list<UploadedFile> $files */
    private function message(Ticket $ticket, User $user, string $body, bool $staff = false, array $files = []): TicketMessage
    {
        $message = $ticket->messages()->create(['user_id' => $user->id, 'is_staff' => $staff, 'author_name' => $user->name, 'body' => $body]);

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $path = $file->store("ticket-attachments/{$ticket->id}", config('billing.attachments.disk', 'local'));
            $message->attachments()->create([
                'path' => $path,
                'original_name' => Str::limit(basename($file->getClientOriginalName()), 150, ''),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
        }

        return $message;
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
