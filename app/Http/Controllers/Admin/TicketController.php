<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Services\Support\TicketService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'waiting');

        return view('admin.tickets.index', [
            'status' => $status,
            'tickets' => Ticket::with('user')
                ->when($status === 'waiting', fn ($q) => $q->whereIn('status', ['open', 'customer_reply']))
                ->when($status !== 'waiting' && $status !== 'all', fn ($q) => $q->where('status', $status))
                ->when($request->query('department'), fn ($q, $d) => $q->where('department', $d))
                ->orderByRaw("case when status in ('open','customer_reply') then 0 else 1 end")
                ->orderBy('last_reply_at')->paginate(50)->withQueryString(),
        ]);
    }

    public function show(Ticket $ticket): View
    {
        return view('admin.tickets.show', ['ticket' => $ticket->load('messages.attachments', 'user', 'service')]);
    }

    public function reply(Request $request, Ticket $ticket, TicketService $tickets): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:20000'],
            'status' => ['required', Rule::in(['answered', 'open', 'closed'])],
        ] + TicketService::attachmentRules(), [], ['attachments.*' => 'attachment']);

        $tickets->staffReply($ticket, $request->user(), $data['body'], $request->file('attachments', []), $data['status']);
        Audit::log('ticket.staff_reply', $ticket);

        return redirect()->route('admin.tickets.show', $ticket)->with('status', 'Reply sent to the client.');
    }

    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'answered', 'customer_reply', 'closed'])],
            'department' => ['required', Rule::in(array_keys(TicketService::departments()))],
            'priority' => ['required', Rule::in(array_keys(TicketService::PRIORITIES))],
        ]);
        $ticket->update($data);
        Audit::log('ticket.updated', $ticket, $data);

        return back()->with('status', 'Ticket updated.');
    }

    public function attachment(Ticket $ticket, TicketAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->message?->ticket_id === $ticket->id, 404);

        return Storage::disk(config('billing.attachments.disk', 'local'))->download($attachment->path, $attachment->original_name);
    }
}
