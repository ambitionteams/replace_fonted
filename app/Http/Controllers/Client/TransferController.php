<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\ServiceTransfer;
use App\Services\Auth\OneTimeCode;
use App\Services\Transfers\ServiceTransfers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Client area "Transfers": send a service or domain to another registered account (step 1: choose + recipient email,
 * step 2: the 6-digit code we email the owner), and accept / decline what others send you.
 */
class TransferController extends Controller
{
    private const PENDING = 'transfer.pending';

    public function __construct(private readonly ServiceTransfers $transfers, private readonly OneTimeCode $codes) {}

    public function index(Request $request): View
    {
        $this->transfers->expireStale();
        $user = $request->user();
        $pending = $this->pending($request);

        return view('dashboard.transfers', [
            'items' => $this->transfers->transferable($user),
            'incoming' => ServiceTransfer::open()->where('to_user_id', $user->id)->latest('id')->get(),
            'outgoing' => ServiceTransfer::where('from_user_id', $user->id)
                ->where(fn ($q) => $q->where('status', 'awaiting_admin')->orWhere(fn ($p) => $p->open()))->latest('id')->get(),
            'awaiting' => ServiceTransfer::where('to_user_id', $user->id)->where('status', 'awaiting_admin')->latest('id')->get(),
            'history' => ServiceTransfer::involving($user)->whereNotIn('status', ['pending', 'awaiting_admin'])->latest('id')->limit(30)->get(),
            'needsAdmin' => session('transfer_needs_admin'),
            'confirm' => $pending,
            'wait' => $pending ? $this->codes->waitSeconds($user, 'transfer') : 0,
        ]);
    }

    /** Step 1: check the request, then email the owner a code to confirm it. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'item' => ['required', 'string', 'max:40'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'note' => ['nullable', 'string', 'max:500'],
            'admin_review' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        [$item, $to, $needsAdmin] = $this->transfers->check($user, $data['item'], $data['email']);
        if ($needsAdmin && ! $request->boolean('admin_review')) {
            // Different billing currency: explain, and offer to send it to our team instead (owner, 2026-12-12).
            return redirect()->route('dashboard.transfers')->withInput()->with('transfer_needs_admin', [
                'item' => $data['item'], 'email' => $to->email, 'note' => $data['note'] ?? null,
                'label' => $this->transfers->label($item), 'from' => $item->currency, 'to' => app(\App\Services\Billing\BillingService::class)->currencyFor($to),
            ]);
        }

        $this->codes->send($user, 'transfer');
        $request->session()->put(self::PENDING, [
            'item' => $data['item'],
            'label' => $this->transfers->label($item),
            'email' => $to->email,
            'note' => $data['note'] ?? null,
            'admin_review' => $needsAdmin,
            'expires' => now()->addMinutes(OneTimeCode::TTL_MINUTES)->timestamp,
        ]);

        return redirect()->to(route('dashboard.transfers').'#confirm')->with('status', 'We emailed you a 6-digit code. Enter it to send the transfer.');
    }

    /** Step 2: the emailed code creates the request; the recipient is notified. */
    public function confirm(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);
        if (! $pending) {
            return redirect()->route('dashboard.transfers')->with('error', 'That request timed out. Start again.');
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $user = $request->user();
        if ($error = $this->codes->verify($user, 'transfer', $data['code'])) {
            return redirect()->to(route('dashboard.transfers').'#confirm')->withErrors(['code' => $error]);
        }
        $request->session()->forget(self::PENDING);
        $transfer = $this->transfers->request($user, $pending['item'], $pending['email'], $pending['note'], (bool) ($pending['admin_review'] ?? false));

        return redirect()->route('dashboard.transfers')->with('status', $transfer->needs_admin
            ? "Request sent to our team (ticket opened). {$transfer->to_email} accepts it first, then our team sets the {$transfer->new_currency} renewal price and completes it."
            : "Transfer sent. {$transfer->to_email} has ".ServiceTransfer::EXPIRES_DAYS.' days to accept it in their client area.');
    }

    public function resend(Request $request): RedirectResponse
    {
        if (! $this->pending($request)) {
            return redirect()->route('dashboard.transfers');
        }
        if ($wait = $this->codes->waitSeconds($request->user(), 'transfer')) {
            return redirect()->to(route('dashboard.transfers').'#confirm')->with('error', "Please wait {$wait} seconds before asking for another code.");
        }
        $this->codes->send($request->user(), 'transfer');

        return redirect()->to(route('dashboard.transfers').'#confirm')->with('status', 'We sent a new code.');
    }

    public function discard(Request $request): RedirectResponse
    {
        $request->session()->forget(self::PENDING);
        $this->codes->forget($request->user(), 'transfer');

        return redirect()->route('dashboard.transfers');
    }

    public function accept(Request $request, ServiceTransfer $transfer): RedirectResponse
    {
        abort_unless($transfer->to_user_id === $request->user()->id, 404);
        $error = $this->transfers->accept($transfer, $request->user());

        return redirect()->route('dashboard.transfers')->with($error ? 'error' : 'status', $error ?? "Accepted. {$transfer->item_label} is now in your account.");
    }

    public function decline(Request $request, ServiceTransfer $transfer): RedirectResponse
    {
        abort_unless($transfer->to_user_id === $request->user()->id, 404);
        $ok = $this->transfers->decline($transfer, $request->user());

        return redirect()->route('dashboard.transfers')->with($ok ? 'status' : 'error', $ok ? 'Transfer declined. Nothing changed.' : 'This transfer is no longer waiting for you.');
    }

    public function cancel(Request $request, ServiceTransfer $transfer): RedirectResponse
    {
        abort_unless($transfer->from_user_id === $request->user()->id, 404);
        $ok = $this->transfers->cancel($transfer, $request->user());

        return redirect()->route('dashboard.transfers')->with($ok ? 'status' : 'error', $ok ? 'Transfer cancelled.' : 'This transfer can no longer be cancelled.');
    }

    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);
        if (! is_array($pending) || ($pending['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        return $pending;
    }
}
