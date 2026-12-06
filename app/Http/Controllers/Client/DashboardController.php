<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $soon = now()->addDays(30);

        return view('dashboard.index', [
            'user' => $user,
            'counts' => [
                'services' => $user->services()->whereIn('status', ['active', 'suspended'])->count(),
                'domains' => $user->domains()->whereIn('status', ['active', 'pending_transfer'])->count(),
                'unpaid' => $user->invoices()->where('status', 'unpaid')->count(),
                'tickets' => $user->tickets()->where('status', '!=', 'closed')->count(),
            ],
            'unpaid' => $user->invoices()->where('status', 'unpaid')->latest()->take(5)->get(),
            'renewals' => $user->services()->where('status', 'active')->where('next_due_at', '<=', $soon)->orderBy('next_due_at')->take(5)->get(),
            'expiring' => $user->domains()->where('status', 'active')->where('expires_at', '<=', $soon)->orderBy('expires_at')->take(5)->get(),
            'tickets' => $user->tickets()->where('status', '!=', 'closed')->latest('last_reply_at')->take(5)->get(),
        ]);
    }
}
