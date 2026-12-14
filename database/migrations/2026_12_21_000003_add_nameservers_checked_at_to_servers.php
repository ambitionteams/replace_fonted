<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When servers.nameservers was last read from the panel (WHM get_nameserver_config / DirectAdmin admin settings). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->timestamp('nameservers_checked_at')->nullable()->after('accounts_checked_at');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn('nameservers_checked_at');
        });
    }
};
