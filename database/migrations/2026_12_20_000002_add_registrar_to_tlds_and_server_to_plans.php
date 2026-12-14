<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-12-14: per extension the admin picks the registrar its orders go to (domain_tlds.registrar_id, used with
 * auto_purchase), and per hosting plan the WHM / DirectAdmin server its accounts are created on (hosting_plans.server_id,
 * null = any active server of that panel with free space).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domain_tlds', function (Blueprint $table) {
            $table->foreignId('registrar_id')->nullable()->after('auto_purchase')->constrained()->nullOnDelete();
        });
        Schema::table('hosting_plans', function (Blueprint $table) {
            $table->foreignId('server_id')->nullable()->after('server_package')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('hosting_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('server_id');
        });
        Schema::table('domain_tlds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registrar_id');
        });
    }
};
