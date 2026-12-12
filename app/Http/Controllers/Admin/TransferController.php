<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceTransfer;
use App\Services\Transfers\ServiceTransfers;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only, permanent log of service / domain transfers between client accounts (rows are never deleted). */
class TransferController extends Controller
{
    public function index(Request $request, ServiceTransfers $transfers): View
    {
        $transfers->expireStale();
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');

        return view('admin.transfers.index', [
            'q' => $q,
            'status' => $status,
            'counts' => ServiceTransfer::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'transfers' => ServiceTransfer::with(['fromUser:id,name,client_number', 'toUser:id,name,client_number', 'decidedBy:id,name'])
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                    ->where('item_label', 'like', "%{$q}%")->orWhere('from_email', 'like', "%{$q}%")->orWhere('to_email', 'like', "%{$q}%")))
                ->when(in_array($status, ['pending', 'accepted', 'declined', 'cancelled', 'expired'], true), fn ($query) => $query->where('status', $status))
                ->latest('id')->paginate(50)->withQueryString(),
        ]);
    }
}
