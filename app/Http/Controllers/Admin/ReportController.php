<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reports\SalesReport;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Plan-wise sales for 7 days / 30 days / 12 months per currency, the status report, and a CSV export (reports.view). */
class ReportController extends Controller
{
    public function sales(Request $request, SalesReport $report): View
    {
        $period = SalesReport::period($request->query('period'));

        return view('admin.reports.sales', [
            'period' => $period,
            'sales' => $report->sales($period),
            'status' => $report->status(10),
        ]);
    }

    public function export(Request $request, SalesReport $report): StreamedResponse
    {
        $period = SalesReport::period($request->query('period'));
        $rows = $report->csv($period);
        Audit::log('report.sales_exported', null, ['period' => $period]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, 'sales-'.$period.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
