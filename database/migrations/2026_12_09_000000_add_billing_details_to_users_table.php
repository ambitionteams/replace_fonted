<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Billing identity on the client account: GST place of supply comes from country + state. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('email');
            $table->string('company', 120)->nullable()->after('phone');
            $table->string('gstin', 15)->nullable()->after('company');
            $table->string('address_line1', 160)->nullable()->after('gstin');
            $table->string('address_line2', 160)->nullable()->after('address_line1');
            $table->string('city', 80)->nullable()->after('address_line2');
            $table->string('state', 80)->nullable()->after('city');      // GST state code (e.g. "27") in India, free text elsewhere
            $table->string('postcode', 12)->nullable()->after('state');
            $table->char('country', 2)->default('IN')->after('postcode');
            $table->unsignedBigInteger('legacy_whmcs_client_id')->nullable()->unique()->after('country');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['legacy_whmcs_client_id']);
            $table->dropColumn(['phone', 'company', 'gstin', 'address_line1', 'address_line2', 'city', 'state', 'postcode', 'country', 'legacy_whmcs_client_id']);
        });
    }
};
