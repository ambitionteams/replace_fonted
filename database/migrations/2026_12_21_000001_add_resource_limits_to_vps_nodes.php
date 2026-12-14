<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Size of a dedicated server used as a VPS node (owner 2026-12-14): new VPS orders are carved out of it until it is full. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vps_nodes', function (Blueprint $table) {
            $table->unsignedInteger('max_cores')->nullable()->after('max_vms');
            $table->unsignedInteger('max_ram_gb')->nullable()->after('max_cores');
            $table->unsignedInteger('max_disk_gb')->nullable()->after('max_ram_gb');
        });
    }

    public function down(): void
    {
        Schema::table('vps_nodes', function (Blueprint $table) {
            $table->dropColumn(['max_cores', 'max_ram_gb', 'max_disk_gb']);
        });
    }
};
