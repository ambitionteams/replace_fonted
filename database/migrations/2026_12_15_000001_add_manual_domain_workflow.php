<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manual domain buying: a paid register / transfer / renew waits for staff (pending_action + pending_years) until they
 * complete it at the registrar and press "Mark active" / "Mark renewed". manual_task holds changes staff must apply by
 * hand at a registrar without an API (BigRock) or without a DNS API.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->string('pending_action', 20)->nullable();        // register | transfer | renew
            $table->unsignedTinyInteger('pending_years')->nullable();
            $table->timestamp('pending_since')->nullable();
            $table->text('manual_task')->nullable();
            $table->timestamp('manual_task_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropColumn(['pending_action', 'pending_years', 'pending_since', 'manual_task', 'manual_task_at']);
        });
    }
};
