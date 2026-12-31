<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Services\Billing\QuoteService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use App\Support\ClientSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Client-facing Quotes list, detail review, and 1-click "Accept & convert to invoice". */
class QuoteController extends Controller
{
    use Concerns;

    public function __construct(private readonly QuoteService $quotes) {}

    public function index(Request $request): View
    {
        $q = ClientSearch::term($request->query('q'));

        return view('dashboard.quotes.index', [
            'q' => $q,
            'quotes' => ClientSearch::quotes($request->user()->quotes()->where('status', '!=', 'draft')->with('invoice'), $q)->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function show(Quote $quote): View
    {
        $this->own($quote);
        abort_if($quote->status === 'draft', 404); // staff are still working on it

        return view('dashboard.quotes.show', [
            'quote' => $quote->load('invoice'),
        ]);
    }

    public function accept(Request $request, Quote $quote): RedirectResponse
    {
        $this->own($quote);
        if ($quote->invoice_id && $quote->invoice) {
            return redirect()->route('dashboard.invoices.show', $quote->invoice);
        }
        abort_unless($quote->canAccept(), 404);

        $invoice = $this->quotes->convertToInvoice($quote, $request->user());

        return redirect()->route('dashboard.invoices.show', $invoice)
            ->with('status', "Quote {$quote->number} accepted. Complete payment on {$invoice->displayNumber()} below.");
    }

    public function decline(Quote $quote): RedirectResponse
    {
        $this->own($quote);
        abort_unless($quote->status === 'sent', 404);
        $quote->update(['status' => 'declined']);
        Audit::log('quote.declined_by_client', $quote);

        return redirect()->route('dashboard.quotes.show', $quote)
            ->with('status', "Quote {$quote->number} declined.");
    }
}
