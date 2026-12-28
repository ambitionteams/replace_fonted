<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\ActivityLog;
use App\Support\AdminTable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The log of one client (from the client page) and of all clients together (owner 2026-12-28). Read only. */
class ActivityLogController extends Controller
{
    public function __construct(private readonly ActivityLog $log) {}

    public function index(Request $request): View
    {
        $q = is_string($request->query('q')) ? trim($request->query('q')) : '';

        return view('admin.activity', ['client' => null, 'summary' => null, 'q' => $q] + $this->entries($request, $q === '' ? null : User::search($q)));
    }

    public function client(Request $request, User $user): View
    {
        return view('admin.activity', ['client' => $user, 'summary' => $this->log->summary($user), 'q' => ''] + $this->entries($request, $user));
    }

    private function entries(Request $request, mixed $clients): array
    {
        $type = is_string($request->query('type')) && isset(ActivityLog::TYPES[$request->query('type')]) ? $request->query('type') : '';
        $from = AdminTable::day($request, 'from');
        $to = AdminTable::day($request, 'to');
        $utc = fn ($day) => $day?->copy()->shiftTimezone('Asia/Kolkata')->utc(); // days are Indian days, the database is UTC

        return ['type' => $type, 'from' => $from?->toDateString(), 'to' => $to?->toDateString(),
            'entries' => $this->log->page($clients, $type, $utc($from), $utc($to?->copy()->addDay()))];
    }
}
