<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-12-30: a note on an invoice, and lines worded like WHMCS ("Domain Renewal - name.in - 1 Year/s", "Plan - domain")
 * with the period printed behind them. Our own older lines get the same words, and the domain their service has today.
 * WHMCS lines and all amounts stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoices', 'notes')) {
            Schema::table('invoices', fn (Blueprint $table) => $table->text('notes')->nullable());
        }

        DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')->whereNull('invoices.legacy_whmcs_invoice_id')
            ->whereIn('invoice_items.kind', ['new_domain', 'renew_domain', 'new_service', 'renew_service'])
            ->select('invoice_items.*', 'invoices.status as invoice_status')
            ->chunkById(500, function ($items) {
                foreach ($items as $item) {
                    if ($change = $this->reword($item)) {
                        DB::table('invoice_items')->where('id', $item->id)->update($change);
                    }
                }
            }, 'invoice_items.id', 'id');
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('notes'));
    }

    private function reword(object $item): ?array
    {
        $text = (string) $item->description;
        $meta = json_decode((string) $item->meta, true) ?: [];
        $period = fn (Carbon $from, Carbon $end) => ['from' => $from->toDateString(), 'until' => $end->copy()->subDay()->toDateString()];
        $service = fn () => $item->service_id ? DB::table('services')->where('id', $item->service_id)->value('domain') : null;

        if ($item->kind === 'new_domain' && preg_match('~^Domain (registration|transfer): (\S+) \((\d+) years?\)$~', $text, $m)) {
            $text = 'Domain '.ucfirst($m[1])." - {$m[2]} - {$m[3]} Year/s";
        } elseif ($item->kind === 'renew_domain' && preg_match('~^Domain renewal: (\S+) \((\d+) years?(?:, new expiry (\d{1,2} \w{3} \d{4}))?\)$~', $text, $m)) {
            $text = "Domain Renewal - {$m[1]} - {$m[2]} Year/s";
            $domain = $item->domain_id ? DB::table('domains')->where('id', $item->domain_id)->first(['expires_at', 'pending_action']) : null;
            if (isset($m[3])) {
                $end = Carbon::parse($m[3]);
                $meta += $period($end->copy()->subYears((int) $m[2]), $end);
            } elseif ($domain?->expires_at && ($item->invoice_status === 'unpaid' || $domain->pending_action === 'renew')) {
                $from = Carbon::parse($domain->expires_at);
                $meta += $period($from, $from->copy()->addYears((int) $m[2]));
            }
        } elseif ($item->kind === 'renew_service' && preg_match('~^Renewal: (.+?)(?: for (\S+))? \((\d{1,2} \w{3} \d{4}) to (\d{1,2} \w{3} \d{4})\)$~', $text, $m)) {
            $domain = $service() ?: ($m[2] ?: null);
            $text = $m[1].($domain ? ' - '.$domain : '');
            $meta += $period(Carbon::parse($m[3]), Carbon::parse($m[4]));
        } elseif ($item->kind === 'new_service' && isset($meta['cycle']) && preg_match('~^(.+) \(([^()]+)\)(?: for (\S+))?$~', $text, $m)) {
            $domain = $service() ?: ($m[3] ?? null);
            $seats = explode(', ', $m[2], 2)[1] ?? null;
            $text = $m[1].($seats ? ' - '.$seats : '').($domain ? ' - '.$domain : '');
        } else {
            return null;
        }

        return ['description' => mb_substr($text, 0, 255), 'meta' => json_encode($meta)];
    }
};
