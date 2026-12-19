<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nameserver change requests (owner 2026-12-19): a client may always ask for new nameservers. A mapped domain is
 * changed at the registrar at once; otherwise the request waits here (Pending) for the domain team, and it is
 * cleared when staff apply it or the live check sees the new nameservers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->json('ns_requested')->nullable();
            $table->timestamp('ns_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('domains', fn (Blueprint $table) => $table->dropColumn(['ns_requested', 'ns_requested_at']));
    }
};
