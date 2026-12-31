<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Services\Support\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use App\Support\ClientSearch;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Support tickets: list, open, reply thread, close. Staff replies come from the admin portal (Phase 5). */
class TicketController extends Controller
{
    use Concerns;

    public function __construct(private readonly TicketService $tickets) {}

    public function index(Request $request): View
    {
        $q = ClientSearch::term($request->query('q'));

        return view('dashboard.tickets.index', [
            'q' => $q,
            'tickets' => ClientSearch::tickets($request->user()->tickets(), $q)->orderByRaw("case when status = 'closed' then 1 else 0 end")->latest('last_reply_at')->paginate(20)->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('dashboard.tickets.create', [
            'services' => $request->user()->services()->whereIn('status', ['active', 'suspended', 'pending'])->get(),
            'selected' => $request->integer('service') ?: null,
            // From the USDT payment page: the details are filled in, the client adds the screenshot.
            'usdt' => $request->integer('usdt') ? \App\Models\UsdtPayment::where('user_id', $request->user()->id)->find($request->integer('usdt')) : null,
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
        ] + TicketService::attachmentRules(), [], ['body' => 'message', 'service_id' => 'service', 'attachments.*' => 'attachment']);

        $ticket = $this->tickets->open($user, $data['department'], $data['subject'], $data['body'], $data['service_id'] ?? null, $data['priority'], $request->file('attachments', []));

        return redirect()->route('dashboard.tickets.show', $ticket)->with('status', 'Ticket '.$ticket->number.' is open. We reply by email and here.');
    }

    public function show(Ticket $ticket): View
    {
        $this->own($ticket);
        $ticket->load('messages.attachments', 'service');

        return view('dashboard.tickets.show', ['ticket' => $ticket]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->own($ticket);
        $body = $request->validate(['body' => ['required', 'string', 'max:10000']] + TicketService::attachmentRules(), [], ['body' => 'reply', 'attachments.*' => 'attachment'])['body'];
        $this->tickets->reply($ticket, $request->user(), $body, $request->file('attachments', []));

        return redirect()->route('dashboard.tickets.show', $ticket)->with('status', 'Reply sent.');
    }

    public function close(Ticket $ticket): RedirectResponse
    {
        $this->own($ticket);
        $ticket->update(['status' => 'closed']);

        return redirect()->route('dashboard.tickets.show', $ticket)->with('status', 'Ticket closed. Reply any time to reopen it.');
    }

    /** Downloads a file from one of the client's own tickets. */
    public function attachment(Ticket $ticket, TicketAttachment $attachment): StreamedResponse
    {
        $this->own($ticket);
        abort_unless($attachment->message?->ticket_id === $ticket->id, 404);

        $disk = Storage::disk(config('billing.attachments.disk', 'local'));
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name);
    }
}
