<?php

namespace App\Http\Controllers\Admin;

use App\Support\WhmcsSync;
use App\Models\Payment;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Orders\OrderManager;
use App\Services\Pricing\PricingService;
use App\Support\AdminTable;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * WHMCS-style Orders: list (status filter + search), order detail, Accept / Cancel / Fraud / Pending / Delete, and
 * "Add new order" for a client. Permissions (config/permissions.php): admin.orders + admin.orders.show need orders.view,
 * Add new order orders.create, Accept orders.accept (with the payment's transaction ID), everything else orders.manage. All amounts come from OrderManager.
 */
class OrderController extends Controller
{
    public function __construct(private readonly OrderManager $orders) {}

    public function index(Request $request): View
    {
        $perPage = AdminTable::perPage($request);

        return view('admin.orders.index', [
            'q' => trim((string) $request->query('q')),
            'perPage' => $perPage,
            'perPageOptions' => AdminTable::perPageOptions(),
            'orders' => $this->filteredQuery($request)->paginate($perPage)->withQueryString(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredQuery($request);
        Audit::log('order.exported', null, ['filters' => $request->only(['q', 'status', 'risk'])]);

        return AdminTable::streamCsv(
            'orders-'.now()->format('Y-m-d').'.csv',
            [
                'ID', 'Order #', 'Date', 'Client #', 'Client Name', 'Client Email',
                'Items', 'Total', 'Currency', 'Payment Status', 'Order Status', 'IP Address', 'IP Country', 'Risk Score', 'Risk Reasons',
            ],
            function () use ($query) {
                foreach ($query->cursor() as $order) {
                    $invoice = $order->firstInvoice();
                    $items = $invoice?->billedItems()
                        ->reject(fn ($i) => $i->kind === 'discount' || ($i->meta['setup'] ?? false))
                        ->map(fn ($i) => $i->publicDescription())
                        ->implode('; ') ?? '';
                    yield [
                        $order->id,
                        $order->number,
                        $order->created_at?->timezone('Asia/Kolkata')?->format('Y-m-d H:i') ?? '',
                        $order->user?->client_number ? '#'.$order->user->client_number : '',
                        $order->user?->name ?? '',
                        $order->user?->email ?? '',
                        $items,
                        number_format((float) ($invoice?->total ?? $order->total), 2, '.', ''),
                        $order->currency,
                        $order->paymentStatus(),
                        $order->orderStatus(),
                        $order->ip_address ?? '',
                        $order->ip_country ?? '',
                        $order->risk_score ?? '',
                        implode('; ', (array) ($order->risk_reasons ?? [])),
                    ];
                }
            }
        );
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulk_action' => ['required', Rule::in(['accept', 'cancel', 'fraud'])],
            'ids' => ['required', 'array', 'min:1', 'max:'.max(AdminTable::PER_PAGE)],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => 'Select at least one order first.',
        ]);

        $orders = Order::whereIn('id', $data['ids'])->get();
        $okCount = 0;
        $failCount = 0;
        $refused = '';

        foreach ($orders as $order) {
            if ($data['bulk_action'] === 'accept') {
                [$ok] = $this->orders->accept($order, $request->user());
                $ok ? $okCount++ : $failCount++;
            } else {
                foreach ($this->orders->cancel($order, $data['bulk_action']) as $note) {
                    $refused .= str_contains($note, 'the server refused') ? ' '.$note : '';
                }
                $okCount++;
            }
        }

        Audit::log('order.bulk_action', null, [
            'action' => $data['bulk_action'],
            'selected' => $orders->count(),
            'succeeded' => $okCount,
            'failed' => $failCount,
        ]);

        $msg = "Processed {$okCount} ".str('order')->plural($okCount).'.';
        if ($failCount > 0) {
            $msg .= " {$failCount} could not be accepted (unpaid, or not set up yet).";
        }

        return back()->with($okCount > 0 ? 'status' : 'error', $msg.$refused);
    }

    private function filteredQuery(Request $request): Builder
    {
        $status = (string) $request->query('status');
        $q = trim((string) $request->query('q'));

        return Order::with(['user', 'invoices' => fn ($i) => $i->billable()->with('items')])
            ->when(isset(Order::FILTERS[$status]), fn (Builder $query) => $query->whereIn('status', Order::FILTERS[$status]))
            ->when(in_array($request->query('risk'), ['high', 'medium'], true), fn (Builder $query) => $query
                ->where('risk_score', '>=', (int) config('fraud.'.$request->query('risk'))))
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $w) => $w
                ->where('number', 'like', "%{$q}%")
                ->orWhere('id', ctype_digit($q) ? (int) $q : -1)
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
                ->orWhereHas('domains', fn (Builder $d) => $d->where('name', 'like', "%{$q}%"))
                ->orWhereHas('services', fn (Builder $s) => $s->where('domain', 'like', "%{$q}%"))))
            ->latest('id');
    }

    public function show(Order $order): View
    {
        $order->load(['user', 'placedBy', 'acceptedBy', 'promoCode', 'services', 'domains',
            'invoices' => fn ($i) => $i->with('items', 'payments')->oldest('id')]);
        $first = $order->invoices->where('type', 'tax')->first();
        $lines = $first?->items->keyBy(fn ($i) => ($i->service_id ? 's'.$i->service_id : 'd'.$i->domain_id).(($i->meta['setup'] ?? false) ? '-setup' : '')) ?? collect();

        $subjects = [
            [(new Order)->getMorphClass(), [$order->id]],
            [(new Service)->getMorphClass(), $order->services->modelKeys()],
            [(new Domain)->getMorphClass(), $order->domains->modelKeys()],
            [(new Invoice)->getMorphClass(), $order->invoices->modelKeys()],
        ];
        $audit = AuditLog::with('user:id,name')
            ->where(function (Builder $q) use ($subjects) {
                foreach ($subjects as [$type, $ids]) {
                    if ($ids) {
                        $q->orWhere(fn (Builder $w) => $w->where('subject_type', $type)->whereIn('subject_id', $ids));
                    }
                }
            })->latest('id')->limit(60)->get();

        return view('admin.orders.show', ['order' => $order, 'firstInvoice' => $first, 'lines' => $lines, 'audit' => $audit]);
    }

    /** Accept / cancel / fraud / pending. */
    public function status(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['accept', 'cancel', 'fraud', 'pending'])],
            'server' => ['nullable', Rule::in(OrderManager::SERVER_ACTIONS)],
            'cancel_domains' => ['boolean'],
        ]);
        $action = $data['action'];
        abort_unless($request->user()->hasPermission('orders.manage') || ($action === 'accept' && Order::mayBeAcceptedBy($request->user())), 403, 'Your role cannot do this with an order.');
        $server = $data['server'] ?? 'suspend';
        // Deleting accounts for good needs the same right as Terminate on the service page.
        abort_if($server === 'terminate' && ! $request->user()->hasPermission('services.manage'), 403);

        switch ($action) {
            case 'accept':
                if ($order->awaitsPayment() && $request->hasAny(['method', 'reference', 'received']) && ($error = $this->recordPayment($request, $order))) {
                    return back()->withInput()->with('error', $error);
                }
                [$ok, $notes] = $this->orders->accept($order, $request->user());

                return back()->with($ok ? 'status' : 'error', $ok
                    ? 'Order '.$order->number.' accepted.'.($notes ? ' '.implode(' ', $notes) : ' Everything paid is set up.')
                    : implode(' ', $notes));
            case 'pending':
                try {
                    $notes = $this->orders->setPending($order);
                } catch (ValidationException $e) {
                    return back()->with('error', $e->getMessage());
                }

                return back()->with('status', trim('Order '.$order->number.' is pending again. '.implode(' ', $notes)));
            default:
                $notes = $this->orders->cancel($order, $action, $server, $request->boolean('cancel_domains'));

                return back()->with('status', trim('Order '.$order->number.($action === 'fraud' ? ' marked as fraud. ' : ' cancelled. ').implode(' ', $notes)));
        }
    }

    /** "Accept order" on an unpaid order: staff enter how the client paid and the transaction ID first. Returns an error text or null. */
    private function recordPayment(Request $request, Order $order): ?string
    {
        abort_unless(Order::mayRecordPayment($request->user()), 403, 'Your role cannot record a payment.');
        if (in_array($order->status, ['cancelled', 'fraud'], true)) {
            return 'Set the order back to pending before accepting it.';
        }
        if ($order->legacy_whmcs_order_id && ! WhmcsSync::closed()) {
            return 'This order comes from WHMCS: record its payment there, the live sync brings it here.';
        }
        $open = $order->invoices()->billable()->where('status', 'unpaid')->get();
        if ($open->count() !== 1) {
            return 'This order has no single unpaid invoice. Open its invoices and record the payment there.';
        }
        $invoice = $open->first();
        $validator = Validator::make($request->all(), [
            'method' => ['required', Rule::in(array_keys(Payment::RECEIVED_BY))],
            'reference' => ['required', 'string', 'max:80'],
            'received' => [$invoice->taxTotal() > 0 ? 'required' : 'nullable', Rule::in(['price', 'gst'])],
            'gstin' => ['nullable', 'string', 'max:20'],
        ], self::PAYMENT_MESSAGES);
        if ($validator->fails()) {
            return $validator->errors()->first();
        }
        $data = $validator->validated();
        try {
            if (($data['received'] ?? null) === 'gst') {
                $this->orders->addGstin($invoice->user, $data['gstin'] ?? null);
            }
            $this->orders->recordPayment($invoice, $request->user(), $data['method'], $data['reference'], ($data['received'] ?? 'gst') !== 'price');
        } catch (ValidationException $e) {
            return $e->getMessage();
        }

        return null;
    }

    public const PAYMENT_MESSAGES = [
        'method.required' => 'Choose how the client paid.',
        'reference.required' => 'Enter the transaction ID (UTR / UPI reference) of the payment.',
        'received.required' => 'Choose what the client paid: the price only, or the price with GST.',
    ];

    public function destroy(Order $order): RedirectResponse
    {
        if (! in_array($order->status, ['cancelled', 'fraud'], true)) {
            return back()->with('error', 'Cancel the order or mark it as fraud before deleting it.');
        }
        $number = $order->number;
        $this->orders->delete($order);

        return redirect()->route('admin.orders')->with('status', 'Order '.$number.' deleted.');
    }

    /** "Add new order": find the client (name / email / client ID / support PIN), then the order form. */
    public function create(Request $request, PricingService $pricing, BillingService $billing): View
    {
        $find = trim((string) $request->query('find'));
        $client = $request->filled('client') ? User::where('role', 'client')->find((int) $request->query('client')) : null;
        $hasPin = Schema::hasColumn('users', 'support_pin');

        // User::search(): name, email, company, GSTIN, phone, domain, client number / WHMCS id, exact support PIN.
        $matches = $find === '' ? collect() : User::where('role', 'client')->search($find)
            ->orderBy('name')->limit(20)->get(['id', 'name', 'email', 'company', 'country', 'client_number']);

        $groups = collect($pricing->groups())
            ->map(fn ($g, $key) => ['name' => $g['name'], 'plans' => $pricing->plans($key)])
            ->filter(fn ($g) => $g['plans'] !== []);

        return view('admin.orders.create', [
            'find' => $find,
            'matches' => $matches,
            'hasPin' => $hasPin,
            'client' => $client,
            'currency' => $client ? $billing->currencyFor($client) : null,
            'currencies' => array_keys($pricing->currencies()),
            'groups' => $groups,
            'clientDomains' => $client ? $client->domains()->whereNotIn('status', ['cancelled'])->orderBy('name')->get(['id', 'name', 'currency', 'expires_at']) : collect(),
            'canManage' => $request->user()->hasPermission('orders.manage'),
            'canMarkPaid' => Order::mayRecordPayment($request->user()),
            'canAccept' => Order::mayBeAcceptedBy($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => ['required', 'integer'],
            'currency' => ['nullable', 'string', 'size:3'],
            'products' => ['array', 'max:10'],
            'products.*.slug' => ['nullable', 'string', 'max:64'],
            'products.*.cycle' => ['nullable', 'string', 'max:16'],
            'products.*.domain' => ['nullable', 'string', 'max:253'],
            'products.*.override' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'domains' => ['array', 'max:10'],
            'domains.*.action' => ['nullable', Rule::in(['register', 'transfer', 'renew'])],
            'domains.*.name' => ['nullable', 'string', 'max:253'],
            'domains.*.domain_id' => ['nullable', 'integer'],
            'domains.*.years' => ['nullable', 'integer', 'min:1', 'max:10'],
            'domains.*.epp' => ['nullable', 'string', 'max:64'],
            'domains.*.override' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'payment' => ['required', Rule::in(['invoice', 'wallet', 'paid'])],
            'method' => ['exclude_unless:payment,paid', 'required', Rule::in(array_keys(Payment::RECEIVED_BY))],
            'received' => ['exclude_unless:payment,paid', 'nullable', Rule::in(['price', 'gst'])],
            'gstin' => ['exclude_unless:payment,paid', 'exclude_unless:received,gst', 'nullable', 'string', 'max:20'],
            'reference' => ['exclude_unless:payment,paid', 'required', 'string', 'max:80'],
            'send_email' => ['boolean'],
            'run_automation' => ['boolean'],
        ], self::PAYMENT_MESSAGES);
        if ($validator->fails()) {
            return $this->backWithErrors($request, $validator->errors()->toArray());
        }
        $data = $validator->validated();
        abort_if($data['payment'] === 'paid' && ! Order::mayRecordPayment($request->user()), 403, 'Your role cannot record a payment.');
        // orders.create (sales and support, owner 2027-01-01): catalogue prices only; orders.accept also accepts the paid order.
        if (! $request->user()->hasPermission('orders.manage')) {
            $typed = collect([...($data['products'] ?? []), ...($data['domains'] ?? [])])->contains(fn ($row) => filled($row['override'] ?? null));
            abort_if($typed, 403, 'Your role cannot change prices.');
            $data['run_automation'] = ($data['run_automation'] ?? false) && Order::mayBeAcceptedBy($request->user());
        }

        $client = User::where('role', 'client')->findOrFail($data['user_id']);
        if (! $client->hasBillingAddress()) {
            return back()->withInput($this->safeInput($request))
                ->with('error', 'This client has no billing address yet, so GST cannot be worked out. Ask them to add it at checkout or in their account.');
        }
        if ($data['payment'] === 'paid' && $client->isIndian() && blank($data['received'] ?? null)) {
            return $this->backWithErrors($request, ['received' => [self::PAYMENT_MESSAGES['received.required']]]);
        }

        try {
            $this->orders->addGstin($client, $data['gstin'] ?? null);
            [$invoice, $notes] = $this->orders->placeForClient($client, $request->user(), $data, $request->ip());
        } catch (ValidationException $e) {
            return $this->backWithErrors($request, $e->errors());
        }

        return redirect()->route('admin.orders.show', $invoice->order_id)
            ->with('status', 'Order '.$invoice->order->number.' placed for '.$client->name.' ('.match ($data['payment']) {
                'wallet' => 'paid from the wallet', 'paid' => 'payment recorded', default => 'waiting for payment',
            }.').'.($notes ? ' '.implode(' ', $notes) : ''));
    }

    /** Back to the form with the errors; EPP codes are never flashed to the session or echoed back. */
    private function backWithErrors(Request $request, array $errors): RedirectResponse
    {
        return back()->withErrors($errors)->withInput($this->safeInput($request));
    }

    private function safeInput(Request $request): array
    {
        $input = $request->except(['_token']);
        foreach (array_keys((array) ($input['domains'] ?? [])) as $i) {
            if (is_array($input['domains'][$i])) {
                unset($input['domains'][$i]['epp']);
            }
        }

        return $input;
    }
}
