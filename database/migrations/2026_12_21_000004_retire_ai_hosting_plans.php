<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * AI Hosting is no longer sold (its page was retired 2026-12-12; owner 2026-12-14: remove it from pricing). The plans go off
 * sale; rows stay so a client service on one still renews at its own recurring amount.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('hosting_plans')->where('group', 'ai')->update(['is_active' => false]);
    }

    public function down(): void {}
};
