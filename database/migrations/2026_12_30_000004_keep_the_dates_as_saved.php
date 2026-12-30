<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MariaDB and older MySQL give the first plain timestamp of a table "ON UPDATE CURRENT_TIMESTAMP": every later save moved the
 * date to the server's own clock. A WHMCS sync looked as if it started hours ahead (and so was due again at once), a credit
 * note could change its date. The dates stay as saved from now on; the ones that can be told from the row itself are put right.
 */
return new class extends Migration
{
    public const COLUMNS = [
        'import_runs' => 'started_at', 'cron_runs' => 'started_at', 'credit_notes' => 'issued_at',
        'expiry_reminders' => 'sent_at', 'mcp_auth_codes' => 'expires_at',
    ];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return; // SQLite and PostgreSQL never do this
        }
        foreach (self::COLUMNS as $table => $column) {
            $name = DB::getTablePrefix().$table;
            DB::statement("ALTER TABLE `{$name}` MODIFY `{$column}` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
        }
        foreach (['import_runs', 'cron_runs'] as $table) {
            DB::table($table)->whereNotNull('finished_at')->whereColumn('started_at', '>', 'finished_at')->update(['started_at' => DB::raw('finished_at')]);
        }
        DB::table('credit_notes')->whereNotNull('created_at')->whereColumn('issued_at', '!=', 'created_at')->update(['issued_at' => DB::raw('created_at')]);
    }

    public function down(): void {}
};
