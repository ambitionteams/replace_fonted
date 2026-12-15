<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Live nameservers as public DNS shows them (domains:check-ns), so staff see which client domains point at us. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->json('ns_live')->nullable();
            $table->string('ns_status', 12)->nullable()->index(); // ours | other | waiting | none
            $table->timestamp('ns_checked_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropIndex(['ns_status']);
            $table->dropIndex(['ns_checked_at']);
            $table->dropColumn(['ns_live', 'ns_status', 'ns_checked_at']);
        });
    }
};
