<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Domain mapping (owner 2026-12-15): staff link a domain to the client who owns it and the registrar account (API) that
 * holds it; the registrar must confirm the domain before it counts as mapped. Mapped domains take nameserver changes
 * through the API, also from the client area.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->timestamp('mapped_at')->nullable()->index();
            $table->unsignedBigInteger('mapped_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropIndex(['mapped_at']);
            $table->dropColumn(['mapped_at', 'mapped_by']);
        });
    }
};
