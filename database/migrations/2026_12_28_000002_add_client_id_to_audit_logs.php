<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The client an audit line is about, so every client has a log (owner 2026-12-28). No foreign key: the line outlives the client. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('client_id')->nullable()->after('user_id');
            $table->index(['client_id', 'created_at'], 'audit_logs_client_created_idx');
        });

        // Lines written before: the owner of the record, else the client who did it.
        $clients = "(select id from users where role = 'client' and users.id = %s)";
        DB::update('update audit_logs set client_id = '.sprintf($clients, 'audit_logs.subject_id').' where subject_type = ?', ['App\\Models\\User']);
        foreach (['Service' => 'services', 'Domain' => 'domains', 'Invoice' => 'invoices', 'Order' => 'orders', 'Ticket' => 'tickets', 'Quote' => 'quotes',
            'McpToken' => 'mcp_tokens', 'SshKey' => 'ssh_keys', 'UsdtPayment' => 'usdt_payments', 'ServiceTransfer' => 'service_transfers'] as $model => $table) {
            $owner = $table === 'service_transfers' ? 'from_user_id' : 'user_id';
            DB::update("update audit_logs set client_id = (select {$owner} from {$table} where {$table}.id = audit_logs.subject_id) where subject_type = ?", ['App\\Models\\'.$model]);
        }
        DB::table('audit_logs')->whereNull('client_id')->whereIn('action', ['service.deleted', 'domain.deleted', 'order.deleted'])->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    if (is_int($client = json_decode((string) $row->meta, true)['client'] ?? null)) {
                        DB::table('audit_logs')->where('id', $row->id)->update(['client_id' => $client]);
                    }
                }
            });
        DB::update('update audit_logs set client_id = '.sprintf($clients, 'audit_logs.user_id').' where client_id is null and user_id is not null');
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_client_created_idx');
            $table->dropColumn('client_id');
        });
    }
};
