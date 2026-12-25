<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\ServiceTransfer;
use App\Models\User;
use App\Services\Auth\OneTimeCode;
use App\Services\Transfers\ServiceTransfers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use App\Support\ClientSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Client area "Transfers": move a service or domain to another registered AmbitionHost account (never to another
 * company). Step 1: choose it + the recipient's registered email (checked live by lookup()). Step 2: we email the
 * RECIPIENT a 6-digit code; the owner enters it and the item moves (owner, 2026-12-12). Older requests sent before
 * that rule are still accepted / declined here.
 */
class TransferController extends Controller
{
    private const PENDING = 'transfer.pending';

    /** Shown when the code email could not go out (owner 2026-12-18: this was a 500 error when the mail server refused it). */
    private const MAIL_FAILED = 'We could not send the code email right now, so nothing was changed. Please try again in a few minutes, or open a support ticket and our team will move it for you.';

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
            'q' => $q = ClientSearch::term($request->query('q')),
            'history' => ClientSearch::transfers(ServiceTransfer::involving($user)->whereNotIn('status', ['pending', 'awaiting_admin']), $q)
                ->latest('id')->paginate(20)->withQueryString()->fragment('history'),
            'needsAdmin' => session('transfer_needs_admin'),
            'confirm' => $pending,
            'wait' => $pending && ($to = $this->recipient($pending)) ? $this->codes->waitSeconds($to, 'transfer_in') : 0,
        ]);
    }

    /** Live check while typing: is this email a registered client account (not your own)? Says nothing else about it. */
    public function lookup(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['found' => false, 'message' => 'Enter a valid email address.']);
        }
        if ($email === strtolower($request->user()->email)) {
            return response()->json(['found' => false, 'message' => 'This is your own account. Enter the other account\'s email.']);
        }
        $to = User::where('email', $email)->first();
        if (! $to || $to->isStaff() || $to->isClosed()) {
            return response()->json(['found' => false, 'message' => 'No '.config('ambition.brand').' account uses this email. Ask them to create an account first, then try again.']);
        }

        return response()->json(['found' => true, 'message' => 'Registered account found. We will email them a 6-digit code.']);
    }

    /** Step 1: check the request, then email the RECIPIENT a code; the owner enters it to complete the transfer. */
    public function store(Request $request): RedirectResponse
    {
        // Several at once (owner 2026-12-19): items[] ticked on the page; a single "item" still works.
        $data = $request->validate([
            'items' => ['required_without:item', 'array', 'max:100'],
            'items.*' => ['string', 'max:40'],
            'item' => ['nullable', 'string', 'max:40'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'note' => ['nullable', 'string', 'max:500'],
            'admin_review' => ['nullable', 'boolean'],
        ], ['items.required_without' => 'Tick at least one service or domain.']);
        $user = $request->user();
        $keys = array_values(array_unique(array_filter($data['items'] ?? [$data['item'] ?? ''])));
        if (! $keys) {
            throw \Illuminate\Validation\ValidationException::withMessages(['item' => 'Tick at least one service or domain.']);
        }

        // Every item is checked first; one bad email stops all, item problems are listed by name.
        $labels = [];
        $problems = [];
        $to = null;
        $needsAdmin = false;
        $from = null;
        $names = $this->transfers->transferable($user);
        foreach ($keys as $key) {
            try {
                [$item, $to, $needs] = $this->transfers->check($user, $key, $data['email']);
                $labels[] = $this->transfers->label($item);
                if ($needs) {
                    $needsAdmin = true;
                    $from ??= $item->currency;
                }
            } catch (\Illuminate\Validation\ValidationException $e) {
                if (isset($e->errors()['email'])) {
                    throw $e;
                }
                $problems[] = ($names[$key] ?? 'This item').': '.collect($e->errors())->flatten()->first();
            }
        }
        if ($problems) {
            throw \Illuminate\Validation\ValidationException::withMessages(['item' => $problems]);
        }
        $label = count($labels) === 1 ? $labels[0] : count($labels).' items: '.implode(', ', $labels);

        if ($needsAdmin && ! $request->boolean('admin_review')) {
            // Different billing currency: explain, and offer to send it to our team instead (owner, 2026-12-12).
            return redirect()->route('dashboard.transfers')->withInput()->with('transfer_needs_admin', [
                'items' => $keys, 'email' => $to->email, 'note' => $data['note'] ?? null,
                'label' => $label, 'from' => $from, 'to' => app(\App\Services\Billing\BillingService::class)->currencyFor($to),
            ]);
        }

        if (! $this->sendCode($to, ['from' => $user->email, 'label' => $label])) {
            return redirect()->route('dashboard.transfers')->withInput()->with('error', self::MAIL_FAILED);
        }
        $request->session()->put(self::PENDING, [
            'items' => $keys,
            'label' => $label,
            'email' => $to->email,
            'to_id' => $to->id,
            'note' => $data['note'] ?? null,
            'admin_review' => $needsAdmin,
            'expires' => now()->addMinutes(OneTimeCode::TTL_MINUTES)->timestamp,
        ]);

        return redirect()->to(route('dashboard.transfers').'#confirm')->with('status', "We emailed a 6-digit code to {$to->email}. Ask them for it and enter it here to complete the transfer.");
    }

    /** Step 2: the code we emailed the recipient completes the transfer (or, for another currency, sends it to staff). */
    public function confirm(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);
        if (! $pending) {
            return redirect()->route('dashboard.transfers')->with('error', 'That request timed out. Start again.');
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $user = $request->user();
        $to = $this->recipient($pending);
        if (! $to) {
            $request->session()->forget(self::PENDING);

            return redirect()->route('dashboard.transfers')->with('error', 'That account is no longer available. Start again.');
        }
        if ($error = $this->codes->verify($to, 'transfer_in', $data['code'])) {
            return redirect()->to(route('dashboard.transfers').'#confirm')->withErrors(['code' => $error]);
        }
        $request->session()->forget(self::PENDING);

        $moved = [];
        $waiting = [];
        $failed = [];
        foreach ($pending['items'] ?? [$pending['item']] as $key) {
            try {
                [$transfer, $error] = $this->transfers->sendConfirmed($user, $key, $pending['email'], $pending['note'], (bool) ($pending['admin_review'] ?? false));
            } catch (\Illuminate\Validation\ValidationException $e) {
                $failed[] = collect($e->errors())->flatten()->first();

                continue;
            }
            if ($error) {
                $failed[] = $transfer->item_label.': '.$error;
            } elseif ($transfer->fresh()->status === 'awaiting_admin') {
                $waiting[] = $transfer;
            } else {
                $moved[] = $transfer->item_label;
            }
        }

        $lines = [];
        if ($moved) {
            $lines[] = 'Done. '.implode(', ', $moved).' '.(count($moved) === 1 ? 'is' : 'are')." now in {$pending['email']}'s account.";
        }
        if ($waiting) {
            $lines[] = 'Confirmed '.implode(', ', array_map(fn ($t) => $t->item_label, $waiting)).": a billing ticket is open; our team sets the {$waiting[0]->new_currency} renewal price and completes the move to {$pending['email']}.";
        }
        $redirect = redirect()->route('dashboard.transfers');
        if ($lines) {
            $redirect->with('status', implode(' ', $lines));
        }

        return $failed ? $redirect->with('error', 'Not moved: '.implode(' ', $failed)) : $redirect;
    }

    public function resend(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);
        $to = $pending ? $this->recipient($pending) : null;
        if (! $to) {
            return redirect()->route('dashboard.transfers');
        }
        if ($wait = $this->codes->waitSeconds($to, 'transfer_in')) {
            return redirect()->to(route('dashboard.transfers').'#confirm')->with('error', "Please wait {$wait} seconds before asking for another code.");
        }
        if (! $this->sendCode($to, ['from' => $request->user()->email, 'label' => $pending['label']])) {
            return redirect()->to(route('dashboard.transfers').'#confirm')->with('error', self::MAIL_FAILED);
        }

        return redirect()->to(route('dashboard.transfers').'#confirm')->with('status', "We sent a new code to {$to->email}.");
    }

    public function discard(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);
        $request->session()->forget(self::PENDING);
        if ($pending && ($to = $this->recipient($pending))) {
            $this->codes->forget($to, 'transfer_in');
        }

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

    /** Emails the recipient their code; a mail failure is reported to the team log instead of a 500 page. */
    private function sendCode(User $to, array $context): bool
    {
        try {
            $this->codes->send($to, 'transfer_in', $context);

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private function recipient(array $pending): ?User
    {
        $to = isset($pending['to_id']) ? User::find($pending['to_id']) : null;

        return $to && $to->email === ($pending['email'] ?? null) && ! $to->isStaff() && ! $to->isClosed() ? $to : null;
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
