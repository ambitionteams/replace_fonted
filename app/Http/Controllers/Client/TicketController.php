<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Services\Support\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Support tickets: list, open, reply thread, close. Staff replies come from the admin portal (Phase 5). */
class TicketController extends Controller
{
    use Concerns;

    public function __construct(private readonly TicketService $tickets) {}

    public function index(Request $request): View
    {
        return view('dashboard.tickets.index', [
            'tickets' => $request->user()->tickets()->orderByRaw("case when status = 'closed' then 1 else 0 end")->latest('last_reply_at')->paginate(20),
        ]);
    }

    public function create(Request $request): View
    {
        return view('dashboard.tickets.create', [
            'services' => $request->user()->services()->whereIn('status', ['active', 'suspended', 'pending'])->get(),
            'selected' => $request->integer('service') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'department' => ['required', Rule::in(array_keys(TicketService::departments()))],
            'service_id' => ['nullable', Rule::exists('services', 'id')->where('user_id', $user->id)],
            'priority' => ['required', Rule::in(array_keys(TicketService::PRIORITIES))],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:10000'],
        ], [], ['body' => 'message', 'service_id' => 'service']);

        $ticket = $this->tickets->open($user, $data['department'], $data['subject'], $data['body'], $data['service_id'] ?? null, $data['priority']);

        return redirect()->route('dashboard.tickets.show', $ticket)->with('status', 'Ticket '.$ticket->number.' is open. We reply by email and here.');
    }

    public function show(Ticket $ticket): View
    {
        $this->own($ticket);
        $ticket->load('messages', 'service');

        return view('dashboard.tickets.show', ['ticket' => $ticket]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->own($ticket);
        $body = $request->validate(['body' => ['required', 'string', 'max:10000']], [], ['body' => 'reply'])['body'];
        $this->tickets->reply($ticket, $request->user(), $body);

        return redirect()->route('dashboard.tickets.show', $ticket)->with('status', 'Reply sent.');
    }

    public function close(Ticket $ticket): RedirectResponse
    {
        $this->own($ticket);
        $ticket->update(['status' => 'closed']);

        return redirect()->route('dashboard.tickets.show', $ticket)->with('status', 'Ticket closed. Reply any time to reopen it.');
    }
}
