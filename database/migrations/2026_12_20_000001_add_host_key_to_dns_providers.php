<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SSH host key fingerprint of a root-login DNS VPS, remembered on first login and checked on every later one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dns_providers', function (Blueprint $table) {
            $table->string('host_key', 120)->nullable()->after('nameservers');
        });
    }

    public function down(): void
    {
        Schema::table('dns_providers', function (Blueprint $table) {
            $table->dropColumn('host_key');
        });
    }
};
