<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MCP actions (owner 2026-12-18): besides reading, a connection may act on the client's account. Two extra rights are
 * ticked by the client when connecting: `payments` (pay an invoice from the wallet) and `details` (change the billing
 * address and contact details). Older connections keep no extra rights (null = none).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_tokens', function (Blueprint $table) {
            $table->json('scopes')->nullable()->after('name');
        });
        Schema::table('mcp_auth_codes', function (Blueprint $table) {
            $table->json('scopes')->nullable()->after('code_challenge');
        });
    }

    public function down(): void
    {
        Schema::table('mcp_tokens', fn (Blueprint $table) => $table->dropColumn('scopes'));
        Schema::table('mcp_auth_codes', fn (Blueprint $table) => $table->dropColumn('scopes'));
    }
};
