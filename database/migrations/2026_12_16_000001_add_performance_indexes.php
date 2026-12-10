<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Composite and filter indexes for 10k-50k+ client/domain/invoice scale (admin lists, cron & notification counts).
 * Only scalar/date columns are indexed (never TEXT columns) so this stays portable across SQLite and MySQL/MariaDB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->index(['status', 'expires_at'], 'domains_status_expires_idx');
            $table->index(['user_id', 'status'], 'domains_user_status_idx');
            $table->index(['registrar_id', 'status'], 'domains_registrar_status_idx');
            $table->index('pending_action', 'domains_pending_action_idx');
            $table->index('epp_requested_at', 'domains_epp_requested_idx');
            $table->index('manual_task_at', 'domains_manual_task_at_idx');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->index(['status', 'next_due_at'], 'services_status_due_idx');
            $table->index('server_id', 'services_server_idx');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->index(['type', 'status', 'due_at'], 'invoices_type_status_due_idx');
            $table->index('overdue_alerted_at', 'invoices_overdue_alerted_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index(['user_id', 'status'], 'orders_user_status_idx');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->index(['status', 'updated_at'], 'tickets_status_updated_idx');
        });

        Schema::table('cron_runs', function (Blueprint $table) {
            $table->index(['command', 'status', 'started_at'], 'cron_runs_cmd_status_started_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['user_id', 'created_at'], 'audit_logs_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropIndex('domains_status_expires_idx');
            $table->dropIndex('domains_user_status_idx');
            $table->dropIndex('domains_registrar_status_idx');
            $table->dropIndex('domains_pending_action_idx');
            $table->dropIndex('domains_epp_requested_idx');
            $table->dropIndex('domains_manual_task_at_idx');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropIndex('services_status_due_idx');
            $table->dropIndex('services_server_idx');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex('invoices_type_status_due_idx');
            $table->dropIndex('invoices_overdue_alerted_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_user_status_idx');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex('tickets_status_updated_idx');
        });

        Schema::table('cron_runs', function (Blueprint $table) {
            $table->dropIndex('cron_runs_cmd_status_started_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_user_created_idx');
        });
    }
};
