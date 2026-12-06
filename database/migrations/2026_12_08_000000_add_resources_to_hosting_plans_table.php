<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Full server specs for the "See full server specs" drawer (CPU, RAM, LVE limits, inodes, backups, ...)
 * and the free domain extension a plan includes (".in", ".com"), used by "Free domain" offers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hosting_plans', function (Blueprint $table) {
            $table->json('resources')->nullable()->after('features');
            $table->string('free_domain', 24)->nullable()->after('resources');
        });
    }

    public function down(): void
    {
        Schema::table('hosting_plans', function (Blueprint $table) {
            $table->dropColumn(['resources', 'free_domain']);
        });
    }
};
