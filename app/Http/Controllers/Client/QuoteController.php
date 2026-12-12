<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Services\Billing\QuoteService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Client-facing Quotes list, detail review, and 1-click "Accept & convert to invoice". */
class QuoteController extends Controller
{
    use Concerns;

    public function __construct(private readonly QuoteService $quotes) {}

    public function index(Request $request): View
    {
        return view('dashboard.quotes.index', [
            'quotes' => $request->user()->quotes()->with('invoice')->latest('id')->paginate(20),
        ]);
    }

    public function show(Quote $quote): View
    {
        $this->own($quote);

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
        abort_unless(in_array($quote->status, ['sent', 'draft'], true), 404);
        $quote->update(['status' => 'declined']);
        Audit::log('quote.declined_by_client', $quote);

        return redirect()->route('dashboard.quotes.show', $quote)
            ->with('status', "Quote {$quote->number} declined.");
    }
}
