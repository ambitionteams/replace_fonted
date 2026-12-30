<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two columns were shorter than what is saved in them, which is an error page on MySQL / MariaDB: `partially_refunded` (18 letters)
 * in invoices.status (16), and a mailbox login such as info@a-long-company-name.com in services.username (32).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return; // SQLite does not limit the length
        }
        Schema::table('invoices', fn (Blueprint $table) => $table->string('status', 32)->default('unpaid')->change());
        Schema::table('services', fn (Blueprint $table) => $table->string('username', 190)->nullable()->change());
    }

    public function down(): void {}
};
