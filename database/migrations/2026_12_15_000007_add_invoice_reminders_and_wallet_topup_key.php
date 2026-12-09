<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's billing rules (blueprint 5.1 / 5.2).
 *
 * invoices.reminder_stage: the latest reminder sent, in days before the due date (10, 5, 3). The reminder cron claims a
 *   stage with an atomic "update ... where reminder_stage is null or > stage", so a reminder never goes out twice.
 * invoices.reminders_sent: log of what was sent ([{stage, at}]), for staff.
 * invoices.overdue_notified_at / overdue_alerted_at: the client's overdue notice and the staff alert on the due date, once each.
 * wallet_transactions.topup_key: the normalised transaction ID of a top-up, unique, so the same payment can never be
 *   credited twice, even by two staff at the same moment (NULL for every other line).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedSmallInteger('reminder_stage')->nullable()->after('due_at');
            $table->json('reminders_sent')->nullable()->after('reminder_stage');
            $table->timestamp('overdue_notified_at')->nullable()->after('reminders_sent');
            $table->timestamp('overdue_alerted_at')->nullable()->after('overdue_notified_at');
        });

        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->string('topup_key', 120)->nullable()->unique()->after('reference');
        });

        // Existing top-ups: fill the key for the first line of each transaction ID (older duplicates, if any, stay NULL).
        $seen = [];
        foreach (DB::table('wallet_transactions')->where('source', 'topup')->whereNotNull('reference')->orderBy('id')->get(['id', 'reference']) as $row) {
            $key = mb_strtoupper(trim((string) $row->reference));
            if ($key !== '' && ! isset($seen[$key])) {
                $seen[$key] = true;
                DB::table('wallet_transactions')->where('id', $row->id)->update(['topup_key' => $key]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropUnique(['topup_key']);
            $table->dropColumn('topup_key');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['reminder_stage', 'reminders_sent', 'overdue_notified_at', 'overdue_alerted_at']);
        });
    }
};
