<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Account counts read from the panel itself (WHM listaccts): total / active / suspended, shown on /{admin}/servers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->json('account_stats')->nullable()->after('packages_loaded_at');
            $table->timestamp('accounts_checked_at')->nullable()->after('account_stats');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['account_stats', 'accounts_checked_at']);
        });
    }
};
