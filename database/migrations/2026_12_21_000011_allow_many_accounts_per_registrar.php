<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Many accounts per registrar (owner 2026-12-15): domains bought by hand sit in many Namecheap / other accounts, so
 * staff add each account (name + API) from Domain mapping. The Registrars page keeps editing the first account of a module.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registrars', function (Blueprint $table) {
            $table->dropUnique(['module']);
            $table->index('module');
        });
    }

    public function down(): void
    {
        Schema::table('registrars', function (Blueprint $table) {
            $table->dropIndex(['module']);
            $table->unique('module');
        });
    }
};
