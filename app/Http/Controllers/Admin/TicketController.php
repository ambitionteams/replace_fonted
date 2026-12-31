<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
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
        // Search: ticket number (any age, "#" optional, WHMCS ones too), client email or name, or words of the subject.
        $q = trim(ltrim(trim((string) $request->query('q')), '#'));
        $status = $request->query('status', $q !== '' ? 'all' : 'waiting'); // a search looks in every ticket unless a view is picked
        $sort = $request->query('sort') === 'oldest' ? 'oldest' : 'newest'; // latest reply on top unless staff flip it

        return view('admin.tickets.index', [
            'status' => $status,
            'q' => $q,
            'sort' => $sort,
            'tickets' => Ticket::with('user')
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                    ->where('number', $q)->orWhere('number', 'like', "%{$q}%")
                    ->when(ctype_digit($q), fn ($x) => $x->orWhere('legacy_whmcs_ticket_id', (int) $q))
                    ->orWhere('subject', 'like', "%{$q}%")
                    ->orWhere('guest_email', 'like', "%{$q}%")->orWhere('guest_name', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))
                    // Words inside the messages too (like WHMCS), from 4 characters so short terms stay fast.
                    ->when(mb_strlen($q) >= 4, fn ($x) => $x->orWhereHas('messages', fn ($m) => $m->where('body', 'like', "%{$q}%")))))
                ->when($status === 'waiting', fn ($q) => $q->whereIn('status', ['open', 'customer_reply']))
                ->when($status !== 'waiting' && $status !== 'all', fn ($q) => $q->where('status', $status))
                ->when($request->query('department'), fn ($q, $d) => $q->where('department', $d))
                ->when($q !== '', fn ($query) => $query->orderByRaw('case when number = ? then 0 else 1 end', [$q]))
                ->when($q === '', fn ($query) => $query->orderByRaw("case when status in ('open','customer_reply') then 0 else 1 end"))
                ->orderBy('last_reply_at', $sort === 'oldest' ? 'asc' : 'desc')->orderByDesc('id')
                ->paginate(50)->withQueryString(),
        ]);
    }

    /** "Open ticket" for a client: find them by name, email, client ID, domain or support PIN, then write the first message. */
    public function create(Request $request): View
    {
        $find = trim((string) $request->query('find'));
        $client = $request->filled('client') ? User::where('role', 'client')->find($request->integer('client')) : null;

        return view('admin.tickets.create', [
            'find' => $find,
            'client' => $client,
            'matches' => $client || $find === '' ? collect() : User::where('role', 'client')->search($find)
                ->orderBy('name')->limit(20)->get(['id', 'name', 'email', 'company', 'client_number']),
            'services' => $client ? $client->services()->whereNotIn('status', ['cancelled', 'terminated'])->latest('id')->limit(200)->get() : collect(),
        ]);
    }

    public function store(Request $request, TicketService $tickets): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'client')],
            'department' => ['required', Rule::in(array_keys(TicketService::departments()))],
            'service_id' => ['nullable', 'integer', Rule::exists('services', 'id')->where('user_id', (int) $request->input('user_id'))],
            'priority' => ['required', Rule::in(array_keys(TicketService::PRIORITIES))],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:16000'],
            'status' => ['required', Rule::in(['answered', 'open', 'closed'])],
            'send_email' => ['boolean'],
        ] + TicketService::attachmentRules(), [], ['body' => 'message', 'service_id' => 'service', 'attachments.*' => 'attachment']);

        $client = User::findOrFail($data['user_id']);
        $ticket = $tickets->openForClient($client, $request->user(), $data['department'], $data['subject'], $data['body'],
            $data['service_id'] ?? null, $data['priority'], $request->file('attachments', []), $data['status'], $request->boolean('send_email'));
        Audit::log('ticket.staff_opened', $ticket, ['client' => $client->id, 'emailed' => $request->boolean('send_email')]);

        return redirect()->route('admin.tickets.show', $ticket)
            ->with('status', 'Ticket #'.$ticket->number.' opened for '.$client->name.($request->boolean('send_email') ? ' and emailed to them.' : '.'));
    }

    public function show(
Ticket $ticket): View
    {
        // Conversation order: newest message on top by default; "Oldest first" is remembered for this staff session.
        if (in_array(request()->query('order'), ['newest', 'oldest'], true)) {
            session(['admin.ticket_order' => request()->query('order')]);
        }
        $order = session('admin.ticket_order', 'newest');
        $ticket->load('messages.attachments', 'user', 'service');

        return view('admin.tickets.show', [
            'ticket' => $ticket,
            'order' => $order,
            'messages' => $order === 'newest' ? $ticket->messages->sortByDesc(fn ($m) => [$m->created_at, $m->id])->values() : $ticket->messages,
        ]);
    }

    public function reply(Request $request, Ticket $ticket, TicketService $tickets): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:16000'],
            'status' => ['required', Rule::in(['answered', 'open', 'closed'])],
        ] + TicketService::attachmentRules(), [], ['attachments.*' => 'attachment']);

        $tickets->staffReply($ticket, $request->user(), $data['body'], $request->file('attachments', []), $data['status']);
        Audit::log('ticket.staff_reply', $ticket);

        return redirect()->route('admin.tickets.show', $ticket)->with('status', $ticket->user ? 'Reply sent to the client.'
            : 'Reply saved here only. This ticket has no client account, so no email was sent.');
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

        $disk = Storage::disk(config('billing.attachments.disk', 'local'));
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name);
    }
}
