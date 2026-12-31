<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Connection errors saved before 2026-12-31 end with the full address that was called, and some registrars and panels take their
 * API key in that address. The text stays, the address goes. New errors are cleaned before they are saved (App\Support\ErrorText).
 */
return new class extends Migration
{
    private const COLUMNS = [
        'domains' => ['sync_error', 'dns_error'],
        'services' => ['provisioning_error'],
        'audit_logs' => ['meta'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }
                DB::table($table)->where($column, 'like', '%cURL error%')->where($column, 'like', '%http%')->select(['id', $column])
                    ->chunkById(500, function ($rows) use ($table, $column) {
                        foreach ($rows as $row) {
                            // In JSON the slashes are written as \/ ; the closing quote is never part of an address.
                            $clean = preg_replace('~(?:\s+for)?\s+https?:(?:\\\\?/){2}[^\s"]+~i', '', (string) $row->{$column});
                            if ($clean !== null && $clean !== $row->{$column}) {
                                DB::table($table)->where('id', $row->id)->update([$column => $clean]);
                            }
                        }
                    });
            }
        }
    }

    public function down(): void
    {
        // The removed addresses are not kept anywhere.
    }
};
