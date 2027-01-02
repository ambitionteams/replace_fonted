<?php

namespace App\Console\Commands;

use App\Services\Reports\GstSheet;
use Illuminate\Console\Command;

/** The checks of /{admin}/reports/gst in the terminal. Read only, no client names in the output. */
class GstCheck extends Command
{
    protected $signature = 'gst:check {month? : 2026-12, empty = last month} {--list : Also list every bill}';

    protected $description = 'Check the monthly GST computation for the accountant (read-only)';

    public function handle(GstSheet $gst): int
    {
        $month = $this->argument('month') === null ? GstSheet::lastMonth() : GstSheet::month($this->argument('month'));
        if (! $month) {
            $this->error('Give a month like 2026-12, not later than this month.');

            return self::FAILURE;
        }
        $sheet = $gst->build($month);
        $money = fn (float $n) => number_format($n, 2, '.', '');
        $this->info('GST computation '.$month->format('M Y').' (our state: '.(config('billing.states')[config('billing.seller_state')] ?? 'NOT SET').')');
        if ($this->option('list')) {
            $this->table(['No', 'Date', 'Bill', 'State', 'Type', 'Value', 'GST', 'Total'], array_map(fn ($r) => [$r['no'], $r['date'], $r['bill'], $r['state'], $r['sale'], $money($r['taxable']), $money($r['tax']), $money($r['total']).' '.$r['currency']], $sheet['rows']));
        }
        foreach ($sheet['totals'] as $code => $t) {
            $this->line("In the sheet: {$t['count']} bills, {$code}: value {$money($t['taxable'])}, IGST {$money($t['igst'])}, CGST {$money($t['cgst'])}, SGST {$money($t['sgst'])}, total {$money($t['total'])}");
        }
        $left = [];
        foreach ($sheet['out'] as $r) {
            $left[$r['reason']][] = $r['bill'];
        }
        foreach ($left as $reason => $bills) {
            $this->line('Left out: '.count($bills)." ({$reason})".(str_starts_with($reason, 'GST') ? ': '.implode(', ', $bills) : ''));
        }
        foreach ($gst->checks($month, $sheet) as $i => $check) {
            $this->line('');
            $text = ($i + 1).". {$check['title']}: {$check['text']}";
            match ($check['ok']) { true => $this->info('OK    '.$text), false => $this->warn('LOOK  '.$text), null => $this->line('-     '.$text) };
            foreach ($check['lines'] as $line) {
                $this->line('      '.$line);
            }
        }

        return self::SUCCESS;
    }
}
