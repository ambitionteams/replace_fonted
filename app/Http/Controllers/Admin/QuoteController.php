<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Models\User;
use App\Services\Billing\QuoteService;
use App\Services\Pricing\PricingService;
use App\Support\AdminTable;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** WHMCS-style Sales Quotes at /{admin}/quotes. */
class QuoteController extends Controller
{
    public function __construct(private readonly QuoteService $quotes) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $status = (string) $request->query('status');
        $perPage = AdminTable::perPage($request);

        return view('admin.quotes.index', [
            'q' => $q,
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
            'quotes' => Quote::with('user', 'invoice')
                // "Expired" is worked out from the date (Quote::isExpired()), it is never stored.
                ->when($status === 'expired', fn ($query) => $query->whereDate('valid_until', '<', today())->whereNotIn('status', ['converted', 'accepted', 'declined']))
                ->when($status !== '' && $status !== 'expired', fn ($query) => $query->where('status', $status))
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                    ->where('number', 'like', "%{$q}%")
                    ->orWhere('subject', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))))
                ->latest('id')
                ->paginate($perPage)
                ->withQueryString(),
        ]);
    }

    public function create(Request $request, PricingService $pricing): View
    {
        $find = trim((string) $request->query('find'));
        $selectedClient = $request->filled('client') ? User::where('role', 'client')->find((int) $request->query('client')) : null;
        $clients = $find !== ''
            ? User::where('role', 'client')->search($find)->orderBy('name')->limit(30)->get(['id', 'name', 'email', 'client_number', 'country'])
            : User::where('role', 'client')->latest('id')->limit(30)->get(['id', 'name', 'email', 'client_number', 'country']);

        if ($selectedClient && ! $clients->contains('id', $selectedClient->id)) {
            $clients->prepend($selectedClient);
        }

        return view('admin.quotes.create', [
            'find' => $find,
            'clients' => $clients,
            'selectedClientId' => $selectedClient?->id,
            'currencies' => array_keys($pricing->currencies()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'subject' => ['required', 'string', 'max:180'],
            'valid_until' => ['required', 'date', 'after_or_equal:today'],
            'currency' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*' => ['array'],
            'items.*.description' => ['nullable', 'required_with:items.*.amount', 'string', 'max:255'],
            'items.*.sac' => ['nullable', 'string', 'max:8'],
            'items.*.amount' => ['nullable', 'required_with:items.*.description', 'numeric', 'min:0.01', 'max:9999999.99'],
            'send_now' => ['nullable', 'boolean'],
        ], [
            'items.*.description.required_with' => 'Every line with an amount needs a description.',
            'items.*.amount.required_with' => 'Every line with a description needs an amount.',
        ]);

        $validItems = array_values(array_filter($data['items'], fn ($r) => filled($r['description'] ?? null) && (float) ($r['amount'] ?? 0) > 0));
        if ($validItems === []) {
            return back()->withInput()->withErrors(['items' => 'Add at least one quote line item with a description and positive amount.']);
        }

        $client = User::findOrFail($data['user_id']);
        $quote = $this->quotes->create(
            $client,
            $request->user(),
            $data['subject'],
            $validItems,
            $data['valid_until'],
            $data['currency'] ?? null,
            $data['notes'] ?? null,
            $request->boolean('send_now')
        );

        return redirect()->route('admin.quotes.show', $quote)
            ->with('status', "Quote {$quote->number} created".($request->boolean('send_now') ? ' and sent to '.$client->email.'.' : ' as draft.'));
    }

    public function show(Quote $quote): View
    {
        return view('admin.quotes.show', [
            'quote' => $quote->load('user', 'createdBy', 'invoice'),
        ]);
    }

    public function send(Request $request, Quote $quote): RedirectResponse
    {
        abort_unless(in_array($quote->status, ['draft', 'sent'], true), 404);
        $this->quotes->sendToClient($quote, $request->user());

        return back()->with('status', "Quote {$quote->number} emailed to {$quote->user->email}.");
    }

    public function convert(Request $request, Quote $quote): RedirectResponse
    {
        abort_unless($quote->canConvert(), 404);
        $invoice = $this->quotes->convertToInvoice($quote, $request->user());

        return redirect()->route('admin.invoices.show', $invoice)
            ->with('status', "Converted {$quote->number} to invoice {$invoice->displayNumber()}.");
    }

    public function decline(Quote $quote): RedirectResponse
    {
        abort_if($quote->status === 'converted', 404);
        $quote->update(['status' => 'declined']);
        Audit::log('quote.declined', $quote);

        return back()->with('status', "Quote {$quote->number} marked as declined.");
    }
}
