<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use App\Services\Reports\GstSheet;
use App\Services\Reports\GstSheetFile;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** GST computation for CA (owner 2027-01-02): one month on screen with its checks, and the same rows as an Excel file. */
class GstSheetController extends Controller
{
    public const CODE = 'gst_client_code';

    private const PER_PAGE = 50;

    public function show(Request $request, GstSheet $gst, BrandService $brand): View
    {
        $month = GstSheet::month($request->query('month')) ?? GstSheet::lastMonth();
        $onlyWithId = $request->boolean('only_id');
        $sheet = $gst->build($month, $onlyWithId);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('admin.reports.gst', [
            'month' => $month,
            'onlyWithId' => $onlyWithId,
            'sheet' => $sheet,
            'checks' => $gst->checks($month, $sheet),
            'rows' => (new LengthAwarePaginator(array_slice($sheet['rows'], ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($sheet['rows']), self::PER_PAGE, $page, ['path' => route('admin.reports.gst')]))
                ->appends(array_filter(['month' => $month->format('Y-m'), 'only_id' => $onlyWithId ? 1 : null])),
            'noId' => array_values(array_filter([...$sheet['rows'], ...$sheet['out']], fn ($r) => $r['tax'] > 0 && $r['payment_id'] === '')),
            'noGst' => array_count_values(array_column(array_filter($sheet['out'], fn ($r) => $r['tax'] <= 0), 'reason')),
            'clientCode' => (string) ($brand->saved()[self::CODE] ?? ''),
            'running' => $month->format('Y-m') === now('Asia/Kolkata')->format('Y-m'),
        ]);
    }

    public function download(Request $request, GstSheet $gst, BrandService $brand): StreamedResponse
    {
        $month = GstSheet::month($request->query('month'));
        abort_if($month === null, 404);
        $sheet = $gst->build($month, $request->boolean('only_id'));
        Audit::log('report.gst_exported', null, ['month' => $month->format('Y-m'), 'rows' => count($sheet['rows']), 'only_with_id' => $request->boolean('only_id')]);

        $file = GstSheetFile::make($month, $sheet['rows'], (string) ($brand->saved()[self::CODE] ?? ''));

        return response()->streamDownload(fn () => print ($file), GstSheetFile::title($month).'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** The code the accountant gave us, printed in the sheet. */
    public function code(Request $request): RedirectResponse
    {
        $data = $request->validate(['client_code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/]+$/']]);
        SiteSetting::updateOrCreate(['key' => self::CODE], ['value' => (string) ($data['client_code'] ?? '')]);
        Audit::log('settings.gst_client_code', null, ['code' => $data['client_code'] ?? null]);

        return back()->with('status', 'Client code saved.');
    }
}
